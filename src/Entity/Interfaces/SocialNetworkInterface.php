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
 * Austral Social Network Interface.
 *
 * A social network of the website (Facebook, LinkedIn, X...): its name, key, picto (an uploaded image, or a picto of
 * graphic-items-bundle), position, whether it is shown, and its URL by language (SocialNetworkTranslateInterface).
 *
 * @extends EntityInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface SocialNetworkInterface extends EntityInterface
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
   * getKeyname
   *
   * @return string|null
   */
  public function getKeyname(): ?string;

  /**
   * setKeyname
   * The value is turned into a key (keynameGenerator()).
   *
   * @param string|null $keyname
   *
   * @return $this
   */
  public function setKeyname(?string $keyname): static;

  /**
   * getIsActive
   * Whether the social network is shown on the website.
   *
   * @return bool
   */
  public function getIsActive(): bool;

  /**
   * setIsActive
   *
   * @param bool $isActive
   *
   * @return $this
   */
  public function setIsActive(bool $isActive): static;

  /**
   * getGraphicItemIcon
   * The picto of graphic-items-bundle (<library>/<name>), chosen in the admin when graphic-items-bundle is installed.
   *
   * @return string|null
   */
  public function getGraphicItemIcon(): ?string;

  /**
   * setGraphicItemIcon
   *
   * @param string|null $graphicItemIcon
   *
   * @return $this
   */
  public function setGraphicItemIcon(?string $graphicItemIcon): static;

  /**
   * getPicto
   * The file name of the uploaded picto (entity-file-bundle).
   *
   * @return string|null
   */
  public function getPicto(): ?string;

  /**
   * setPicto
   *
   * @param string|null $picto
   *
   * @return $this
   */
  public function setPicto(?string $picto): static;

  /**
   * getPictoReelname
   *
   * @return string|null
   */
  public function getPictoReelname(): ?string;

  /**
   * setPictoReelname
   *
   * @param string|null $pictoReelname
   *
   * @return $this
   */
  public function setPictoReelname(?string $pictoReelname): static;

  /**
   * getPictoAlt
   *
   * @return string|null
   */
  public function getPictoAlt(): ?string;

  /**
   * setPictoAlt
   *
   * @param string|null $pictoAlt
   *
   * @return $this
   */
  public function setPictoAlt(?string $pictoAlt): static;

  /**
   * getPosition
   *
   * @return int|null
   */
  public function getPosition(): ?int;

  /**
   * setPosition
   *
   * @param int|null $position
   *
   * @return $this
   */
  public function setPosition(?int $position): static;

  /**
   * getUrl
   * The URL of the current translation, null when the social network has none in its current language.
   *
   * @return string|null
   */
  public function getUrl(): ?string;
}
