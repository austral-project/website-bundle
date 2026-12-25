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
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\EntityBundle\Event\EntityManagerEvent;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Austral\WebsiteBundle\Page\PageDomainIds;
use Austral\WebsiteBundle\Page\PageKeynames;

/**
 * Austral Page Duplicate Listener.
 *
 * Listener of austral.entity_manager.duplicate, after the listener of domain-bundle that gives the copy its domain:
 * - the copy of a page into another domain gets the homepage of this domain as parent;
 * - the copy of a homepage is not a homepage (one by site): a page under the homepage of its domain;
 * - its key stays unique in its domain: "<key>-2", "<key>-3"... when the key is taken (PageKeynames); a copy into
 *   every domain ("for-all-domains") is seen by every site: its key is compared to the keys of the pages of every
 *   domain.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PageDuplicateListener
{
  /**
   * Priority of the listener: after the listener of domain-bundle (0).
   */
  public const int PRIORITY = -10;

  /**
   * PageDuplicateListener constructor
   *
   * @param PageEntityManager $pageEntityManager
   * @param PageDomainIds     $pageDomainIds
   * @param PageKeynames      $pageKeynames
   */
  public function __construct(
    private readonly PageEntityManager $pageEntityManager,
    private readonly PageDomainIds $pageDomainIds,
    private readonly PageKeynames $pageKeynames,
  ) {
  }

  /**
   * duplicate
   *
   * @param EntityManagerEvent<object> $event
   *
   * @return void
   */
  public function duplicate(EntityManagerEvent $event): void
  {
    $page = $event->getObject();
    $source = $event->getSourceObject();
    if (!$page instanceof PageInterface || !$source instanceof PageInterface)
    {
      return;
    }
    $domainId = $page instanceof FilterByDomainInterface ? $page->getDomainId() : null;
    $sourceDomainId = $source instanceof FilterByDomainInterface ? $source->getDomainId() : null;
    $domainIds = $this->pageDomainIds->of($domainId);
    $repository = $this->pageEntityManager->getRepository();

    if ($page->getIsHomepage() || ($domainId !== $sourceDomainId && null !== $page->getParent()))
    {
      $page->setIsHomepage(false);
      $page->setParent($repository?->retrieveHomepage($domainIds));
    }

    $keyname = $source->getKeyname();
    if (null !== $keyname && '' !== $keyname)
    {
      // Every domain: the key is compared to the pages of every site
      $keynameDomainIds = DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS === $domainId ? null : $domainIds;
      $page->setKeyname($this->pageKeynames->unique($keyname, $keynameDomainIds));
    }
  }
}
