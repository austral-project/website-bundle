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

use Doctrine\Common\Collections\Collection;

/**
 * Austral Config Translate Interface.
 *
 * The values of a variable in a language, and its values by domain in this language.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface ConfigTranslateInterface extends ConfigValueInterface
{
  /**
   * getValuesByDomain
   *
   * @return Collection<int, ConfigValueByDomainInterface>
   */
  public function getValuesByDomain(): Collection;

  /**
   * setValuesByDomain
   *
   * @param Collection<int, ConfigValueByDomainInterface> $valuesByDomain
   *
   * @return $this
   */
  public function setValuesByDomain(Collection $valuesByDomain): static;

  /**
   * addValueByDomain
   *
   * @param ConfigValueByDomainInterface $valueByDomain
   *
   * @return $this
   */
  public function addValueByDomain(ConfigValueByDomainInterface $valueByDomain): static;

  /**
   * getValueByDomainId
   * The values of a domain, null when the domain has none.
   *
   * @param string $domainId
   *
   * @return ConfigValueByDomainInterface|null
   */
  public function getValueByDomainId(string $domainId): ?ConfigValueByDomainInterface;
}
