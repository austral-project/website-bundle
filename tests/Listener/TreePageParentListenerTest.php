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
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Event\TreePageParentEvent;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Austral\WebsiteBundle\Listener\TreePageParentListener;
use Austral\WebsiteBundle\Page\PageDomainIds;
use Austral\WebsiteBundle\Repository\PageRepository;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Article;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Domain;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The parent page of an object of the application (TreePageParentEvent of seo-bundle): the page whose entityExtends
 * lists its class, in the domain of the URL context, accepted by checkTreePageParent(); the pages are read once.
 */
#[CoversClass(TreePageParentListener::class)]
final class TreePageParentListenerTest extends TestCase
{
  /**
   * Id of the master domain of the tests.
   */
  private const string MASTER = 'domain-master';

  /**
   * Id of another domain.
   */
  private const string OTHER = 'domain-other';

  public function testThePageListingTheClassIsTheParent(): void
  {
    $news = $this->page('news', Article::class);
    $listener = $this->listener([$this->page('contact', null), $news]);

    $event = $this->event(new Article('My article'));
    $listener->onTreePageParent($event);

    self::assertSame($news, $event->getParent());
  }

  /**
   * entityExtends is a list of classes separated by commas (spaces and a "\" before the class allowed).
   */
  public function testEntityExtendsIsAListOfClasses(): void
  {
    $news = $this->page('news', 'App\Entity\Event, \\'.Article::class.' ,App\Entity\Other');
    $listener = $this->listener([$news]);

    $event = $this->event(new Article('My article'));
    $listener->onTreePageParent($event);

    self::assertSame($news, $event->getParent());
    self::assertSame(['App\Entity\Event', '\\'.Article::class, 'App\Entity\Other'], $news->getEntityExtendsClasses());
  }

  public function testThePagesOfAnotherDomainAreIgnored(): void
  {
    $other = $this->page('news-other', Article::class, self::OTHER);
    $master = $this->page('news-master', Article::class, self::MASTER);
    $listener = $this->listener([$other, $master]);

    $event = $this->event(new Article('My article'), self::MASTER);
    $listener->onTreePageParent($event);
    self::assertSame($master, $event->getParent());

    $event = $this->event(new Article('My article'), self::OTHER);
    $listener->onTreePageParent($event);
    self::assertSame($other, $event->getParent());
  }

  /**
   * The pages of the master domain saved as "master" (or without domain), and the pages of all the domains.
   */
  public function testThePagesOfTheMasterAndOfAllTheDomains(): void
  {
    $forAll = $this->page('news-for-all', Article::class, DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS);
    $master = $this->page('news-master', Article::class, DomainsManagement::DOMAIN_ID_MASTER);

    $event = $this->event(new Article('My article'), self::MASTER);
    $this->listener([$master, $forAll])->onTreePageParent($event);
    self::assertSame($master, $event->getParent(), 'A page "master" belongs to the master domain.');

    $event = $this->event(new Article('My article'), self::OTHER);
    $this->listener([$master, $forAll])->onTreePageParent($event);
    self::assertSame($forAll, $event->getParent(), 'A page of all the domains.');
  }

  public function testWithoutDomainEveryPageIsAParent(): void
  {
    $other = $this->page('news-other', Article::class, self::OTHER);

    $event = $this->event(new Article('My article'), null);
    $this->listener([$other])->onTreePageParent($event);

    self::assertSame($other, $event->getParent());
  }

  public function testTheObjectChoosesAmongThePages(): void
  {
    $first = $this->page('news', Article::class);
    $second = $this->page('blog', Article::class);
    $listener = $this->listener([$first, $second]);

    $event = $this->event(new Article('My article')->acceptOnly(['blog']));
    $listener->onTreePageParent($event);
    self::assertSame($second, $event->getParent(), 'The first page accepted by checkTreePageParent(), by position.');

    $event = $this->event(new Article('My article')->acceptOnly([]));
    $listener->onTreePageParent($event);
    self::assertNull($event->getParent(), 'checkTreePageParent() false for every page: no parent.');
  }

