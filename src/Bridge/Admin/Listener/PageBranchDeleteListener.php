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

use Austral\AdminBundle\Event\DeleteAdminEvent;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Austral\WebsiteBundle\Exception\PageHasChildrenException;

/**
 * Austral Page Branch Delete Listener.
 *
 * The sub-pages of a page deleted in the admin (AdminEvents::DELETE). Another bundle can replace the deletion (e.g.
 * trash-bundle, priority -10, which puts the page in the trash with its sub-pages): the event stops there, and nothing is
 * deleted here.
 * - refuseHomepage, before the replacement: the homepage of a site that has sub-pages is refused, its branch is the whole
 *   site. The other pages that have sub-pages are refused by PageDeleteListener when they are really deleted;
 * - deleteChildren, after it: the action "delete all" reads the pages in any order and by batches, the sub-pages of a page
 *   are deleted with it, the deepest ones first.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PageBranchDeleteListener
{
  /**
   * PageBranchDeleteListener constructor
   *
   * @param PageEntityManager $pageEntityManager
   */
  public function __construct(private readonly PageEntityManager $pageEntityManager)
  {
  }

  /**
   * refuseHomepage
   *
   * @param DeleteAdminEvent $event
   *
   * @return void
   */
  public function refuseHomepage(DeleteAdminEvent $event): void
  {
    $page = $event->getObject();
    if ($page instanceof PageInterface && $page->getIsHomepage() && !self::isTruncate($event) && [] !== $this->pageEntityManager->selectRemainingChildrenIds($page))
    {
      $event->refuse(PageHasChildrenException::MESSAGE_KEY, ['%name%' => $page->getName() ?? $page->getKeyname() ?? $page->getId()]);
    }
  }

  /**
   * deleteChildren
   *
   * @param DeleteAdminEvent $event
   *
   * @return void
   */
  public function deleteChildren(DeleteAdminEvent $event): void
  {
    $page = $event->getObject();
    if ($page instanceof PageInterface && self::isTruncate($event))
    {
      $this->deleteBranch($page);
    }
  }

  /**
   * deleteBranch
   *
   * @param PageInterface $page
   *
   * @return void
   */
  private function deleteBranch(PageInterface $page): void
  {
    foreach ($this->pageEntityManager->selectRemainingChildrenIds($page) as $childId)
    {
      $child = $this->pageEntityManager->retrieveById($childId);
      if ($child instanceof PageInterface)
      {
        $this->deleteBranch($child);
        $this->pageEntityManager->delete($child, false);
      }
    }
  }

  /**
   * isTruncate
   *
   * @param DeleteAdminEvent $event
   *
   * @return bool
   */
  private static function isTruncate(DeleteAdminEvent $event): bool
  {
    return ModuleAction::TRUNCATE === $event->getRequest()->attributes->get(AdminRouteLoader::ATTRIBUTE_ACTION);
  }
}
