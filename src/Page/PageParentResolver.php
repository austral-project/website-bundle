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

namespace Austral\WebsiteBundle\Page;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Entity\Interfaces\TreePageInterface;
use Austral\SeoBundle\Event\TreePageParentEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Austral Page Parent Resolver.
 *
 * The parent page of the object shown (template variable "pageParent"): the parent in memory for the domain of the
 * context (TreePageInterface::getTreePageParent()), otherwise the one given by the listeners of TreePageParentEvent of
 * seo-bundle (TreePageParentListener for a WebsitePageParentInterface: the page listing its class in entityExtends),
 * kept on the object when it can hold it (addTreePageParent() of TreePageParentTrait). Replaces the postLoad of 3.1,
 * for the object shown only. No state.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class PageParentResolver
{
  /**
   * PageParentResolver constructor
   *
   * @param EventDispatcherInterface $eventDispatcher
   */
  public function __construct(private readonly EventDispatcherInterface $eventDispatcher)
  {
  }

  /**
   * parentOf
   * The parent page of an object in a context, null when the object is not a TreePageInterface or has no parent.
   *
   * @param object     $object
   * @param UrlContext $context
   *
   * @return TreePageInterface<object>|null
   */
  public function parentOf(object $object, UrlContext $context): ?TreePageInterface
  {
    if (!$object instanceof TreePageInterface)
    {
      return null;
    }
    $parent = $object->getTreePageParent($context->domainId);
    if (null !== $parent)
    {
      return $parent;
    }
    /** @var TreePageParentEvent<object> $event */
    $event = $this->eventDispatcher->dispatch(new TreePageParentEvent($object, $context), TreePageParentEvent::NAME);
    $parent = $event->getParent();
    if (null === $parent || $parent === $object)
    {
      return null;
    }
    if (method_exists($object, 'addTreePageParent'))
    {
      $object->addTreePageParent($parent, $context->domainId);
    }

    return $parent;
  }
}
