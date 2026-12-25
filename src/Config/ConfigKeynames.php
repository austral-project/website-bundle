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

namespace Austral\WebsiteBundle\Config;

use Austral\WebsiteBundle\Entity\Interfaces\ConfigInterface;
use Austral\WebsiteBundle\EntityManager\ConfigEntityManager;

/**
 * Austral Config Keynames.
 *
 * The key of a variable of the website is unique, whatever the domain: two variables with the same key are written
 * %key%, and only one is read. Checked by the form of a variable (ConfigAdmin); a copy gets "<key>-2", "<key>-3"...
 * (ConfigDuplicateListener), a long key being shortened (ConfigInterface::KEYNAME_MAX_LENGTH). No state: one query by
 * key.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ConfigKeynames
{
  /**
   * Characters kept for the number added to a long key.
   */
  public const int NUMBER_LENGTH = 10;

  /**
   * ConfigKeynames constructor
   *
   * @param ConfigEntityManager $configEntityManager
   */
  public function __construct(private readonly ConfigEntityManager $configEntityManager)
  {
  }

  /**
   * isTaken
   * Whether another variable has the key.
   *
   * @param string      $keyname
   * @param string|null $excludedId The variable whose key is checked
   *
   * @return bool
   */
  public function isTaken(string $keyname, ?string $excludedId = null): bool
  {
    return \in_array($keyname, $this->configEntityManager->getRepository()?->selectKeynamesLike($keyname, $excludedId) ?? [], true);
  }

  /**
   * unique
   * A free key made from a key ("-2", "-3"... added when it is taken).
   *
   * @param string $keyname
   *
   * @return string
   */
  public function unique(string $keyname): string
  {
    $prefix = mb_substr($keyname, 0, ConfigInterface::KEYNAME_MAX_LENGTH - self::NUMBER_LENGTH);
    $taken = array_flip($this->configEntityManager->getRepository()?->selectKeynamesLike($prefix) ?? []);
    $candidate = $keyname;
    for ($number = 2; \array_key_exists($candidate, $taken); ++$number)
    {
      $candidate = mb_substr($keyname, 0, ConfigInterface::KEYNAME_MAX_LENGTH - \strlen("-{$number}"))."-{$number}";
    }

    return $candidate;
  }
}