  public function testAnObjectOfAnotherClassHasNoParent(): void
  {
    $listener = $this->listener([$this->page('news', 'App\Entity\Event')]);

    $event = $this->event(new Article('My article'));
    $listener->onTreePageParent($event);

    self::assertNull($event->getParent());
  }

  /**
   * A page, or an object that is not a WebsitePageParentInterface, is not answered and the pages are not read.
   */
  public function testAnObjectThatIsNotAWebsitePageParentIsIgnored(): void
  {
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::never())->method('selectByEntityExtends');

    $event = $this->event($this->page('about', null));
    $this->listenerWith($repository)->onTreePageParent($event);

    self::assertNull($event->getParent());
  }

  public function testAParentAlreadyGivenIsKept(): void
  {
    $given = $this->page('given', null);
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::never())->method('selectByEntityExtends');

    $event = $this->event(new Article('My article'));
    $event->setParent($given);
    $this->listenerWith($repository)->onTreePageParent($event);

    self::assertSame($given, $event->getParent());
  }

  /**
   * The pages with entityExtends are read once (one query), at the first event, and forgotten by reset().
   */
  public function testThePagesAreReadOnceUntilTheReset(): void
  {
    $news = $this->page('news', Article::class);
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::exactly(2))->method('selectByEntityExtends')->willReturn([$news]);
    $listener = $this->listenerWith($repository);

    foreach (['First', 'Second', 'Third'] as $name)
    {
      $event = $this->event(new Article($name));
      $listener->onTreePageParent($event);
      self::assertSame($news, $event->getParent());
    }

    $listener->reset();
    $event = $this->event(new Article('After the reset'));
    $listener->onTreePageParent($event);
    self::assertSame($news, $event->getParent());
  }

  /**
   * listener
   * The listener on the pages given (in the order of their position).
   *
   * @param list<Page> $pages
   *
   * @return TreePageParentListener
   */
  private function listener(array $pages): TreePageParentListener
  {
    $repository = $this->createStub(PageRepository::class);
    $repository->method('selectByEntityExtends')->willReturn($pages);

    return $this->listenerWith($repository);
  }

  /**
   * listenerWith
   *
   * @param PageRepository $repository
   *
   * @return TreePageParentListener
   */
  private function listenerWith(PageRepository $repository): TreePageParentListener
  {
    $pageEntityManager = $this->createStub(PageEntityManager::class);
    $pageEntityManager->method('getRepository')->willReturn($repository);

    return new TreePageParentListener($pageEntityManager, $this->pageDomainIds());
  }

  /**
   * pageDomainIds
   * The domains of the tests: MASTER is the master domain.
   *
   * @return PageDomainIds
   */
  private function pageDomainIds(): PageDomainIds
  {
    $master = new Domain();
    $master->setId(self::MASTER);
    $master->setIsMaster(true);
    $domainsManagement = $this->createStub(DomainsManagement::class);
    $domainsManagement->method('getDomainMaster')->willReturn($master);

    return new PageDomainIds($domainsManagement);
  }

  /**
   * page
   * A page (not written) listing classes in entityExtends.
   *
   * @param string      $keyname
   * @param string|null $entityExtends
   * @param string|null $domainId
   *
   * @return Page
   */
  private function page(string $keyname, ?string $entityExtends, ?string $domainId = self::MASTER): Page
  {
    $page = new Page();
    $page->setCurrentLanguage('en');
    $page->setKeyname($keyname);
    $page->setEntityExtends($entityExtends);
    $page->setDomainId($domainId);

    return $page;
  }

  /**
   * event
   * The question of seo-bundle for an object, in the domain of a context.
   *
   * @param Article|Page $object
   * @param string|null  $domainId
   *
   * @return TreePageParentEvent<object>
   */
  private function event(Article|Page $object, ?string $domainId = self::MASTER): TreePageParentEvent
  {
    return new TreePageParentEvent($object, new UrlContext($domainId, 'en'));
  }
}
