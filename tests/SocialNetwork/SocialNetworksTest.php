<?php

/*
 * This file is part of the Austral Website Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\WebsiteBundle\Tests\SocialNetwork;

use Austral\DomainBundle\Services\DomainsManagement;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\JsonLd\Variable\SiteVariables;
use Austral\SeoBundle\Seo\SocialProfiles;
use Austral\WebsiteBundle\SocialNetwork\SocialNetworkLink;
use Austral\WebsiteBundle\SocialNetwork\SocialNetworks;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The social networks of a URL context in the test application: the active social networks of its domain and of all
 * the domains, by position, with their http(s) URL in its language; read once by context until kernel.reset; the
 * social profiles of seo-bundle (URLs, name of the domain).
 */
#[CoversClass(SocialNetworks::class)]
#[CoversClass(SocialNetworkLink::class)]
final class SocialNetworksTest extends WebsiteWebTestCase
{
  public function testTheSocialNetworksOfADomainInItsLanguage(): void
  {
    $master = $this->domain('www.site-a.test', ['isMaster' => true, 'name' => 'Site A']);
    $other = $this->domain('www.site-b.test', ['name' => 'Site B']);
    $this->socialNetwork('Facebook', ['en' => 'https://www.facebook.com/austral'], ['domainId' => DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS]);
    $this->socialNetwork('Legacy', ['en' => 'https://www.legacy.test/austral'], ['domainId' => null]);
    $x = $this->socialNetwork('X', ['en' => ' https://x.com/site_a '], ['domainId' => $master->getId()]);
    $this->socialNetwork('Inactive', ['en' => 'https://www.inactive.test'], ['domainId' => $master->getId(), 'isActive' => false]);
    $this->socialNetwork('Other', ['en' => 'https://www.other.test/b'], ['domainId' => $other->getId()]);
    $this->socialNetwork('French only', ['fr' => 'https://www.facebook.com/austral.fr'], ['domainId' => $master->getId()]);
    $this->socialNetwork('Blank', ['en' => '   '], ['domainId' => $master->getId()]);
    $socialNetworks = $this->socialNetworks();

    $links = $socialNetworks->links(new UrlContext($master->getId(), 'en'));
    self::assertSame(['Facebook', 'Legacy', 'X'], $this->names($links), 'The master domain: its own, NULL (3.1) and all the domains.');
    self::assertSame($x->getId(), $links[2]->socialNetwork->getId());
    self::assertSame('https://x.com/site_a', $links[2]->url, 'The URL trimmed.');

    self::assertSame(['Facebook', 'Other'], $this->names($socialNetworks->links(new UrlContext($other->getId(), 'en'))));
    self::assertSame(['French only'], $this->names($socialNetworks->links(new UrlContext($master->getId(), 'fr'))), 'Only the social networks with a URL in the language.');
    self::assertSame(
      ['https://www.facebook.com/austral', 'https://www.legacy.test/austral', 'https://x.com/site_a'],
      $socialNetworks->getSocialProfileUrls(new UrlContext($master->getId(), 'en'))
    );
  }

  /**
   * Only the http and https URLs are kept: a URL "javascript:" or "data:" (never checked by 3.1) is never written in
   * a template nor given to seo-bundle.
   */
  public function testOnlyTheHttpUrls(): void
  {
    $this->socialNetwork('Script', ['en' => 'javascript:alert(1)']);
    $this->socialNetwork('Data', ['en' => 'data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==']);
    $this->socialNetwork('Relative', ['en' => '/austral']);
    $this->socialNetwork('Ftp', ['en' => 'ftp://files.test/austral']);
    $this->socialNetwork('Http', ['en' => 'http://www.site.test/austral']);
    $this->socialNetwork('Https', ['en' => 'HTTPS://www.site.test/austral']);
    $context = new UrlContext(null, 'en');

    self::assertSame(['Http', 'Https'], $this->names($this->socialNetworks()->links($context)));
    self::assertSame(['http://www.site.test/austral', 'HTTPS://www.site.test/austral'], $this->socialNetworks()->getSocialProfileUrls($context));
    self::assertSame(['http', 'https'], SocialNetworks::URL_SCHEMES);
  }

