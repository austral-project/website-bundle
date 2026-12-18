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
use Austral\SeoBundle\Entity\Interfaces\TreePageInterface;
use Austral\SeoBundle\Event\TreePageParentEvent;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\Entity\Interfaces\WebsitePageParentInterface;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Austral\WebsiteBundle\Page\PageDomainIds;
use Doctrine\Persistence\Proxy;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Tree Page Parent Listener.
 *
 * Listener of TreePageParentEvent (seo-bundle asks the parent of an object without parent in memory, when its URLs are
 * generated): for an object implementing WebsitePageParentInterface, the first page (by position) listing its class
 * in entityExtends, in the domain of the URL context (its pages, its "master" pages, the pages of all the domains),
 * accepted by checkTreePageParent(). The pages with entityExtends are loaded once, at the first event (the URLs are
 * generated when objects are written), and forgotten by reset() (kernel.reset).
 *
 * Replaces the postLoad of 3.1 (EntityManagerListener::addTreePageParent()): nothing is done when an object is read.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TreePageParentListener implements ResetInterface
{
  /**
   * @var array<string, list<PageInterface>>|null pages by class of entityExtends
   */
  private ?array $pagesByClass = null;

  /**
   * TreePageParentListener constructor
   *
   * @param PageEntityManager $pageEntityManager
   * @param PageDomainIds     $pageDomainIds
   */
  public function __construct(
    private readonly PageEntityManager $pageEntityManager,
    private readonly PageDomainIds $pageDomainIds,
  ) {
  }

  /**
   * onTreePageParent
   *
   * @param TreePageParentEvent<object> $event
   *
   * @return void
   */
  public function onTreePageParent(TreePageParentEvent $event): void
  {
    $object = $event->getObject();
    if (null !== $event->getParent() || !$object instanceof WebsitePageParentInterface)
    {
      return;
    }
    $domainId = $event->getContext()->domainId;
    // A Doctrine proxy is compared with the class of its entity (entityExtends lists entity classes)
    $class = $object instanceof Proxy ? (get_parent_class($object) ?: $object->getClassnameForMapping()) : $object->getClassnameForMapping();
    foreach ($this->pagesByClass()[$class] ?? [] as $page)
    {
      if ($page instanceof TreePageInterface
        && $this->pageDomainIds->matches($page instanceof FilterByDomainInterface ? $page->getDomainId() : null, $domainId, true)
        && $object->checkTreePageParent($page))
      {
        $event->setParent($page);

        return;
      }
    }
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->pagesByClass = null;
  }

  /**
   * pagesByClass
   * The pages with entityExtends by class listed, loaded at the first call.
   *
   * @return array<string, list<PageInterface>>
   */
  private function pagesByClass(): array
  {
    if (null === $this->pagesByClass)
    {
      $this->pagesByClass = [];
      foreach ($this->pageEntityManager->getRepository()?->selectByEntityExtends() ?? [] as $page)
      {
        foreach ($page->getEntityExtendsClasses() as $class)
        {
          $this->pagesByClass[ltrim($class, '\\')][] = $page;
        }
      }
    }

    return $this->pagesByClass;
  }
}
