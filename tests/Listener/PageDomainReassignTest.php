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

namespace Austral\WebsiteBundle\Tests\Listener;

use Austral\DomainBundle\Event\DomainReassignEvent;
use Austral\DomainBundle\Services\DomainReassignment;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\WebsiteBundle\Listener\PageDomainReassignListener;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Domain;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The page "Elements to attach" of domain-bundle on the test application (two sites): only the roots of the branches
 * are listed, a page is reattached with its branch, its keys renamed, its URLs made in its new site (seo-bundle) and
 * removed from the site it is not in any more.
 */
#[CoversClass(PageDomainReassignListener::class)]
final class PageDomainReassignTest extends WebsiteWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static bool $withAdmin = true;

  private const string DELETED = 'deleted-domain';

  public function testOnlyTheRootsOfTheBranchesAreListed(): void
  {
    $this->sites();
    $root = $this->page('Old page', 'old', ['domainId' => self::DELETED]);
    $this->page('Old sub-page', 'old-sub', ['domainId' => 'deleted-too', 'parent' => $root]);

    $listed = [];
    $more = 0;
    foreach ($this->reassignment()->unattached() as $unattached)
    {
      foreach ($unattached['objects'] as $object)
      {
        $listed[] = $object instanceof Page ? (string) $object->getKeyname() : '';
      }
      $more += $unattached['more'];
    }

    self::assertSame(['old'], $listed);
    self::assertSame(0, $more, 'The sub-page was read, then removed from the list: not "more".');
    self::assertTrue($this->reassignment()->exists());
  }

  public function testAPageIsReattachedWithItsBranchAndItsKeysAreRenamed(): void
  {
    [$siteA] = $this->sites();
    $homepage = $this->page('Homepage', 'homepage', ['domainId' => $siteA->getId(), 'isHomepage' => true]);
    $this->page('Contact', 'contact', ['domainId' => $siteA->getId(), 'parent' => $homepage]);
    $old = $this->page('Old contact', 'contact', ['domainId' => self::DELETED]);
    $sub = $this->page('Old form', 'contact', ['domainId' => 'deleted-too', 'parent' => $old]);
    self::assertNull($this->urlOfPage($old), 'An unknown domain has no URL context.');

    $event = $this->reassignment()->reassign($this->key(), [$old->getId()], DomainReassignEvent::MODE_REPLACE, $siteA->getId());

    self::assertFalse($event->isRefused());
    self::assertCount(2, $event->getObjects());
    self::assertCount(2, $event->getNotices());
    $old = $this->reload($old);
    $sub = $this->reload($sub);
    self::assertSame($siteA->getId(), $old->getDomainId());
    self::assertSame($siteA->getId(), $sub->getDomainId());
    self::assertSame('contact-2', $old->getKeyname());
    self::assertSame('contact-3', $sub->getKeyname());
    self::assertSame($siteA->getId(), $this->urlOfPage($old)?->getDomainId(), 'seo-bundle makes the URL of the new site.');
    self::assertSame($siteA->getId(), $this->urlOfPage($sub)?->getDomainId());
  }

  /**
   * A page without domain (NULL, 3.1) belongs to the master site and has its URL there: reattached to another site, its
   * URL of the master site is removed.
   */
  public function testThePageMovedToAnotherSiteLosesItsUrlOfTheMasterSite(): void
  {
    $sites = $this->sites();
    // The master site read from DomainsManagement, not supposed: the two sites are masters, ordered by position
    $domainsManagement = static::getContainer()->get(DomainsManagement::class);
    self::assertInstanceOf(DomainsManagement::class, $domainsManagement);
    $masterId = $domainsManagement->getDomainMaster()?->getId();
    self::assertContains($masterId, [$sites[0]->getId(), $sites[1]->getId()]);
    $other = $masterId === $sites[0]->getId() ? $sites[1] : $sites[0];
    $page = $this->page('Page of 3.1', 'page-of-3-1');
    $this->doctrine()->getConnection()->update('austral_website_page', ['domain_id' => null], ['id' => $page->getId()]);
    $this->doctrine()->clear();
    self::assertSame([$masterId], $this->urlDomainIds($page));

    $this->reassignment()->reassign($this->key(), [$page->getId()], DomainReassignEvent::MODE_REPLACE, $other->getId());

    self::assertSame($other->getId(), $this->reload($page)->getDomainId());
    self::assertSame([$other->getId()], $this->urlDomainIds($page));
  }

  public function testAPageUnderAPageOfAnotherSiteIsNotReattached(): void
  {
    [$siteA, $siteB] = $this->sites();
    $parent = $this->page('Page of B', 'page-of-b', ['domainId' => $siteB->getId()]);
    $page = $this->page('Old page', 'old', ['domainId' => self::DELETED, 'parent' => $parent]);

    $event = $this->reassignment()->reassign($this->key(), [$page->getId()], DomainReassignEvent::MODE_REPLACE, $siteA->getId());

    self::assertTrue($event->isRefused());
    self::assertSame('errors.page_domain_parent', $event->getRefusals()[0]['reason']);
    self::assertSame(self::DELETED, $this->reload($page)->getDomainId());
  }

  public function testASecondHomepageIsNotReattached(): void
  {
    [$siteA] = $this->sites();
    $this->page('Homepage', 'homepage', ['domainId' => $siteA->getId(), 'isHomepage' => true]);
    $old = $this->page('Old homepage', 'old-homepage', ['domainId' => self::DELETED, 'isHomepage' => true]);

    $event = $this->reassignment()->reassign($this->key(), [$old->getId()], DomainReassignEvent::MODE_REPLACE, $siteA->getId());

    self::assertTrue($event->isRefused());
    self::assertSame('errors.page_domain_homepage', $event->getRefusals()[0]['reason']);
    self::assertSame(self::DELETED, $this->reload($old)->getDomainId());
    self::assertSame('old-homepage', $this->reload($old)->getKeyname());
  }

  /**
   * A homepage without domain (3.1), read first, moved to the master site that has a homepage: the page moved is
   * excluded by the query of the homepage, the homepage of the site is found, the reassignment is refused.
   */
  public function testAHomepageWithoutDomainCannotHideTheHomepageOfTheSite(): void
  {
    [$siteA] = $this->sites();
    $old = $this->page('Homepage of 3.1', 'old-homepage', ['isHomepage' => true]);
    $this->doctrine()->getConnection()->update('austral_website_page', ['domain_id' => null], ['id' => $old->getId()]);
    $this->page('Homepage', 'homepage', ['domainId' => $siteA->getId(), 'isHomepage' => true]);
    $this->doctrine()->clear();

    $event = $this->reassignment()->reassign($this->key(), [$old->getId()], DomainReassignEvent::MODE_REPLACE, $siteA->getId());

    self::assertTrue($event->isRefused());
    self::assertSame('errors.page_domain_homepage', $event->getRefusals()[0]['reason']);
    self::assertNull($this->reload($old)->getDomainId());
  }

  public function testAHomepageCannotGoToEveryDomain(): void
  {
    $this->sites();
    $old = $this->page('Old homepage', 'old-homepage', ['domainId' => self::DELETED, 'isHomepage' => true]);

    $event = $this->reassignment()->reassign($this->key(), [$old->getId()], DomainReassignEvent::MODE_REPLACE, DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS);

    self::assertTrue($event->isRefused());
    self::assertSame('errors.page_domain_homepage_all', $event->getRefusals()[0]['reason']);
    self::assertSame(self::DELETED, $this->reload($old)->getDomainId());
  }

  /**
   * To every domain: the key is compared to the pages of every site (a key of site B is taken).
   */
  public function testToEveryDomainTheKeysOfEverySiteAreTaken(): void
  {
    [, $siteB] = $this->sites();
    $this->page('Contact of B', 'contact', ['domainId' => $siteB->getId()]);
    $old = $this->page('Old contact', 'contact', ['domainId' => self::DELETED]);

    $event = $this->reassignment()->reassign($this->key(), [$old->getId()], DomainReassignEvent::MODE_REPLACE, DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS);

    self::assertFalse($event->isRefused());
    $old = $this->reload($old);
    self::assertSame(DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS, $old->getDomainId());
    self::assertSame('contact-2', $old->getKeyname());
  }

  /**
   * A refusal: no key is renamed (the renaming is done by NAME_APPLY, never dispatched after a refusal).
   */
  public function testARefusalRenamesNoKey(): void
  {
    [$siteA, $siteB] = $this->sites();
    $this->page('Contact', 'contact', ['domainId' => $siteA->getId()]);
    $parent = $this->page('Page of B', 'page-of-b', ['domainId' => $siteB->getId()]);
    $old = $this->page('Old contact', 'contact', ['domainId' => self::DELETED, 'parent' => $parent]);

    $event = $this->reassignment()->reassign($this->key(), [$old->getId()], DomainReassignEvent::MODE_REPLACE, $siteA->getId());

    self::assertTrue($event->isRefused());
    self::assertSame([], $event->getNotices());
    self::assertSame('contact', $this->reload($old)->getKeyname());
  }

  /**
   * sites
   * Two master domains (two sites), A first: the master domain.
   *
   * @return array{Domain, Domain}
   */
  private function sites(): array
  {
    $siteA = $this->domain('a.test', ['isMaster' => true, 'name' => 'Site A']);
    $siteB = $this->domain('b.test', ['isMaster' => true, 'name' => 'Site B']);
    $siteB->setPosition(1);
    $this->doctrine()->flush();
    $this->resetServices();

    return [$siteA, $siteB];
  }

  /**
   * @return DomainReassignment<object>
   */
  private function reassignment(): DomainReassignment
  {
    $reassignment = static::getContainer()->get(DomainReassignment::class);
    self::assertInstanceOf(DomainReassignment::class, $reassignment);
    $reassignment->reset();
    $this->doctrine()->clear();

    return $reassignment;
  }

  /**
   * key
   * The key of the pages (slugger of the mapping).
   */
  private function key(): string
  {
    $key = array_search(Page::class, $this->reassignment()->classes(), true);
    self::assertIsString($key);

    return $key;
  }

  private function reload(Page $page): Page
  {
    $this->doctrine()->clear();
    $loaded = $this->doctrine()->find(Page::class, $page->getId());
    self::assertInstanceOf(Page::class, $loaded);

    return $loaded;
  }

  private function urlOfPage(Page $page): ?UrlParameter
  {
    $this->doctrine()->clear();
    $url = $this->doctrine()->getRepository(UrlParameter::class)->findOneBy(['objectClass' => Page::class, 'objectId' => $page->getId()]);

    return $url instanceof UrlParameter ? $url : null;
  }

  /**
   * @return list<string|null>
   */
  private function urlDomainIds(Page $page): array
  {
    $this->doctrine()->clear();
    $domainIds = [];
    foreach ($this->doctrine()->getRepository(UrlParameter::class)->findBy(['objectClass' => Page::class, 'objectId' => $page->getId()]) as $url)
    {
      $domainIds[] = $url->getDomainId();
    }

    return $domainIds;
  }
}
