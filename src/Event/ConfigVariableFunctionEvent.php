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

namespace Austral\WebsiteBundle\Event;

use Austral\WebsiteBundle\Entity\Interfaces\ConfigInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Austral Config Variable Function Event.
 *
 * The value of a variable of type function-name: dispatched as "<EVENT_AUSTRAL_CONFIG_VARIABLE_FUNCTION_BASE>.<function
 * name of the variable>" when the variables of the request are computed (first use). The listener of the application
 * gives the value with setValue(); the value is put in the page as it is (HTML allowed, not escaped).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class ConfigVariableFunctionEvent extends Event
{
  /**
   * Prefix of the name of the event, followed by "." and the function name of the variable.
   */
  public const string EVENT_AUSTRAL_CONFIG_VARIABLE_FUNCTION_BASE = 'austral.event.config.variable.function';

  /**
   * @var string|null
   */
  private ?string $value = null;

  /**
   * ConfigVariableFunctionEvent constructor
   *
   * @param ConfigInterface $config
   */
  public function __construct(private readonly ConfigInterface $config)
  {
  }

  /**
   * getConfig
   *
   * @return ConfigInterface
   */
  public function getConfig(): ConfigInterface
  {
    return $this->config;
  }

  /**
   * getValue
   *
   * @return string|null
   */
  public function getValue(): ?string
  {
    return $this->value;
  }

  /**
   * setValue
   *
   * @param string|null $value
   *
   * @return $this
   */
  public function setValue(?string $value): static
  {
    $this->value = $value;

    return $this;
  }
}
