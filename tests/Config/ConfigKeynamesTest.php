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

namespace Austral\WebsiteBundle\Tests\Config;

use Austral\WebsiteBundle\Config\ConfigKeynames;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigInterface;
use Austral\WebsiteBundle\EntityManager\ConfigEntityManager;
use Austral\WebsiteBundle\Repository\ConfigRepository;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Config;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The key of a variable: taken by another variable or free, and a free key made from another one.
 */
#[CoversClass(ConfigKeynames::class)]
#[CoversClass(ConfigRepository::class)]
final class ConfigKeynamesTest extends WebsiteWebTestCase
{
  public function testAKeyTaken(): void
  {
    $phone = $this->config('phone_1');
    $this->config('phone_12');
    $keynames = $this->keynames();

    self::assertTrue($keynames->isTaken('phone_1'));
    self::assertFalse($keynames->isTaken('phone_1', $phone->getId()), 'Its own key.');
    self::assertFalse($keynames->isTaken('phone'), 'The beginning of a key.');
    self::assertFalse($keynames->isTaken('phone-1'), '"_" is not a wildcard.');
  }

  public function testTheFirstFreeKey(): void
  {
    $this->config('phone');
    $this->config('phone-3');
    self::assertSame('fax', $this->keynames()->unique('fax'));
    self::assertSame('phone-2', $this->keynames()->unique('phone'));

    $long = str_repeat('a', ConfigInterface::KEYNAME_MAX_LENGTH);
    $this->config($long);
    $first = $this->keynames()->unique($long);
    self::assertSame(substr($long, 2).'-2', $first, 'The length of the column.');
    $this->config($first);
    self::assertSame(substr($long, 2).'-3', $this->keynames()->unique($long));
  }

  /**
   * config
   *
   * @param string $keyname
   *
   * @return Config
   */
  private function config(string $keyname): Config
  {
    $config = new Config();
    $config->setName('Variable')->setKeyname($keyname);
    $this->doctrine()->persist($config);
    $this->doctrine()->flush();

    return $config;
  }

  /**
   * keynames
   *
   * @return ConfigKeynames
   */
  private function keynames(): ConfigKeynames
  {
    $configs = static::getContainer()->get('austral.entity_manager.config');
    self::assertInstanceOf(ConfigEntityManager::class, $configs);

    return new ConfigKeynames($configs);
  }
}