  /**
   * An unknown domain (not known by domain-bundle): no social network at all (neither those of the master domain, nor
   * NULL, nor those of all the domains), no name.
   */
  public function testAnUnknownDomain(): void
  {
    $master = $this->domain('www.site-a.test', ['isMaster' => true, 'name' => 'Site A']);
    $this->socialNetwork('Master', ['en' => 'https://www.site-a.test/master'], ['domainId' => $master->getId()]);
    $this->socialNetwork('Legacy', ['en' => 'https://www.site-a.test/legacy'], ['domainId' => null]);
    $this->socialNetwork('For all', ['en' => 'https://www.site-a.test/all'], ['domainId' => DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS]);
    $context = new UrlContext('unknown-domain', 'en');

    self::assertSame([], $this->socialNetworks()->links($context));
    self::assertSame([], $this->socialNetworks()->getSocialProfileUrls($context));
    self::assertNull($this->socialNetworks()->getOrganizationName($context));
    self::assertSame(['Master', 'Legacy', 'For all'], $this->names($this->socialNetworks()->links(new UrlContext($master->getId(), 'en'))), 'The known domain.');
  }

  /**
   * Without domain (single site), every active social network.
   */
  public function testWithoutDomainEverySocialNetwork(): void
  {
    $this->socialNetwork('One', ['en' => 'https://www.one.test'], ['domainId' => 'domain-1']);
    $this->socialNetwork('Two', ['en' => 'https://www.two.test'], ['domainId' => null]);

    self::assertSame(['One', 'Two'], $this->names($this->socialNetworks()->links(new UrlContext(null, 'en'))));
  }

  /**
   * The context of the current request by default (here the single context of the test application).
   */
  public function testTheContextOfTheRequestByDefault(): void
  {
    $this->socialNetwork('One', ['en' => 'https://www.one.test']);

    self::assertSame(['One'], $this->names($this->socialNetworks()->links()));
  }

  /**
   * The name of the organization is the name of the domain of the context (the master domain without domain).
   */
  public function testTheNameOfTheOrganization(): void
  {
    $master = $this->domain('www.site-a.test', ['isMaster' => true, 'name' => 'Site A']);
    $other = $this->domain('www.site-b.test', ['name' => 'Site B']);
    $socialNetworks = $this->socialNetworks();

    self::assertSame('Site A', $socialNetworks->getOrganizationName(new UrlContext($master->getId(), 'en')));
    self::assertSame('Site B', $socialNetworks->getOrganizationName(new UrlContext($other->getId(), 'en')));
    self::assertSame('Site A', $socialNetworks->getOrganizationName(new UrlContext(null, 'en')));
    self::assertSame('Site A', $socialNetworks->getOrganizationName(new UrlContext(DomainsManagement::DOMAIN_ID_MASTER, 'en')));
  }

  /**
   * Without any domain in the database, domain-bundle gives a virtual master domain named "master": it is not the
   * name of an organization (seo-bundle then uses the title suffix of the site).
   */
  public function testTheVirtualMasterDomainIsNotTheNameOfTheOrganization(): void
  {
    self::assertNull($this->socialNetworks()->getOrganizationName(new UrlContext(null, 'en')));
    self::assertNull($this->socialNetworks()->getOrganizationName(new UrlContext(DomainsManagement::DOMAIN_ID_MASTER, 'en')));
  }

  /**
   * The virtual master domain is a known domain: its social networks ("master", NULL) and those of all the domains.
   */
  public function testTheSocialNetworksOfTheVirtualMasterDomain(): void
  {
    $this->socialNetwork('Master', ['en' => 'https://www.site.test/master'], ['domainId' => DomainsManagement::DOMAIN_ID_MASTER]);
    $this->socialNetwork('Legacy', ['en' => 'https://www.site.test/legacy'], ['domainId' => null]);
    $this->socialNetwork('For all', ['en' => 'https://www.site.test/all'], ['domainId' => DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS]);
    $this->socialNetwork('Other', ['en' => 'https://www.site.test/other'], ['domainId' => 'other-domain']);

    self::assertSame(['Master', 'Legacy', 'For all'], $this->names($this->socialNetworks()->links(new UrlContext(DomainsManagement::DOMAIN_ID_MASTER, 'en'))));
  }

