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

namespace Austral\WebsiteBundle\Listener;

use Austral\Contracts\Domain\FilterByDomainInterface;
use Austral\DomainBundle\Event\DomainReassignEvent;
use Austral\DomainBundle\Event\DomainUnattachedEvent;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Austral\WebsiteBundle\Page\PageDomainIds;
use Austral\WebsiteBundle\Page\PageKeynames;

/**
 * Austral Page Domain Reassign Listener.
 *
 * The pages in the page "Elements to attach" of domain-bundle (module domain/unattached): a page and its sub-pages
 * stay in the same site (seo-bundle refuses a parent of another site, InvalidTreePageParentException).
 * - DomainUnattachedEvent: a page whose parent is listed too is removed from the list (it goes with the branch of its
 *   parent): only the roots of the branches are listed;
 * - DomainReassignEvent::NAME (MODE_REPLACE; the pages have one domain; nothing is changed): the sub-pages not
 *   attached to a domain are added (the whole branch); the reassignment is refused when a page chosen is under a page
 *   of another site or under a page not attached to a domain (not chosen), when a sub-page attached to a domain is in
 *   another site, when a homepage goes to every domain ("for-all-domains"), or when the domain chosen already has a
 *   homepage and a homepage goes there (or two homepages go there);
 * - DomainReassignEvent::NAME_APPLY (only when nothing was refused, the domains already changed): a key already used
 *   in the domain chosen, or twice in the pages that go there, is renamed "<key>-2", "<key>-3"... as for the copy of a
 *   page (PageKeynames), and the user is told (DomainReassignEvent::notify()). For "for-all-domains", the keys of the
 *   pages of every site are read (the page is seen by every site).
 * Two pages reattached at the same time by two users can get the same key: there is no unique constraint on the key
 * in the database (the check is made by queries before the flush).
 *
 * A page belongs to a domain as for the URLs of seo-bundle: a page of every domain under a page of every domain only, a
 * page of a site under a page of the same site or of every domain, a page of the domain of a language under a page of
 * its site. No state.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PageDomainReassignListener
{
  /**
   * Translation key of the message of a key renamed.
   */
  public const string NOTICE_KEYNAME_RENAMED = 'notices.page_domain_keyname_renamed';

  /**
   * PageDomainReassignListener constructor
   *
   * @param PageEntityManager         $pageEntityManager
   * @param PageDomainIds             $pageDomainIds
   * @param PageKeynames              $pageKeynames
   * @param DomainsManagement<object> $domainsManagement
   */
  public function __construct(
    private readonly PageEntityManager $pageEntityManager,
    private readonly PageDomainIds $pageDomainIds,
    private readonly PageKeynames $pageKeynames,
    private readonly DomainsManagement $domainsManagement,
  ) {
  }

  /**
   * onUnattached
   * Listener of austral.domain.unattached: removes the pages whose parent is listed.
   *
   * @param DomainUnattachedEvent<object> $event
   *
   * @return void
   */
  public function onUnattached(DomainUnattachedEvent $event): void
  {
    $listed = [];
    foreach ($event->getAllElements() as $element)
    {
      if ($element instanceof PageInterface)
      {
        $listed[$element->getId()] = true;
      }
    }
    foreach ($event->getAllElements() as $element)
    {
      // The id of a parent not loaded is read without loading it
      $parent = $element instanceof PageInterface ? $element->getParent() : null;
      if (null !== $parent && \array_key_exists($parent->getId(), $listed))
      {
        $event->remove($element);
      }
    }
  }

  /**
   * onReassign
   * Listener of austral.domain.reassign (check, nothing is changed): adds the branches of the pages chosen, refuses
   * what would break a tree, give a second homepage or a homepage to every domain.
   *
   * @param DomainReassignEvent<object> $event
   *
   * @return void
   */
  public function onReassign(DomainReassignEvent $event): void
  {
    $domainId = $event->getDomainId();
    if (DomainReassignEvent::MODE_REPLACE !== $event->getMode() || null === $domainId)
    {
      return;
    }
    $selected = [];
    foreach ($event->getSelected() as $object)
    {
      $selected[spl_object_id($object)] = true;
    }

    /** @var array<int, PageInterface> $pages */
    $pages = [];
    foreach ($event->getSelected() as $page)
    {
      if (!$page instanceof PageInterface)
      {
        continue;
      }
      $parent = $page->getParent();
      if (null !== $parent && !\array_key_exists(spl_object_id($parent), $selected))
      {
        $parentDomainId = $parent instanceof FilterByDomainInterface ? $parent->getDomainId() : null;
        if ($event->isUnattached($parentDomainId))
        {
          $event->refuse($page, 'errors.page_domain_parent_unattached', ['%name%' => (string) $page, '%parent%' => (string) $parent]);
        }
        elseif (!$this->isAllowedUnder($domainId, $parentDomainId))
        {
          $event->refuse($page, 'errors.page_domain_parent', ['%name%' => (string) $page, '%parent%' => (string) $parent]);
        }
      }
      $this->addBranch($event, $page, $domainId, $pages);
    }
    if ([] === $pages)
    {
      return;
    }
    $this->checkHomepages($event, $pages, $domainId);
  }

  /**
   * onReassignApply
   * Listener of austral.domain.reassign.apply (only when nothing was refused): renames the keys already used.
   *
   * @param DomainReassignEvent<object> $event
   *
   * @return void
   */
  public function onReassignApply(DomainReassignEvent $event): void
  {
    $domainId = $event->getDomainId();
    if (DomainReassignEvent::MODE_REPLACE !== $event->getMode() || null === $domainId)
    {
      return;
    }
    /** @var array<int, PageInterface> $pages */
    $pages = [];
    foreach ($event->getObjects() as $object)
    {
      if ($object instanceof PageInterface)
      {
        $pages[spl_object_id($object)] = $object;
      }
    }
    if ([] !== $pages)
    {
      $this->renameKeys($event, $pages, $domainId);
    }
  }

  /**
   * addBranch
   * Adds the sub-pages not attached to a domain of a page (recursively); a sub-page attached to a domain stays as it
   * is, and must be in the domain chosen.
   *
   * @param DomainReassignEvent<object> $event
   * @param PageInterface               $page
   * @param string                      $domainId Domain chosen
   * @param array<int, PageInterface>   $pages    Pages to reattach, by object id
   *
   * @return void
   */
  private function addBranch(DomainReassignEvent $event, PageInterface $page, string $domainId, array &$pages): void
  {
    $pages[spl_object_id($page)] = $page;
    foreach ($page->getChildren() as $child)
    {
      if (!$child instanceof FilterByDomainInterface || \array_key_exists(spl_object_id($child), $pages))
      {
        continue;
      }
      $childDomainId = $child->getDomainId();
      if ($event->isUnattached($childDomainId))
      {
        $event->add($child);
        $this->addBranch($event, $child, $domainId, $pages);
      }
      elseif (!$this->isAllowedUnder($childDomainId, $domainId))
      {
        $event->refuse($child, 'errors.page_domain_child', ['%name%' => (string) $child, '%parent%' => (string) $page]);
      }
    }
  }

  /**
   * checkHomepages
   * Refuses a homepage going to every domain ("for-all-domains"), a homepage going to a domain that already has one
   * (the pages that go there are not read), and a second homepage among the pages that go there.
   *
   * @param DomainReassignEvent<object> $event
   * @param array<int, PageInterface>   $pages    Pages to reattach
   * @param string                      $domainId Domain chosen
   *
   * @return void
   */
  private function checkHomepages(DomainReassignEvent $event, array $pages, string $domainId): void
  {
    $homepages = array_values(array_filter($pages, static fn (PageInterface $page): bool => $page->getIsHomepage()));
    if ([] === $homepages)
    {
      return;
    }
    if (DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS === $domainId)
    {
      foreach ($homepages as $homepage)
      {
        $event->refuse($homepage, 'errors.page_domain_homepage_all', ['%name%' => (string) $homepage]);
      }

      return;
    }
    $ids = array_values(array_map(static fn (PageInterface $page): string => $page->getId(), $pages));
    $existing = $this->pageEntityManager->getRepository()?->retrieveHomepage($this->pageDomainIds->of($domainId), $ids);
    foreach ($homepages as $index => $homepage)
    {
      if (null !== $existing || $index > 0)
      {
        $event->refuse($homepage, 'errors.page_domain_homepage', ['%name%' => (string) $homepage]);
      }
    }
  }

  /**
   * renameKeys
   * Renames a key already used in the domain chosen (the pages that go there are not read; every site for
   * "for-all-domains"), or already given to another page that goes there: "<key>-2", "<key>-3"... (PageKeynames), in
   * the order of DomainReassignEvent::getObjects() (the pages chosen first, then the sub-pages added). The user is
   * told each key renamed.
   *
   * @param DomainReassignEvent<object> $event
   * @param array<int, PageInterface>   $pages    Pages to reattach
   * @param string                      $domainId Domain chosen
   *
   * @return void
   */
  private function renameKeys(DomainReassignEvent $event, array $pages, string $domainId): void
  {
    // Every domain: the page is seen by every site, its key is compared to the pages of every domain
    $domainIds = DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS === $domainId ? null : $this->pageDomainIds->of($domainId);
    $excludedIds = array_values(array_map(static fn (PageInterface $page): string => $page->getId(), $pages));
    /** @var array<string, true> $reserved */
    $reserved = [];
    foreach ($pages as $page)
    {
      $keyname = $page->getKeyname();
      if (null === $keyname || '' === $keyname)
      {
        continue;
      }
      $unique = $this->pageKeynames->unique($keyname, $domainIds, $reserved, $excludedIds);
      if ($unique !== $keyname)
      {
        $page->setKeyname($unique);
        $event->notify(self::NOTICE_KEYNAME_RENAMED, ['%name%' => (string) $page, '%keyname%' => $keyname, '%new%' => $unique]);
      }
    }
  }

  /**
   * isAllowedUnder
   * Whether a page of a domain can be under a page of another domain (the contexts of its URLs are in the ones of its
   * parent): every domain under every domain only, a site under the same site or every domain, the domain of a
   * language under its site. NULL and "master" are the master domain.
   *
   * @param string|null $domainId       Domain of the page
   * @param string|null $parentDomainId Domain of the parent
   *
   * @return bool
   */
  private function isAllowedUnder(?string $domainId, ?string $parentDomainId): bool
  {
    if (DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS === $parentDomainId)
    {
      return true;
    }
    if (DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS === $domainId)
    {
      return false;
    }
    $id = $this->domainsManagement->resolveDomainId($domainId ?? DomainsManagement::DOMAIN_ID_MASTER);
    $parentId = $this->domainsManagement->resolveDomainId($parentDomainId ?? DomainsManagement::DOMAIN_ID_MASTER);
    if ($id === $parentId)
    {
      return true;
    }
    $domain = null !== $id ? $this->domainsManagement->getDomainById($id) : null;

    return null !== $domain && $domain->getIsTranslate() && null !== $parentId && $domain->getMaster()?->getId() === $parentId;
  }
}
