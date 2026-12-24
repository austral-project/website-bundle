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

/**
 * Austral Hero Banner Interface.
 *
 * An owner of the container "hero-banner" (HeroBannerProvider): the pages, their translations, and the entities of the
 * application with an area that accepts the container in austral_content_block.areas (e.g. a project). The owner of the
 * blocks may be its translation: the banner reads the translation when it implements this interface, its master
 * otherwise. The image is the field "image" of the master, which is a FileInterface (entity-file-bundle).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface HeroBannerInterface
{
  /**
   * getRefH1OrDefault
   * The H1 of the banner, the name of the object without H1.
   *
   * @return string|null
   *
   * @throws \Exception
   */
  public function getRefH1OrDefault(): ?string;

  /**
   * getSummary
   * The text of the banner, unless the banner has its own.
   *
   * @return string|null
   *
   * @throws \Exception
   */
  public function getSummary(): ?string;

  /**
   * getImage
   * The file of the image of the banner (field "image"), when its media is the image of the object.
   *
   * @return string|null
   *
   * @throws \Exception
   */
  public function getImage(): ?string;

  /**
   * getImageAlt
   * The alternative text of the image.
   *
   * @return string|null
   *
   * @throws \Exception
   */
  public function getImageAlt(): ?string;
}
