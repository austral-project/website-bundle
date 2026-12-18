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

namespace Austral\WebsiteBundle\Entity\Interfaces;

use Austral\SeoBundle\Entity\Interfaces\TreePageInterface;

/**
 * Austral Website Page Parent Interface.
 *
 * An object of the application (an article, a service...) whose URL is under the URL of the page listing its class
 * (PageInterface::getEntityExtends()) in its domain. When seo-bundle asks the parent of the object
 * (TreePageParentEvent), website-bundle gives the first of these pages accepted by checkTreePageParent(). Use
 * TreePageParentTrait of seo-bundle to keep the parent given.
 *
 * @template T of object
 *
 * @extends TreePageInterface<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface WebsitePageParentInterface extends TreePageInterface
{
  /**
   * checkTreePageParent
   * Whether a page listing the class of the object can be its parent (true to accept every page).
   *
   * @param PageInterface $page
   *
   * @return bool
   */
  public function checkTreePageParent(PageInterface $page): bool;
}
