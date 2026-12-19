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

namespace Austral\WebsiteBundle\Tests\Repository;

use Austral\DomainBundle\Services\DomainsManagement;
use Austral\WebsiteBundle\Repository\PageRepository;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The keys of the pages of a domain starting with a key (PageKeynames), without the pages moved with their key.
 */
#[CoversClass(PageRepository::class)]
final class PageRepositoryTest extends WebsiteWebTestCase
{
  public function testTheKeysStartingWithAKeyInTheDomains(): void
  {
    $this->pages();

    self::assertSame(['contact', 'contact-2', 'contact-us'], $this->keynames('contact', ['site-a']));
    self::assertSame(['contact-b'], $this->keynames('contact', ['site-b']));
    self::assertSame(['contact', 'contact-2', 'contact-master', 'contact-null', 'contact-us'], $this->keynames('contact', ['site-a', DomainsManagement::DOMAIN_ID_MASTER]), '"master" takes the pages without domain too.');
    self::assertSame(['contact', 'contact-2', 'contact-b', 'contact-master', 'contact-null', 'contact-us'], $this->keynames('contact', null), 'Whatever their domain.');
    self::assertSame([], $this->keynames('unknown', ['site-a']));
  }

  public function testThePagesExcludedAreNotRead(): void
  {
    $pages = $this->pages();

    self::assertSame(['contact-us'], $this->keynames('contact', ['site-a'], [$pages['contact']->getId(), $pages['contact-2']->getId()]));
    self::assertSame(['contact', 'contact-2', 'contact-us'], $this->keynames('contact', ['site-a'], [$pages['contact-b']->getId()]), 'A page of another domain excluded changes nothing.');
    self::assertSame(['contact', 'contact-2', 'contact-us'], $this->keynames('contact', ['site-a'], []), 'No page excluded.');
  }

  /**
   * retrieveHomepage(): the first homepage (by position) of the domains, without the pages excluded (pages moved to
   * the domain), read in the query.
   */
  public function testTheHomepageOfTheDomainsWithoutThePagesExcluded(): void
  {
    $old = $this->page('Homepage of 3.1', 'old-homepage', ['isHomepage' => true, 'domainId' => 'site-a']);
    $homepage = $this->page('Homepage of A', 'homepage', ['isHomepage' => true, 'domainId' => 'site-a']);
    $homepageB = $this->page('Homepage of B', 'homepage-b', ['isHomepage' => true, 'domainId' => 'site-b']);
    $this->page('Page of A', 'page', ['domainId' => 'site-a']);
    $this->doctrine()->getConnection()->update('austral_website_page', ['domain_id' => null], ['id' => $old->getId()]);
    $this->doctrine()->clear();
    $repository = $this->doctrine()->getRepository(Page::class);
    self::assertInstanceOf(PageRepository::class, $repository);
    $master = ['site-a', DomainsManagement::DOMAIN_ID_MASTER];

    self::assertSame($old->getId(), $repository->retrieveHomepage($master)?->getId(), 'NULL is the master domain, first by position.');
    self::assertSame($homepage->getId(), $repository->retrieveHomepage($master, [$old->getId()])?->getId(), 'The page moved is not read.');
    self::assertNull($repository->retrieveHomepage($master, [$old->getId(), $homepage->getId()]));
    self::assertSame($homepageB->getId(), $repository->retrieveHomepage(['site-b'], [$old->getId()])?->getId());
    self::assertSame($old->getId(), $repository->retrieveHomepage(null)?->getId(), 'Whatever its domain.');
  }

  /**
   * pages
   * Pages of two domains, saved without domain (NULL, written by a query) and saved in the master domain ("master").
   *
   * @return array<string, Page> by key
   */
  private function pages(): array
  {
    $pages = [];
    foreach (['contact' => 'site-a', 'contact-2' => 'site-a', 'contact-us' => 'site-a', 'about' => 'site-a', 'contact-b' => 'site-b', 'contact-master' => DomainsManagement::DOMAIN_ID_MASTER, 'contact-null' => 'site-a'] as $keyname => $domainId)
    {
      $pages[$keyname] = $this->page(ucfirst($keyname), $keyname, ['domainId' => $domainId]);
    }
    $this->doctrine()->getConnection()->update('austral_website_page', ['domain_id' => null], ['id' => $pages['contact-null']->getId()]);
    $this->doctrine()->clear();

    return $pages;
  }

  /**
   * @param list<string>|null $domainIds
   * @param list<string>      $excludedIds
   *
   * @return list<string>
   */
  private function keynames(string $keyname, ?array $domainIds, array $excludedIds = []): array
  {
    $repository = $this->doctrine()->getRepository(Page::class);
    self::assertInstanceOf(PageRepository::class, $repository);
    $keynames = $repository->selectKeynamesLike($keyname, $domainIds, $excludedIds);
    sort($keynames);

    return $keynames;
  }
}
