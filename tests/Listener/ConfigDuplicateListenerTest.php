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

namespace Austral\WebsiteBundle\Tests\Listener;

use Austral\WebsiteBundle\EntityManager\ConfigEntityManager;
use Austral\WebsiteBundle\Listener\ConfigDuplicateListener;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Config;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\ConfigTranslate;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\ConfigValueByDomain;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The copy of a variable, and of its translation in a new language: the values by domain are copied, each copy with its
 * own files, and the values of the source do not change.
 */
#[CoversClass(ConfigDuplicateListener::class)]
final class ConfigDuplicateListenerTest extends WebsiteWebTestCase
{
  public function testTheCopyOfAVariable(): void
  {
    $source = $this->config();

    $copy = $this->configs()->duplicate($source);
    $this->configs()->update($copy);

    self::assertInstanceOf(Config::class, $copy);
    $copy = $this->read($copy->getId());
    $source = $this->read($source->getId());
    self::assertSame('phone-2', $copy->getKeyname());
    self::assertTrue($source->getIsExposed());
    self::assertFalse($copy->getIsExposed(), 'The value of the copy is exposed explicitly only.');
    self::assertSame('phone', $source->getKeyname());
    $this->assertValuesCopied($this->translation($source, 'en'), $this->translation($copy, 'en'));
  }

  /**
   * As the action "translate" of the admin does (EntityActions::translate()).
   */
  public function testTheTranslationInANewLanguage(): void
  {
    $config = $this->config();
    $translate = $this->configs()->duplicate($this->translation($config, 'en'));
    self::assertInstanceOf(ConfigTranslate::class, $translate);
    $translate->setLanguage('fr');
    $translate->setIsReferent(false);
    $config->addTranslateByLanguage($translate);
    $this->configs()->update($config);

    $config = $this->read($config->getId());
    self::assertSame('phone', $config->getKeyname());
    $this->assertValuesCopied($this->translation($config, 'en'), $this->translation($config, 'fr'));
  }

  /**
   * assertValuesCopied
   *
   * @param ConfigTranslate $source
   * @param ConfigTranslate $copy
   *
   * @return void
   */
  private function assertValuesCopied(ConfigTranslate $source, ConfigTranslate $copy): void
  {
    self::assertCount(2, $source->getValuesByDomain());
    self::assertCount(2, $copy->getValuesByDomain());
    foreach (['france' => '01', 'spain' => '02'] as $domainId => $text)
    {
      $sourceValue = $source->getValueByDomainId($domainId);
      $copyValue = $copy->getValueByDomainId($domainId);
      self::assertInstanceOf(ConfigValueByDomain::class, $sourceValue);
      self::assertInstanceOf(ConfigValueByDomain::class, $copyValue);
      self::assertNotSame($sourceValue->getId(), $copyValue->getId());
      self::assertSame($text, $sourceValue->getContentText());
      self::assertSame($text, $copyValue->getContentText());
      self::assertSame("logo-{$domainId}__UNIQID__1.png", $sourceValue->getImage());
      self::assertStringStartsWith("logo-{$domainId}__UNIQID__", (string) $copyValue->getImage());
      self::assertNotSame($sourceValue->getImage(), $copyValue->getImage(), 'The file is not shared.');
      self::assertNotSame($sourceValue->getFile(), $copyValue->getFile(), 'The file is not shared.');
    }
  }

  /**
   * config
   * A variable with two values by domain, read again from the database.
   *
   * @return Config
   */
  private function config(): Config
  {
    $config = new Config();
    $config->setCurrentLanguage('en');
    $config->setName('Phone')->setKeyname('phone')->setWithDomain(true)->setIsExposed(true);
    $translate = $config->createNewTranslateByLanguage();
    self::assertInstanceOf(ConfigTranslate::class, $translate);
    foreach (['france' => '01', 'spain' => '02'] as $domainId => $text)
    {
      $value = new ConfigValueByDomain();
      $value->setDomainId($domainId);
      $translate->addValueByDomain($value->setContentText($text)->setImage("logo-{$domainId}__UNIQID__1.png")->setFile("terms-{$domainId}__UNIQID__1.pdf"));
    }
    $this->doctrine()->persist($config);
    $this->doctrine()->flush();

    return $this->read($config->getId());
  }

  /**
   * read
   *
   * @param string $id
   *
   * @return Config
   */
  private function read(string $id): Config
  {
    $this->doctrine()->clear();
    $config = $this->doctrine()->find(Config::class, $id);
    self::assertInstanceOf(Config::class, $config);
    $config->setCurrentLanguage('en');

    return $config;
  }

  /**
   * translation
   *
   * @param Config $config
   * @param string $language
   *
   * @return ConfigTranslate
   */
  private function translation(Config $config, string $language): ConfigTranslate
  {
    $translate = $config->getTranslateByLanguage($language);
    self::assertInstanceOf(ConfigTranslate::class, $translate);

    return $translate;
  }

  /**
   * configs
   *
   * @return ConfigEntityManager
   */
  private function configs(): ConfigEntityManager
  {
    $configs = static::getContainer()->get('austral.entity_manager.config');
    self::assertInstanceOf(ConfigEntityManager::class, $configs);

    return $configs;
  }
}
