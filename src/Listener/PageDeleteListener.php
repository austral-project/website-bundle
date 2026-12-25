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

use Austral\EntityBundle\Event\EntityManagerEvent;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Austral\WebsiteBundle\Exception\PageHasChildrenException;
use Doctrine\ORM\Event\OnFlushEventArgs;

/**
 * Austral Page Delete Listener.
 *
 * A page that has sub-pages is not deleted (PageHasChildrenException), or the database would delete them without
 * Doctrine: their URLs and their content blocks would stay alone. A sub-page deleted in the same flush does not count.
 * - austral.entity_manager.delete: refused before anything is changed (the files of a page are deleted as soon as it is
 *   removed from Doctrine);
 * - onFlush: the pages removed from Doctrine without the entity manager of Austral.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PageDeleteListener
{
  /**
   * PageDeleteListener constructor
   *
   * @param PageEntityManager $pageEntityManager
   */
  public function __construct(private readonly PageEntityManager $pageEntityManager)
  {
  }

  /**
   * delete
   *
   * @param EntityManagerEvent<object> $event
   *
   * @return void
   */
  public function delete(EntityManagerEvent $event): void
  {
    $page = $event->getObject();
    if ($page instanceof PageInterface)
    {
      $this->checkChildren($page);
    }
  }

  /**
   * onFlush
   *
   * @param OnFlushEventArgs $args
   *
   * @return void
   */
  public function onFlush(OnFlushEventArgs $args): void
  {
    foreach ($args->getObjectManager()->getUnitOfWork()->getScheduledEntityDeletions() as $entity)
    {
      if ($entity instanceof PageInterface)
      {
        $this->checkChildren($entity);
      }
    }
  }

  /**
   * checkChildren
   *
   * @param PageInterface $page
   *
   * @return void
   *
   * @throws PageHasChildrenException when the page keeps sub-pages
   */
  private function checkChildren(PageInterface $page): void
  {
    $count = \count($this->pageEntityManager->selectRemainingChildrenIds($page));
    if ($count > 0)
    {
      throw new PageHasChildrenException($page->getName() ?? $page->getKeyname() ?? $page->getId(), $count);
    }
  }
}
