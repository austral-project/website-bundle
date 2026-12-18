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

use Austral\Contracts\Domain\FilterByDomainInterface;

/**
 * Austral Config Value By Domain Interface.
 *
 * The values of a variable for a domain (getDomainId()), in the language of its translation.
 *
 * @extends FilterByDomainInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface ConfigValueByDomainInterface extends ConfigValueInterface, FilterByDomainInterface
{
  /**
   * getConfig
   * The translation of the variable.
   *
   * @return ConfigTranslateInterface|null
   */
  public function getConfig(): ?ConfigTranslateInterface;

  /**
   * setConfig
   *
   * @param ConfigTranslateInterface $config
   *
   * @return $this
   */
  public function setConfig(ConfigTranslateInterface $config): static;
}
