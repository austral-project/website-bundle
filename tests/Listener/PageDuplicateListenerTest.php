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

use Austral\DomainBundle\Services\DomainsManagement;
use Austral\EntityBundle\Event\EntityManagerEvent;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Austral\WebsiteBundle\Listener\PageDuplicateListener;
use Austral\WebsiteBundle\Page\PageDomainIds;
use Austral\WebsiteBundle\Page\PageKeynames;
use Austral\WebsiteBundle\Repository\PageRepository;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Article;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Domain;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The copy of a page (austral.entity_manager.duplicate, after domain-bundle has given the copy its domain): its key
 * stays unique in its domain ("-2", "-3"...), its parent is the homepage of the domain when it is copied into another
 * domain.
 */
#[CoversClass(PageDuplicateListener::class)]
#[CoversClass(PageKeynames::class)]
final class PageDuplicateListenerTest extends TestCase
{
  /**
   * Id of the master domain of the tests.
   */
  private const string MASTER = 'domain-master';

  /**
   * Id of another domain.
   */
  private const string OTHER = 'domain-other';

  public function testTheKeyOfACopyInTheSameDomainGetsANumber(): void
  {
    $parent = $this->page('services', self::MASTER);
    $source = $this->page('about', self::MASTER, $parent);
    $copy = $this->page('about', self::MASTER, $parent);
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::once())->method('selectKeynamesLike')
      ->with('about', [self::MASTER, DomainsManagement::DOMAIN_ID_MASTER], [])
      ->willReturn(['about', 'about-2', 'about-us']);
    $repository->expects(self::never())->method('retrieveHomepage');

    $this->listener($repository)->duplicate($this->event($copy, $source));

    self::assertSame('about-3', $copy->getKeyname());
    self::assertSame($parent, $copy->getParent(), 'The copy keeps its parent in the same domain.');
  }

  public function testTheFirstFreeNumber(): void
  {
    $source = $this->page('about', self::MASTER);
    $copy = $this->page('about', self::MASTER);
    $repository = $this->createStub(PageRepository::class);
    $repository->method('selectKeynamesLike')->willReturn(['about', 'about-3']);

    $this->listener($repository)->duplicate($this->event($copy, $source));

    self::assertSame('about-2', $copy->getKeyname());
  }

  public function testAKeyFreeInTheDomainIsKept(): void
  {
    $source = $this->page('about', self::MASTER);
    $copy = $this->page('about', self::OTHER);
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::once())->method('selectKeynamesLike')->with('about', [self::OTHER], [])->willReturn([]);

    $this->listener($repository)->duplicate($this->event($copy, $source));

    self::assertSame('about', $copy->getKeyname());
  }

  /**
   * A copy into every domain ("for-all-domains") is seen by every site: its key is compared to the pages of every
   * domain (domains null), not only to the pages of every domain (change of the tour 3).
   */
  public function testTheKeyOfACopyIntoEveryDomainIsComparedToEverySite(): void
  {
    $source = $this->page('about', self::MASTER);
    $copy = $this->page('about', DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS);
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::once())->method('selectKeynamesLike')->with('about', null, [])->willReturn(['about']);

    $this->listener($repository)->duplicate($this->event($copy, $source));

    self::assertSame('about-2', $copy->getKeyname(), 'The key of the page of a site is taken.');
  }

  /**
   * The copy of a page into another domain: its parent is the homepage of this domain (read in this domain, never the
   * homepage "master").
   */
  public function testACopyIntoAnotherDomainGoesUnderTheHomepageOfThisDomain(): void
  {
    $homepage = $this->page('homepage', self::OTHER);
    $homepage->setIsHomepage(true);
    $source = $this->page('about', self::MASTER, $this->page('homepage', self::MASTER));
    $copy = $this->page('about', self::OTHER, $source->getParent());
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::once())->method('retrieveHomepage')->with([self::OTHER])->willReturn($homepage);
    $repository->method('selectKeynamesLike')->willReturn([]);

    $this->listener($repository)->duplicate($this->event($copy, $source));

    self::assertSame($homepage, $copy->getParent());
  }

  /**
   * One homepage by site: the copy of a homepage is a page under the homepage of its domain.
   */
  public function testTheCopyOfAHomepageIsNotAHomepage(): void
  {
    $source = $this->page('homepage', self::MASTER);
    $source->setIsHomepage(true);
    $copy = $this->page('homepage', self::MASTER);
    $copy->setIsHomepage(true);
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::once())->method('retrieveHomepage')->with([self::MASTER, DomainsManagement::DOMAIN_ID_MASTER])->willReturn($source);
    $repository->method('selectKeynamesLike')->willReturn(['homepage']);

    $this->listener($repository)->duplicate($this->event($copy, $source));

    self::assertFalse($copy->getIsHomepage());
    self::assertSame($source, $copy->getParent());
    self::assertSame('homepage-2', $copy->getKeyname());
    self::assertTrue($source->getIsHomepage());
  }

  public function testAnotherObjectIsIgnored(): void
  {
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::never())->method('selectKeynamesLike');
    $repository->expects(self::never())->method('retrieveHomepage');
    $copy = new Article('Copy');

    $this->listener($repository)->duplicate($this->event($copy, new Article('Source')));

    self::assertNull($copy->getTreePageParent());
  }

  /**
   * listener
   *
   * @param PageRepository $repository
   *
   * @return PageDuplicateListener
   */
  private function listener(PageRepository $repository): PageDuplicateListener
  {
    $pageEntityManager = $this->createStub(PageEntityManager::class);
    $pageEntityManager->method('getRepository')->willReturn($repository);
    $master = new Domain();
    $master->setId(self::MASTER);
    $master->setIsMaster(true);
    $domainsManagement = $this->createStub(DomainsManagement::class);
    $domainsManagement->method('getDomainMaster')->willReturn($master);

    return new PageDuplicateListener($pageEntityManager, new PageDomainIds($domainsManagement), new PageKeynames($pageEntityManager));
  }

  /**
   * page
   *
   * @param string             $keyname
   * @param string             $domainId
   * @param PageInterface|null $parent
   *
   * @return Page
   */
  private function page(string $keyname, string $domainId, ?PageInterface $parent = null): Page
  {
    $page = new Page();
    $page->setCurrentLanguage('en');
    $page->setKeyname($keyname);
    $page->setDomainId($domainId);
    $page->setParent($parent);

    return $page;
  }

  /**
   * event
   * The event of the copy, as EntityManager::duplicate() dispatches it.
   *
   * @param Article|Page $copy
   * @param Article|Page $source
   *
   * @return EntityManagerEvent<object>
   */
  private function event(Article|Page $copy, Article|Page $source): EntityManagerEvent
  {
    $event = new EntityManagerEvent('duplicate', $this->createStub(PageEntityManager::class), $copy);
    $event->setSourceObject($source);

    return $event;
  }
}
