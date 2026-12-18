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

use Austral\Contracts\File\FileInterface;

/**
 * Austral Config Value Interface.
 *
 * The values of a variable of the website: the ones of a translation (ConfigTranslateInterface), or the ones of a
 * domain (ConfigValueByDomainInterface).
 *
 * @extends FileInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface ConfigValueInterface extends FileInterface
{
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
   * getFile
   *
   * @return string|null
   */
  public function getFile(): ?string;

  /**
   * setFile
   *
   * @param string|null $file
   *
   * @return $this
   */
  public function setFile(?string $file): static;

  /**
   * getContentText
   *
   * @return string|null
   */
  public function getContentText(): ?string;

  /**
   * setContentText
   *
   * @param string|null $contentText
   *
   * @return $this
   */
  public function setContentText(?string $contentText): static;

  /**
   * getContentBoolean
   *
   * @return bool
   */
  public function getContentBoolean(): bool;

  /**
   * setContentBoolean
   *
   * @param bool $contentBoolean
   *
   * @return $this
   */
  public function setContentBoolean(bool $contentBoolean): static;

  /**
   * getInternalLink
   * The key of the linked object ("<class or key>:<id>", "<class or key>::<id>", "<class or key>_<id>", or
   * "ROUTE_<route>" for a route without parameter).
   *
   * @return string|null
   */
  public function getInternalLink(): ?string;

  /**
   * setInternalLink
   *
   * @param string|null $internalLink
   *
   * @return $this
   */
  public function setInternalLink(?string $internalLink): static;
}
