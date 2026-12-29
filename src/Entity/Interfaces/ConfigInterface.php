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
 * Austral Config Interface.
 *
 * A variable of the website (%keyname% in the pages): its type (Config\ConfigType), its translated values, and its
 * values by domain when withDomain is true.
 *
 * @extends EntityInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface ConfigInterface extends EntityInterface
{
  /**
   * Length of the column of the key.
   */
  public const int KEYNAME_MAX_LENGTH = 255;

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
   * getType
   * A value of Config\ConfigType.
   *
   * @return string
   */
  public function getType(): string;

  /**
   * setType
   *
   * @param string $type
   *
   * @return $this
   */
  public function setType(string $type): static;

  /**
   * getWithDomain
   * Whether the values are given by domain (ConfigValueByDomain).
   *
   * @return bool
   */
  public function getWithDomain(): bool;

  /**
   * setWithDomain
   *
   * @param bool $withDomain
   *
   * @return $this
   */
  public function setWithDomain(bool $withDomain): static;

  /**
   * getIsExposed
   * Whether the value of the variable can be given outside the pages of the site, e.g. by the API of api-bundle. False
   * by default: a variable can hold a value that no page shows.
   *
   * @return bool
   */
  public function getIsExposed(): bool;

  /**
   * setIsExposed
   *
   * @param bool $isExposed
   *
   * @return $this
   */
  public function setIsExposed(bool $isExposed): static;

  /**
   * getFunctionName
   * Name of the function of a variable of type function-name (ConfigVariableFunctionEvent).
   *
   * @return string|null
   */
  public function getFunctionName(): ?string;

  /**
   * setFunctionName
   *
   * @param string|null $functionName
   *
   * @return $this
   */
  public function setFunctionName(?string $functionName): static;

  /**
   * getContentText
   * The text of the current translation.
   *
   * @return string|null
   *
   * @throws \Exception
   */
  public function getContentText(): ?string;

  /**
   * getContentBoolean
   * The boolean of the current translation.
   *
   * @return bool
   *
   * @throws \Exception
   */
  public function getContentBoolean(): bool;

  /**
   * getInternalLink
   * The internal link of the current translation.
   *
   * @return string|null
   *
   * @throws \Exception
   */
  public function getInternalLink(): ?string;

  /**
   * getImage
   * The image of the current translation.
   *
   * @return string|null
   *
   * @throws \Exception
   */
  public function getImage(): ?string;

  /**
   * getFile
   * The file of the current translation.
   *
   * @return string|null
   *
   * @throws \Exception
   */
  public function getFile(): ?string;
}
