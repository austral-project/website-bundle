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
use Austral\DomainBundle\Event\DomainUnattachedEvent;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Austral\WebsiteBundle\Listener\PageDomainReassignListener;
use Austral\WebsiteBundle\Page\PageDomainIds;
use Austral\WebsiteBundle\Page\PageKeynames;
use Austral\WebsiteBundle\Repository\PageRepository;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Article;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Domain;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The pages in the page "Elements to attach" of domain-bundle: only the roots of the branches are listed; a page goes
 * to its new domain with its branch, never under a page of another site, never as a second homepage; a key already
 * used is renamed "-2", "-3"...
 */
#[CoversClass(PageDomainReassignListener::class)]
final class PageDomainReassignListenerTest extends TestCase
{
  /**
   * The master domain (site A), another site (B) and the domain of the English language of A.
   */
  private const string SITE_A = 'site-a';

  private const string SITE_B = 'site-b';

  private const string SITE_A_EN = 'site-a-en';

  /**
   * A domain that does not exist any more.
   */
  private const string DELETED = 'deleted';

  public function testAPageWhoseParentIsListedIsNotListed(): void
  {
    $parent = $this->page('Parent', self::DELETED);
    $child = $this->page('Child', self::DELETED, $parent);
    $grandChild = $this->page('Grandchild', null, $child);
    $root = $this->page('Under an attached page', self::DELETED, $this->page('Attached', self::SITE_A));
    $article = new Article('Article');
    $event = new DomainUnattachedEvent(['page' => [$parent, $child, $grandChild, $root], 'article' => [$article]], self::isUnattached(...));

    $this->listener()->onUnattached($event);

    self::assertSame(['page' => [$parent, $root], 'article' => [$article]], $event->getElements());
  }

  public function testNothingIsDoneWhenTheDomainsAreRemoved(): void
  {
    $page = $this->page('Page', self::DELETED);
    $this->page('Child', self::DELETED, $page);
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::never())->method('selectKeynamesLike');
    $repository->expects(self::never())->method('retrieveHomepage');
    $event = $this->event([$page], null, DomainReassignEvent::MODE_REMOVE);

    $this->reassign($this->listener($repository), $event);