  /**
   * Read once by context (a social network saved after is not seen) until kernel.reset.
   */
  public function testReadOnceByContextUntilReset(): void
  {
    $this->socialNetwork('One', ['en' => 'https://www.one.test']);
    $socialNetworks = $this->socialNetworks();
    $context = new UrlContext(null, 'en');
    // Each read in its own variable: PHPStan would take a call already asserted as unchanged
    $first = $this->names($socialNetworks->links($context));
    self::assertSame(['One'], $first);

    $this->socialNetwork('Two', ['en' => 'https://www.two.test']);
    $cached = $this->names($socialNetworks->links($context));
    self::assertSame(['One'], $cached);

    $socialNetworks->reset();
    $reloaded = $this->names($socialNetworks->links($context));
    self::assertSame(['One', 'Two'], $reloaded);
  }

  /**
   * seo-bundle reads the social profiles of the site through SocialNetworks (a provider of the variables of the site,
   * tag austral_seo.site_variable_provider): the X account of twitter:site, the URLs of site.sameAs, the name.
   */
  public function testTheSocialProfilesOfSeoBundle(): void
  {
    $master = $this->domain('www.site-a.test', ['isMaster' => true, 'name' => 'Site A']);
    $this->socialNetwork('Script', ['en' => 'javascript:alert(1)'], ['domainId' => $master->getId()]);
    $this->socialNetwork('X', ['en' => 'https://x.com/site_a'], ['domainId' => $master->getId()]);
    $profiles = static::getContainer()->get(SocialProfiles::class);
    self::assertInstanceOf(SocialProfiles::class, $profiles);
    $context = new UrlContext($master->getId(), 'en');

    self::assertSame(['https://x.com/site_a'], $profiles->urls($context));
    self::assertSame('@site_a', $profiles->twitterAccount($context));
    self::assertSame('Site A', $profiles->organizationName($context));
  }

  /**
   * The variables of the site given to seo-bundle (site.sameAs, site.name): the profiles of the domain of the context
   * in their order, the name of the domain; nothing for a virtual master domain; no variable added to the list.
   */
  public function testTheVariablesOfTheSite(): void
  {
    $master = $this->domain('www.site-a.test', ['isMaster' => true, 'name' => 'Site A']);
    $this->socialNetwork('Script', ['en' => 'javascript:alert(1)'], ['domainId' => $master->getId()]);
    $this->socialNetwork('X', ['en' => 'https://x.com/site_a'], ['domainId' => $master->getId()]);
    $this->socialNetwork('Facebook', ['en' => 'https://www.facebook.com/site_a'], ['domainId' => $master->getId()]);
    $socialNetworks = $this->socialNetworks();
    $context = new UrlContext($master->getId(), 'en');

    self::assertSame([], $socialNetworks->getSiteVariables());
    self::assertSame([
      SiteVariables::SAME_AS => ['https://x.com/site_a', 'https://www.facebook.com/site_a'],
      SiteVariables::NAME => 'Site A',
    ], $socialNetworks->getSiteValues($context));
    self::assertSame($socialNetworks->getSocialProfileUrls($context), $socialNetworks->getSiteValues($context)[SiteVariables::SAME_AS]);

    $variables = static::getContainer()->get(SiteVariables::class);
    self::assertInstanceOf(SiteVariables::class, $variables);
    self::assertSame('Site A', $variables->getValue($context, SiteVariables::NAME));
    self::assertSame(['https://x.com/site_a', 'https://www.facebook.com/site_a'], $variables->getValue($context, SiteVariables::SAME_AS));
  }

  /**
   * socialNetworks
   * The service of the test application.
   *
   * @return SocialNetworks
   */
  private function socialNetworks(): SocialNetworks
  {
    $socialNetworks = static::getContainer()->get('austral.website.social_networks');
    self::assertInstanceOf(SocialNetworks::class, $socialNetworks);

    return $socialNetworks;
  }

  /**
   * names
   *
   * @param list<SocialNetworkLink> $links
   *
   * @return list<string|null>
   */
  private function names(array $links): array
  {
    return array_map(static fn (SocialNetworkLink $link): ?string => $link->socialNetwork->getName(), $links);
  }
}
