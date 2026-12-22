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

namespace Austral\WebsiteBundle\Bridge\Admin\Listener;

use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Event\SortAdminEvent;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Page\EntityQuery;
use Austral\Contracts\Domain\FilterByDomainInterface;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\WebsiteBundle\Bridge\Admin\PageAdmin;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Austral\WebsiteBundle\Page\PageDomainIds;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Austral Page Sort Listener.
 *
 * Listener of AdminEvents::SORT (action "sort" of admin-bundle, before the flush) for the module of the pages: the
 * lists of the tree are one sortable group (PageAdmin), so a page can be dropped in the sub-pages of another page. The
 * component sortable of design-bundle sends, with the new order of the list where the page was dropped (ids[]), the
 * page moved (field "item") and the parent of this list (field "parent", "" for the first level of the pages of all
 * the domains). When the parent changes, the page gets it: the flush of the action saves it, and seo-bundle makes the
 * URLs of the page and of its sub-pages again (with their redirections).
 *
 * Refused (400): a page or a parent that is not a page of the module (its variant: the pages of its domain), a page
 * not in the new order, no parent out of the pages of all the domains, a parent of another domain, a homepage that
 * changes its parent, a page moved under itself or one of its sub-pages, a new order that is not the sub-pages of the
 * parent (e.g. a page dropped in the section of the homepage, whose homepage is in the order). Denied (403): a new
 * parent without the right to edit the pages (the right to sort only sorts the sisters). Nothing is done without the
 * field "item" (without "parent": the page keeps its parent) nor for another module. No state.
 *
 * The position of a page is managed by the Gedmo Sortable listener, by parent (#[Gedmo\SortableGroup] on the parent,
 * positions from 0 among the sisters): the positions written by the action "sort" (1, 2, 3... for all the pages of the
 * module) are put back, and the page moved only gets its index in the new order of its list (with its new parent):
 * Gedmo moves its sisters. Its new position is the one of its next sister in the new order (moved up, or in a new
 * parent), the one of its previous sister (moved down), or -1, the end (a new parent, last): the positions of the
 * sisters do not need to follow each other.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PageSortListener
{
  /**
   * Field of the form of the new order: the id of the page moved.
   */
  public const string FIELD_ITEM = 'item';

  /**
   * Field of the form of the new order: the id of the parent of the list where the page was dropped.
   */
  public const string FIELD_PARENT = 'parent';

  /**
   * PageSortListener constructor
   *
   * @param EntityQuery       $entityQuery       The pages of the module (its variant and its restrictions)
   * @param PageEntityManager $pageEntityManager
   * @param PageDomainIds     $pageDomainIds
   */
  public function __construct(
    private readonly EntityQuery $entityQuery,
    private readonly PageEntityManager $pageEntityManager,
    private readonly PageDomainIds $pageDomainIds,
  ) {
  }

  /**
   * onSort
   * Changes the parent of the page moved, after the checks.
   *
   * @param SortAdminEvent $event
   *
   * @return void
   *
   * @throws BadRequestHttpException   when the move is refused
   * @throws AccessDeniedHttpException when the parent changes and the user cannot edit the pages
   */
  public function onSort(SortAdminEvent $event): void
  {
    $module = $event->getModule();
    $entityClass = $module->getEntityClass();
    $values = $event->getRequest()->request->all();
    if (null === $entityClass || !is_a($entityClass, PageInterface::class, true) || !\array_key_exists(self::FIELD_ITEM, $values))
    {
      return;
    }
    $itemId = $values[self::FIELD_ITEM];
    // Without "parent" (a list that is not a tree: the right to sort only), the page keeps its parent
    $parentId = $values[self::FIELD_PARENT] ?? null;
    if (!\is_string($itemId) || (null !== $parentId && !\is_string($parentId)))
    {
      throw new BadRequestHttpException('The page moved and its parent are identifiers.');
    }
    $ids = $this->ids($values['ids'] ?? []);
    if ('' === $itemId || !\in_array($itemId, $ids, true))
    {
      throw new BadRequestHttpException('The page moved is not in the new order.');
    }

    $pages = $this->pages($event, null === $parentId || '' === $parentId ? $ids : [...$ids, $parentId]);
    $item = $pages[$itemId] ?? throw new BadRequestHttpException('The page moved is not a page of the admin module.');
    $parent = null === $parentId ? $item->getParent() : $this->parent($event, $pages, $parentId);
    $changed = $item->getParent()?->getId() !== $parent?->getId();
    if ($changed && !$module->isGranted(ModuleAction::EDIT))
    {
      throw new AccessDeniedHttpException('Moving a page to another parent needs the right to edit the pages.');
    }
    if ($changed && $item->getIsHomepage())
    {
      throw new BadRequestHttpException('A homepage cannot change its parent.');
    }
    if (null !== $parent && PageAdmin::isInBranchOf($parent, $item))
    {
      throw new BadRequestHttpException('A page cannot be moved under itself or under one of its sub-pages.');
    }
    foreach ($ids as $id)
    {
      if ($id === $itemId)
      {
        continue;
      }
      $sister = $pages[$id] ?? null;
      if (null === $sister || $sister->getParent()?->getId() !== $parent?->getId())
      {
        throw new BadRequestHttpException('The pages of the new order are not the sub-pages of the parent.');
      }
    }
    $this->restorePositions($event);
    if ($changed)
    {
      $item->setParent($parent);
    }
    $position = $this->newPosition($item, $pages, $ids, $changed);
    if (null === $position)
    {
      return;
    }
    $item->setPosition($position);
    // The pages whose position was written are updated by the action
    if (!\in_array($item, $event->getObjects(), true))
    {
      $this->pageEntityManager->update($item, false);
    }
  }

  /**
   * newPosition
   * The new position of the page moved for Gedmo Sortable, null when it does not move.
   *
   * @param PageInterface                $item
   * @param array<string, PageInterface> $pages   The pages read, by id
   * @param list<string>                 $ids     The new order of its list
   * @param bool                         $changed Its parent changes
   *
   * @return int|null
   */
  private function newPosition(PageInterface $item, array $pages, array $ids, bool $changed): ?int
  {
    $index = (int) array_search($item->getId(), $ids, true);
    $next = isset($ids[$index + 1]) ? $pages[$ids[$index + 1]] ?? null : null;
    $previous = $index > 0 ? $pages[$ids[$index - 1]] ?? null : null;
    if ($changed)
    {
      return $next?->getPosition() ?? -1;
    }
    $position = $item->getPosition() ?? 0;
    if (null !== $next && null !== $next->getPosition() && $next->getPosition() < $position)
    {
      return $next->getPosition();
    }
    if (null !== $previous && null !== $previous->getPosition() && $previous->getPosition() > $position)
    {
      return $previous->getPosition();
    }

    return null;
  }

  /**
   * restorePositions
   * Puts back the positions written by the action "sort" (a numbering of all the pages of the module): the positions
   * of the pages are by parent, managed by Gedmo Sortable.
   *
   * @param SortAdminEvent $event
   *
   * @return void
   */
  private function restorePositions(SortAdminEvent $event): void
  {
    $unitOfWork = $this->pageEntityManager->getDoctrineEntityManager()->getUnitOfWork();
    foreach ($event->getObjects() as $object)
    {
      if (!$object instanceof PageInterface)
      {
        continue;
      }
      $original = $unitOfWork->getOriginalEntityData($object)['position'] ?? null;
      if (\is_int($original))
      {
        $object->setPosition($original);
      }
    }
  }

  /**
   * ids
   * The identifiers of the new order (field "ids"), as read by the action "sort".
   *
   * @param mixed $ids
   *
   * @return list<string>
   */
  private function ids(mixed $ids): array
  {
    if (!\is_array($ids))
    {
      return [];
    }

    return array_values(array_unique(array_filter(array_map(static fn (mixed $id): string => \is_scalar($id) ? (string) $id : '', $ids), static fn (string $id): bool => '' !== $id)));
  }

  /**
   * pages
   * The pages of the module among identifiers (the ones read by the action "sort" are the same objects), by id.
   *
   * @param SortAdminEvent $event
   * @param list<string>   $ids
   *
   * @return array<string, PageInterface>
   */
  private function pages(SortAdminEvent $event, array $ids): array
  {
    $pages = [];
    foreach ($this->entityQuery->findByIds($event->getModule(), $event->getRequest(), array_values(array_unique($ids)), QueryAdminEvent::CONTEXT_SORT) as $object)
    {
      if ($object instanceof PageInterface)
      {
        $pages[$object->getId()] = $object;
      }
    }

    return $pages;
  }

  /**
   * parent
   * The new parent: a page of the module and of its domain, or none ("") for the pages of all the domains only.
   *
   * @param SortAdminEvent               $event
   * @param array<string, PageInterface> $pages    The pages of the module read, by id
   * @param string                       $parentId
   *
   * @return PageInterface|null
   *
   * @throws BadRequestHttpException when the parent is refused
   */
  private function parent(SortAdminEvent $event, array $pages, string $parentId): ?PageInterface
  {
    $domainId = PageAdmin::domainId($event->getModule());
    if ('' === $parentId)
    {
      if (DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS !== $domainId)
      {
        throw new BadRequestHttpException('A page of a domain has a parent.');
      }

      return null;
    }
    $parent = $pages[$parentId] ?? throw new BadRequestHttpException('The parent is not a page of the admin module.');
    if (!$this->pageDomainIds->matches($parent instanceof FilterByDomainInterface ? $parent->getDomainId() : null, $domainId))
    {
      throw new BadRequestHttpException('The parent is a page of another domain.');
    }

    return $parent;
  }
}
