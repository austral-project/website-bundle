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

use Austral\Contracts\Entity\EntityInterface;

/**
 * Austral Page Translate Interface.
 *
 * The translation of a page: its name, H1, summary and image, and its content blocks; the owner of the blocks of the
 * container "hero-banner" (HeroBannerInterface).
 *
 * @extends EntityInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface PageTranslateInterface extends EntityInterface, HeroBannerInterface
{
  /**
   * getName
   *
   * @return string|null
   */
  public function getName(): ?string;

  /**
   * setName
   *
   * @param string|null $name
   *
   * @return $this
   */
  public function setName(?string $name): static;

  /**
   * getRefH1
   *
   * @return string|null
   */
  public function getRefH1(): ?string;

  /**
   * setRefH1
   *
   * @param string|null $refH1
   *
   * @return $this
   */
  public function setRefH1(?string $refH1): static;

  /**
   * getRefH1OrDefault
   * The H1, the name without H1.
   *
   * @return string|null
   */
  public function getRefH1OrDefault(): ?string;

  /**
   * getSummary
   *
   * @return string|null
   */
  public function getSummary(): ?string;

  /**
   * setSummary
   *
   * @param string|null $summary
   *
   * @return $this
   */
  public function setSummary(?string $summary): static;

  /**
   * getImage
   *
   * @return string|null
   */
  public function getImage(): ?string;

  /**
   * setImage
   *
   * @param string|null $image
   *
   * @return $this
   */
  public function setImage(?string $image): static;

  /**
   * getImageAlt
   *
   * @return string|null
   */
  public function getImageAlt(): ?string;

  /**
   * setImageAlt
   *
   * @param string|null $imageAlt
   *
   * @return $this
   */
  public function setImageAlt(?string $imageAlt): static;

  /**
   * getImageReelname
   *
   * @return string|null
   */
  public function getImageReelname(): ?string;

  /**
   * setImageReelname
   *
   * @param string|null $imageReelname
   *
   * @return $this
   */
  public function setImageReelname(?string $imageReelname): static;
}