    self::assertSame([$page], $event->getObjects());
    self::assertFalse($event->isRefused());
    self::assertSame([], $event->getNotices());
  }

  /**
   * The sub-pages not attached to a domain are added, recursively; a sub-page attached to the same site stays as it is.
   */
  public function testTheBranchIsAdded(): void
  {
    $page = $this->page('Page', self::DELETED);
    $child = $this->page('Child', self::DELETED, $page);
    $grandChild = $this->page('Grandchild', null, $child);
    $greatGrandChild = $this->page('Great-grandchild', 'deleted-too', $grandChild);
    $attached = $this->page('Attached child', self::SITE_A, $page);
    $underAttached = $this->page('Under the attached child', self::DELETED, $attached);
    $ofTheLanguage = $this->page('Child of the English domain', self::SITE_A_EN, $page);
    $event = $this->event([$page], self::SITE_A);

    $this->listener()->onReassign($event);

    self::assertSame([], self::reasons($event));
    self::assertSame([$page, $child, $grandChild, $greatGrandChild], $event->getObjects());
    self::assertFalse($event->has($attached));
    self::assertFalse($event->has($underAttached), 'The branch stops at a page attached to a domain.');
    self::assertFalse($event->has($ofTheLanguage));
  }

  /**
   * A sub-page attached to another site (or to every domain, under a page of one site) cannot stay under the page.
   */
  public function testASubPageOfAnotherSiteIsRefused(): void
  {
    $page = $this->page('Page', self::DELETED);
    $this->page('Child of B', self::SITE_B, $page);
    $event = $this->event([$page], self::SITE_A);

    $this->listener()->onReassign($event);

    self::assertSame([['errors.page_domain_child', 'Child of B', 'Page']], self::reasons($event));
  }

  public function testASubPageOfEveryDomainUnderAPageOfOneSiteIsRefused(): void
  {
    $page = $this->page('Page', self::DELETED);
    $child = $this->page('Child', null, $page);
    $this->page('Of every domain', DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS, $child);
    $event = $this->event([$page], self::SITE_A);

    $this->listener()->onReassign($event);

    self::assertSame([['errors.page_domain_child', 'Of every domain', 'Child']], self::reasons($event), 'In the branch too.');
  }

  /**
   * Every page can be under a page of every domain: its sub-pages of a site stay.
   */
  public function testAPageGoingToEveryDomainKeepsItsSubPagesOfASite(): void
  {
    $page = $this->page('Page', self::DELETED);
    $this->page('Child of A', self::SITE_A, $page);
    $event = $this->event([$page], DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS);

    $this->listener()->onReassign($event);

    self::assertSame([], self::reasons($event), 'A page of a site under a page of every domain.');
  }

  public function testAPageUnderAPageOfAnotherSiteIsRefused(): void
  {
    $page = $this->page('Page', self::DELETED, $this->page('Parent of B', self::SITE_B));
    $event = $this->event([$page], self::SITE_A);

    $this->listener()->onReassign($event);

    self::assertSame([['errors.page_domain_parent', 'Page', 'Parent of B']], self::reasons($event));
  }

  /**
   * The parents allowed: the same site (its id or "master" / NULL for the master domain), every domain.
   */
  public function testAPageUnderAPageOfTheSameSiteOrOfEveryDomainIsAllowed(): void
  {
    $parents = [
      $this->page('Parent of A', self::SITE_A),
      $this->page('Parent saved without domain', DomainsManagement::DOMAIN_ID_MASTER),
      $this->page('Parent of every domain', DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS),
    ];
    foreach ($parents as $parent)
    {
      $page = $this->page('Page', self::DELETED, $parent);
      $event = $this->event([$page], self::SITE_A);

      $this->listener()->onReassign($event);

      self::assertSame([], self::reasons($event), (string) $parent);
    }
  }

  /**
   * The domain of a language goes under its site.
   */
  public function testAPageOfTheDomainOfALanguageGoesUnderItsSite(): void
  {
    $page = $this->page('Page', self::DELETED, $this->page('Parent of A', self::SITE_A));
    $event = $this->event([$page], self::SITE_A_EN);

    $this->listener()->onReassign($event);

    self::assertSame([], self::reasons($event));
  }

  /**
   * A page under a page not attached to a domain that is not chosen: its parent must be reattached first.
   */
  public function testAPageUnderAnUnattachedPageNotChosenIsRefused(): void
  {
    $parent = $this->page('Unattached parent', self::DELETED);
    $page = $this->page('Page', self::DELETED, $parent);
    $event = $this->event([$page], self::SITE_A);

    $this->listener()->onReassign($event);

    self::assertSame([['errors.page_domain_parent_unattached', 'Page', 'Unattached parent']], self::reasons($event));

    $event = $this->event([$parent, $page], self::SITE_A);
    $this->listener()->onReassign($event);
    self::assertSame([], self::reasons($event), 'The parent chosen too.');
  }

  public function testASecondHomepageIsRefused(): void
  {
    $homepage = $this->page('Old homepage', self::DELETED);
    $homepage->setIsHomepage(true);
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::once())->method('retrieveHomepage')->with([self::SITE_A, DomainsManagement::DOMAIN_ID_MASTER], [$homepage->getId()])->willReturn($this->page('Homepage of A', self::SITE_A));
    $repository->expects(self::never())->method('selectKeynamesLike');
    $event = $this->event([$homepage], self::SITE_A);

    $this->listener($repository)->onReassign($event);

    self::assertSame([['errors.page_domain_homepage', 'Old homepage']], self::reasons($event));
  }

  public function testAHomepageGoesToADomainWithoutHomepage(): void
  {
    $homepage = $this->page('Old homepage', self::DELETED);
    $homepage->setIsHomepage(true);
    $repository = $this->createStub(PageRepository::class);
    $repository->method('retrieveHomepage')->willReturn(null);
    $repository->method('selectKeynamesLike')->willReturn([]);
    $event = $this->event([$homepage], self::SITE_B);

    $this->listener($repository)->onReassign($event);

    self::assertSame([], self::reasons($event));
  }

  /**
   * The pages that go there are excluded by the query of the homepage (NULL is read as the master domain: a homepage
   * of 3.1 moved to the master domain is not a second one); its result is not filtered after.
   */
  public function testThePagesMovedAreExcludedFromTheQueryOfTheHomepage(): void
  {
    $homepage = $this->page('Homepage of 3.1', null);
    $homepage->setIsHomepage(true);
    $child = $this->page('Child', null, $homepage);
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::once())->method('retrieveHomepage')
      ->with([self::SITE_A, DomainsManagement::DOMAIN_ID_MASTER], [$homepage->getId(), $child->getId()])
      ->willReturn(null);
    $repository->method('selectKeynamesLike')->willReturn([]);
    $event = $this->event([$homepage], self::SITE_A);

    $this->listener($repository)->onReassign($event);

    self::assertSame([], self::reasons($event));
  }

  /**
   * The homepage given by the repository is a homepage of the domain: refused, even when it is one of the pages moved
   * (the repository excludes them, the listener does not filter again).
   */
  public function testTheHomepageGivenByTheRepositoryIsASecondHomepage(): void
  {
    $homepage = $this->page('Homepage of 3.1', null);
    $homepage->setIsHomepage(true);
    $repository = $this->createStub(PageRepository::class);
    $repository->method('retrieveHomepage')->willReturn($this->page('Homepage of A', self::SITE_A));
    $event = $this->event([$homepage], self::SITE_A);

    $this->listener($repository)->onReassign($event);

    self::assertSame([['errors.page_domain_homepage', 'Homepage of 3.1']], self::reasons($event));
  }

  /**
   * A homepage cannot go to every domain (every site would have it): refused without query.
   */
  public function testAHomepageCannotGoToEveryDomain(): void
  {
    $homepage = $this->page('Old homepage', self::DELETED);
    $homepage->setIsHomepage(true);
    $other = $this->page('Other homepage', 'deleted-too');
    $other->setIsHomepage(true);
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::never())->method('retrieveHomepage');
    $repository->expects(self::never())->method('selectKeynamesLike');
    $event = $this->event([$homepage, $other], DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS);

    $this->reassign($this->listener($repository), $event);

    self::assertSame([
      ['errors.page_domain_homepage_all', 'Old homepage'],
      ['errors.page_domain_homepage_all', 'Other homepage'],
    ], self::reasons($event));
  }

  public function testTwoHomepagesCannotGoToTheSameDomain(): void
  {
    $first = $this->page('First homepage', self::DELETED);
    $first->setIsHomepage(true);
    $second = $this->page('Second homepage', 'deleted-too');
    $second->setIsHomepage(true);
    $repository = $this->createStub(PageRepository::class);
    $repository->method('retrieveHomepage')->willReturn(null);
    $event = $this->event([$first, $second], self::SITE_B);

    $this->listener($repository)->onReassign($event);

    self::assertSame([['errors.page_domain_homepage', 'Second homepage']], self::reasons($event));
  }

  /**
   * A key already used in the domain chosen is renamed "-2", "-3"..., in the branch too (the pages that go there are
   * not read); the user is told each key renamed.
   */
  public function testTheKeysAlreadyUsedAreRenamed(): void
  {
    $page = $this->page('Contact', self::DELETED, null, 'contact');
    $child = $this->page('Contact form', null, $page, 'contact');
    $grandChild = $this->page('Thanks', self::DELETED, $child, 'thanks');
    /**
     * @param list<string>|null $domainIds
     * @param list<string>      $excludedIds
     *
     * @return list<string>
     */
    $keynames = static function (string $keyname, ?array $domainIds, array $excludedIds) use ($page, $child, $grandChild): array {
      self::assertSame([self::SITE_A, DomainsManagement::DOMAIN_ID_MASTER], $domainIds);
      self::assertSame([$page->getId(), $child->getId(), $grandChild->getId()], $excludedIds, 'The pages moved keep their key.');

      return 'contact' === $keyname ? ['contact', 'contact-us'] : [];
    };
    $repository = $this->createMock(PageRepository::class);
    $repository->method('retrieveHomepage')->willReturn(null);
    $repository->expects(self::exactly(3))->method('selectKeynamesLike')->willReturnCallback($keynames);
    $event = $this->event([$page], self::SITE_A);
    $listener = $this->listener($repository);

    $listener->onReassign($event);
    self::assertSame('contact', $page->getKeyname(), 'Nothing is changed during the check (NAME).');
    self::assertSame([], $event->getNotices());
    $event->markApplying();
    $listener->onReassignApply($event);

    self::assertSame([], self::reasons($event));
    self::assertSame('contact-2', $page->getKeyname());
    self::assertSame('contact-3', $child->getKeyname(), 'The key given to the page is reserved.');
    self::assertSame('thanks', $grandChild->getKeyname());
    self::assertSame([
      ['message' => PageDomainReassignListener::NOTICE_KEYNAME_RENAMED, 'parameters' => ['%name%' => 'Contact', '%keyname%' => 'contact', '%new%' => 'contact-2']],
      ['message' => PageDomainReassignListener::NOTICE_KEYNAME_RENAMED, 'parameters' => ['%name%' => 'Contact form', '%keyname%' => 'contact', '%new%' => 'contact-3']],
    ], $event->getNotices());
  }

  /**
   * Two pages chosen with the same key, free in the domain: the first keeps it.
   */
  public function testTheSameKeyTwiceInThePagesMoved(): void
  {
    $first = $this->page('About', self::DELETED, null, 'about');
    $second = $this->page('About us', 'deleted-too', null, 'about');
    $repository = $this->createStub(PageRepository::class);
    $repository->method('selectKeynamesLike')->willReturn([]);
    $event = $this->event([$first, $second], self::SITE_B);

    $this->reassign($this->listener($repository), $event);

    self::assertSame('about', $first->getKeyname());
    self::assertSame('about-2', $second->getKeyname());
    self::assertCount(1, $event->getNotices());
  }

  public function testNothingIsRenamedWhenTheReassignmentIsRefused(): void
  {
    $page = $this->page('Contact', self::DELETED, $this->page('Parent of B', self::SITE_B), 'contact');
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::never())->method('selectKeynamesLike');
    $event = $this->event([$page], self::SITE_A);

    $this->reassign($this->listener($repository), $event);

    self::assertTrue($event->isRefused());
    self::assertSame('contact', $page->getKeyname());
    self::assertSame([], $event->getNotices());
  }

  public function testAnotherElementIsIgnored(): void
  {
    $article = new Article('Article');
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::never())->method('selectKeynamesLike');
    $repository->expects(self::never())->method('retrieveHomepage');
    $event = $this->event([$article], self::SITE_A);

    $this->reassign($this->listener($repository), $event);

    self::assertSame([$article], $event->getObjects());
    self::assertFalse($event->isRefused());
    self::assertSame([], $event->getNotices());
  }

  /**
   * Every domain: the keys are compared to the pages of every site (domains null), not only to the pages of every
   * domain.
   */
  public function testForEveryDomainTheKeysAreComparedToEverySite(): void
  {
    $page = $this->page('Contact', self::DELETED, null, 'contact');
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::once())->method('selectKeynamesLike')->with('contact', null, [$page->getId()])->willReturn(['contact']);
    $event = $this->event([$page], DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS);

    $this->reassign($this->listener($repository), $event);

    self::assertFalse($event->isRefused());
    self::assertSame('contact-2', $page->getKeyname());
    self::assertCount(1, $event->getNotices());
  }

  /**
   * NAME_APPLY renames in the order of DomainReassignEvent::getObjects(): the pages chosen first, then the sub-pages
   * added (not branch by branch).
   */
  public function testTheKeysAreRenamedInTheOrderOfTheObjects(): void
  {
    $first = $this->page('First', self::DELETED, null, 'first');
    $child = $this->page('Child of first', null, $first, 'same');
    $second = $this->page('Second', 'deleted-too', null, 'same');
    $event = $this->event([$first, $second], self::SITE_B);

    $this->reassign($this->listener(), $event);

    self::assertSame([$first, $second, $child], $event->getObjects());
    self::assertSame('same', $second->getKeyname(), 'A page chosen keeps its key before a sub-page added.');
    self::assertSame('same-2', $child->getKeyname());
  }

  /**
   * onReassignApply() alone (MODE_REPLACE): renames, never refuses nor adds (add() and refuse() are not allowed any
   * more).
   */
  public function testTheApplicationNeitherAddsNorRefuses(): void
  {
    $page = $this->page('Page', self::DELETED, $this->page('Parent of B', self::SITE_B));
    $this->page('Child', self::DELETED, $page);
    $event = $this->event([$page], self::SITE_A);
    $event->markApplying();

    $this->listener()->onReassignApply($event);

    self::assertSame([$page], $event->getObjects());
    self::assertFalse($event->isRefused());
  }

  /**
   * reassign
   * As DomainReassignment: NAME, then NAME_APPLY only without refusal.
   *
   * @param DomainReassignEvent<object> $event
   */
  private function reassign(PageDomainReassignListener $listener, DomainReassignEvent $event): void
  {
    $listener->onReassign($event);
    if ($event->isRefused())
    {
      return;
    }
    $event->markApplying();
    $listener->onReassignApply($event);
  }

  /**
   * isUnattached
   * As domain-bundle with several sites: a domain that does not exist, or no domain.
   */
  private static function isUnattached(?string $domainId): bool
  {
    return null === $domainId || \in_array($domainId, [self::DELETED, 'deleted-too'], true);
  }

  /**
   * reasons
   * The refusals of an event: reason, name of the page, name of the parent (when given).
   *
   * @param DomainReassignEvent<object> $event
   *
   * @return list<list<string>>
   */
  private static function reasons(DomainReassignEvent $event): array
  {
    $reasons = [];
    foreach ($event->getRefusals() as $refusal)
    {
      $reason = [$refusal['reason']];
      foreach (['%name%', '%parent%'] as $parameter)
      {
        if (\array_key_exists($parameter, $refusal['parameters']))
        {
          $reason[] = $refusal['parameters'][$parameter];
        }
      }
      $reasons[] = $reason;
    }

    return $reasons;
  }

  /**
   * @param list<Page|Article> $selected
   *
   * @return DomainReassignEvent<object>
   */
  private function event(array $selected, ?string $domainId, string $mode = DomainReassignEvent::MODE_REPLACE): DomainReassignEvent
  {
    return new DomainReassignEvent($mode, $domainId, $selected, self::isUnattached(...));
  }

  /**
   * listener
   * The listener on the domains of the tests (A master, B, the English domain of A); the repository finds no homepage
   * and no key by default.
   */
  private function listener(?PageRepository $repository = null): PageDomainReassignListener
  {
    if (null === $repository)
    {
      $repository = $this->createStub(PageRepository::class);
      $repository->method('retrieveHomepage')->willReturn(null);
      $repository->method('selectKeynamesLike')->willReturn([]);
    }
    $pageEntityManager = $this->createStub(PageEntityManager::class);
    $pageEntityManager->method('getRepository')->willReturn($repository);

    $siteA = $this->domain(self::SITE_A, true);
    $siteB = $this->domain(self::SITE_B, true);
    $english = $this->domain(self::SITE_A_EN, false);
    $english->setIsTranslate(true);
    $english->setMaster($siteA);
    $domains = [self::SITE_A => $siteA, self::SITE_B => $siteB, self::SITE_A_EN => $english];
    $domainsManagement = $this->createStub(DomainsManagement::class);
    $domainsManagement->method('getDomainMaster')->willReturn($siteA);
    $domainsManagement->method('resolveDomainId')->willReturnCallback(static fn (?string $domainId = DomainsManagement::DOMAIN_ID_MASTER): string => match ($domainId)
    {
      null, DomainsManagement::DOMAIN_ID_MASTER => self::SITE_A,
      default => $domainId,
    });
    $domainsManagement->method('getDomainById')->willReturnCallback(static fn (?string $id = null): ?Domain => $domains[(string) $id] ?? null);

    return new PageDomainReassignListener($pageEntityManager, new PageDomainIds($domainsManagement), new PageKeynames($pageEntityManager), $domainsManagement);
  }

  private function domain(string $id, bool $isMaster): Domain
  {
    $domain = new Domain();
    $domain->setId($id);
    $domain->setIsMaster($isMaster);

    return $domain;
  }

  private function page(string $name, ?string $domainId, ?Page $parent = null, ?string $keyname = null): Page
  {
    $page = new Page();
    $page->setCurrentLanguage('en');
    $page->setName($name);
    $page->setKeyname($keyname);
    $page->setDomainId($domainId);
    $parent?->addChild($page);

    return $page;
  }
}
