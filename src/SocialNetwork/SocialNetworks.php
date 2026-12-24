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

namespace Austral\WebsiteBundle\SocialNetwork;

use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\JsonLd\Variable\SiteVariableProviderInterface;
use Austral\SeoBundle\JsonLd\Variable\SiteVariables;
use Austral\WebsiteBundle\Entity\Interfaces\SocialNetworkInterface;
use Austral\WebsiteBundle\Entity\Interfaces\SocialNetworkTranslateInterface;
use Austral\WebsiteBundle\EntityManager\SocialNetworkEntityManager;
use Austral\WebsiteBundle\Page\PageDomainIds;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Social Networks.
 *
 * The social networks of a URL context (its domain and its language): the active social networks of the domain and
 * of all the domains, by position, with their http or https URL in the language of the context. A social network
 * without URL in this language, or whose URL is not http(s) (e.g. "javascript:", the 3.1 did not check the URLs), is
 * left out. Read once by context and request (one query), forgotten by kernel.reset. No URL of file is generated here:
 * the pictos are for the templates only (WebsiteRuntime).
 *
 * The domain of the context: a known domain (DomainsManagement) gives its social networks and those of all the domains
 * (PageDomainIds: with "master" and NULL for the master domain, and "for-all-domains"); an unknown domain gives none,
 * neither those of the master domain nor those of all the domains. Without domain (single site), every active social
 * network.
 *
 * It is a SiteVariableProviderInterface of seo-bundle (tag austral_seo.site_variable_provider, priority 0), the
 * variables of the site of the JSON-LD and of twitter:site:
 * - site.sameAs: the URLs above (seo-bundle reads the X account of twitter:site in them);
 * - site.name: the name of the domain of the site (the master domain without domain). A virtual domain (the master
 *   domain created by domain-bundle when the database has none) or an unknown domain has no name: seo then uses the
 *   title suffix of the context.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class SocialNetworks implements SiteVariableProviderInterface, ResetInterface
{
  /**
   * Schemes of the URLs kept.
   */
  public const array URL_SCHEMES = ['http', 'https'];

  /**
   * @var array<string, list<SocialNetworkLink>> social networks by key of context
   */
  private array $links = [];

  /**
   * SocialNetworks constructor
   *
   * @param SocialNetworkEntityManager  $socialNetworkEntityManager
   * @param UrlContextProviderInterface $urlContextProvider
   * @param PageDomainIds               $pageDomainIds
   * @param DomainsManagement<object>   $domainsManagement
   */
  public function __construct(
    private readonly SocialNetworkEntityManager $socialNetworkEntityManager,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly PageDomainIds $pageDomainIds,
    private readonly DomainsManagement $domainsManagement,
  ) {
  }

  /**
   * links
   * The social networks of a context, of the current request by default, with their URL.
   *
   * @param UrlContext|null $context
   *
   * @return list<SocialNetworkLink>
   */
  public function links(?UrlContext $context = null): array
  {
    $context ??= $this->urlContextProvider->getCurrentContext();
    $key = $context->getKey();
    if (!\array_key_exists($key, $this->links))
    {
      $this->links[$key] = $this->load($context);
    }

    return $this->links[$key];
  }

  /**
   * {@inheritDoc}
   */
  public function getSiteVariables(): array
  {
    return [];
  }

  /**
   * {@inheritDoc}
   */
  public function getSiteValues(UrlContext $context): array
  {
    return [
      SiteVariables::SAME_AS => $this->getSocialProfileUrls($context),
      SiteVariables::NAME => $this->getOrganizationName($context),
    ];
  }

  /**
   * getSocialProfileUrls
   * The URLs of the social networks of a context, in their order (site.sameAs).
   *
   * @param UrlContext $context
   *
   * @return list<string>
   */
  public function getSocialProfileUrls(UrlContext $context): array
  {
    return array_map(static fn (SocialNetworkLink $link): string => $link->url, $this->links($context));
  }

  /**
   * getOrganizationName
   * The name of the domain of the site of a context, the master domain without domain (site.name); null for a
   * virtual or an unknown domain.
   *
   * @param UrlContext $context
   *
   * @return string|null
   */
  public function getOrganizationName(UrlContext $context): ?string
  {
    $domain = null !== $context->domainId ? $this->domainsManagement->getDomainById($context->domainId) : $this->domainsManagement->getDomainMaster();
    $name = null !== $domain && !$domain->getIsVirtual() ? $domain->getName() : null;

    return null !== $name && '' !== trim($name) ? $name : null;
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->links = [];
  }

  /**
   * load
   * The active social networks of the domain of the context (and of all the domains) with an http(s) URL in its
   * language; none for an unknown domain.
   *
   * @param UrlContext $context
   *
   * @return list<SocialNetworkLink>
   */
  private function load(UrlContext $context): array
  {
    $repository = $this->socialNetworkEntityManager->getRepository();
    if (null === $repository || (null !== $context->domainId && null === $this->domainsManagement->getDomainById($context->domainId)))
    {
      return [];
    }
    $links = [];
    foreach ($repository->selectActive($this->pageDomainIds->of($context->domainId, true)) as $socialNetwork)
    {
      $url = $this->url($socialNetwork, $context->language);
      if (null !== $url)
      {
        $links[] = new SocialNetworkLink($socialNetwork, $url);
      }
    }

    return $links;
  }

  /**
   * url
   * The URL of the translation of a language when its scheme is http or https, null otherwise (the translation of
   * another language is not used).
   *
   * @param SocialNetworkInterface $socialNetwork
   * @param string                 $language
   *
   * @return string|null
   */
  private function url(SocialNetworkInterface $socialNetwork, string $language): ?string
  {
    $translate = $socialNetwork instanceof TranslateMasterInterface ? $socialNetwork->getTranslateByLanguage($language) : null;
    $url = $translate instanceof SocialNetworkTranslateInterface ? trim((string) $translate->getUrl()) : '';
    $scheme = '' !== $url ? parse_url($url, \PHP_URL_SCHEME) : null;

    return \is_string($scheme) && \in_array(strtolower($scheme), self::URL_SCHEMES, true) ? $url : null;
  }
}
