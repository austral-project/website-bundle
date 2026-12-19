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

namespace Austral\WebsiteBundle\Tests\Entity;

use Austral\DomainBundle\Services\DomainsManagement;
use Austral\WebsiteBundle\Entity\SocialNetwork as BaseSocialNetwork;
use Austral\WebsiteBundle\Entity\SocialNetworkTranslate as BaseSocialNetworkTranslate;
use Austral\WebsiteBundle\EntityManager\SocialNetworkEntityManager;
use Austral\WebsiteBundle\Repository\SocialNetworkRepository;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\SocialNetwork;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\SocialNetworkTranslate;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The social networks of social-network-bundle 3.1, now in website-bundle: the tables and the columns of 3.1 are kept,
 * a social network and its URL by language are written and read again on SQLite, the entity manager creates the first
 * translation, the repository selects the active social networks of the domains given, by position.
 */
#[CoversClass(BaseSocialNetwork::class)]
#[CoversClass(BaseSocialNetworkTranslate::class)]
#[CoversClass(SocialNetworkEntityManager::class)]
#[CoversClass(SocialNetworkRepository::class)]
final class SocialNetworkTest extends WebsiteWebTestCase
{
  /**
   * The tables and the columns of social-network-bundle 3.1.
   *
   * @return iterable<string, array{class-string, string, list<string>}>
   */
  public static function columnsOf31(): iterable
  {
    yield 'social network' => [SocialNetwork::class, 'austral_social_network', ['id', 'name', 'keyname', 'is_active', 'graphic_item_icon', 'picto', 'picto_reelname', 'picto_alt', 'position', 'domain_id', 'created', 'updated']];
    yield 'social network translate' => [SocialNetworkTranslate::class, 'austral_social_network_translate', ['id', 'master_id', 'url', 'language', 'is_referent', 'created', 'updated']];
  }

  /**
   * @param class-string $class
   * @param list<string> $columns
   */
  #[DataProvider('columnsOf31')]
  public function testTheTablesAndTheColumnsOf31AreKept(string $class, string $table, array $columns): void
  {
    $metadata = $this->doctrine()->getClassMetadata($class);
    self::assertSame($table, $metadata->getTableName());
    $names = $metadata->getColumnNames();
    foreach ($metadata->getAssociationMappings() as $association)
    {
      foreach ($association['joinColumns'] ?? [] as $joinColumn)
      {
        $names[] = \is_array($joinColumn) ? $joinColumn['name'] : $joinColumn->name;
      }
    }

    foreach ($columns as $column)
    {
      self::assertContains($column, $names, \sprintf('The column "%s" of 3.1 in %s.', $column, $class));
    }
  }

  /**
   * A social network with its URL in two languages, its pictos and its domain, read again from the database.
   */
  public function testASocialNetworkIsWrittenAndReadAgain(): void
  {
    $socialNetwork = $this->socialNetwork('Facebook', ['en' => 'https://www.facebook.com/austral', 'fr' => 'https://www.facebook.com/austral.fr'], [
      'keyname' => 'facebook',
      'domainId' => 'domain-1',
      'picto' => 'facebook.png',
      'pictoAlt' => 'Facebook',
      'graphicItemIcon' => 'brands/facebook',
    ]);
    $this->doctrine()->clear();

    $read = $this->doctrine()->find(SocialNetwork::class, $socialNetwork->getId());
    self::assertInstanceOf(SocialNetwork::class, $read);
    self::assertSame('Facebook', $read->getName());
    self::assertSame('facebook', $read->getKeyname());
    self::assertTrue($read->getIsActive());
    self::assertSame('domain-1', $read->getDomainId());
    self::assertSame('facebook.png', $read->getPicto());
    self::assertSame('Facebook', $read->getPictoAlt());
    self::assertSame('brands/facebook', $read->getGraphicItemIcon());
    self::assertSame($socialNetwork->getPosition(), $read->getPosition());
    self::assertCount(2, $read->getTranslates());
    $read->setCurrentLanguage('en');
    self::assertSame('https://www.facebook.com/austral', $read->getUrl());
    $read->setCurrentLanguage('fr');
    self::assertSame('https://www.facebook.com/austral.fr', $read->getUrl());
    self::assertSame('Facebook', (string) $read);
  }

  public function testTheDefaultsOfASocialNetwork(): void
  {
    $socialNetwork = new SocialNetwork();

    self::assertFalse($socialNetwork->getIsActive(), 'Not shown until it is activated.');
    self::assertNull($socialNetwork->getName());
    self::assertNull($socialNetwork->getKeyname());
    self::assertNull($socialNetwork->getGraphicItemIcon());
    self::assertNull($socialNetwork->getPicto());
    self::assertSame('', (string) $socialNetwork);
    self::assertCount(0, $socialNetwork->getTranslates());
  }

  /**
   * A row of 3.1 whose is_active is NULL (the column stays nullable): read without error, not active, never selected.
   */
  public function testARowWithoutIsActiveIsNotActive(): void
  {
    $socialNetwork = $this->socialNetwork('Legacy', ['en' => 'https://www.legacy.test'], ['domainId' => null]);
    $this->doctrine()->getConnection()->executeStatement('UPDATE austral_social_network SET is_active = NULL WHERE id = ?', [$socialNetwork->getId()]);
    $this->doctrine()->clear();

    $read = $this->doctrine()->find(SocialNetwork::class, $socialNetwork->getId());
    self::assertInstanceOf(SocialNetwork::class, $read);
    self::assertFalse($read->getIsActive());
    $repository = $this->doctrine()->getRepository(SocialNetwork::class);
    self::assertInstanceOf(SocialNetworkRepository::class, $repository);
    self::assertSame([], $repository->selectActive(null));
    self::assertSame([], $repository->selectActive([DomainsManagement::DOMAIN_ID_MASTER]));
  }

  /**
   * The key is generated from the value given (as the keys of the pages); an empty key is no key.
   */
  public function testTheKey(): void
  {
    $socialNetwork = new SocialNetwork();

    $socialNetwork->setKeyname('My Network');
    self::assertSame($socialNetwork->keynameGenerator('My Network'), $socialNetwork->getKeyname());
    $socialNetwork->setKeyname('');
    self::assertNull($socialNetwork->getKeyname());
    $socialNetwork->setKeyname(null);
    self::assertNull($socialNetwork->getKeyname());
  }

  /**
   * The first translation is the referent one; a translation is created in the current language.
   */
  public function testTheTranslations(): void
  {
    $socialNetwork = new SocialNetwork();
    $socialNetwork->setCurrentLanguage('en');
    $english = $socialNetwork->createNewTranslateByLanguage();
    $socialNetwork->setCurrentLanguage('fr');
    $french = $socialNetwork->createNewTranslateByLanguage();

    self::assertInstanceOf(SocialNetworkTranslate::class, $english);
    self::assertInstanceOf(SocialNetworkTranslate::class, $french);
    self::assertTrue($english->getIsReferent());
    self::assertFalse($french->getIsReferent());
    self::assertSame('en', $english->getLanguage());
    self::assertSame('fr', $french->getLanguage());
    self::assertSame($socialNetwork, $french->getMaster());
    self::assertSame($french, $socialNetwork->getTranslateCurrent());
  }

  /**
   * The entity manager creates a social network with its translation in the current language (the default locale
   * without request), or the language given to the manager.
   */
  public function testTheEntityManagerCreatesTheFirstTranslation(): void
  {
    $entityManager = static::getContainer()->get('austral.entity_manager.social_network');
    self::assertInstanceOf(SocialNetworkEntityManager::class, $entityManager);

    $socialNetwork = $entityManager->create();
    self::assertInstanceOf(SocialNetwork::class, $socialNetwork);
    self::assertSame('en', $socialNetwork->getTranslateCurrent()?->getLanguage());
    self::assertCount(1, $socialNetwork->getTranslates());

    $entityManager->setCurrentLanguage('fr');
    $french = $entityManager->create();
    self::assertInstanceOf(SocialNetwork::class, $french);
    self::assertSame('fr', $french->getTranslateCurrent()?->getLanguage());
    self::assertInstanceOf(SocialNetworkRepository::class, $entityManager->getRepository());
  }

  /**
   * The active social networks of the domains given, by position, with their translations: NULL (3.1) is the master
   * domain, "for-all-domains" is given by the caller; without domain, every active social network.
   */
  public function testTheActiveSocialNetworksOfTheDomains(): void
  {
    // Saved by position (a sortable listener of the application keeps them)
    $this->socialNetwork('Inactive', ['en' => 'https://f.test'], ['domainId' => 'domain-1', 'isActive' => false, 'position' => 0]);
    $this->socialNetwork('For all', ['en' => 'https://b.test'], ['domainId' => DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS, 'position' => 1]);
    $this->socialNetwork('Master', ['en' => 'https://d.test'], ['domainId' => DomainsManagement::DOMAIN_ID_MASTER, 'position' => 2]);
    $this->socialNetwork('Legacy', ['en' => 'https://c.test'], ['domainId' => null, 'position' => 3]);
    $this->socialNetwork('Domain 1', ['en' => 'https://a.test'], ['domainId' => 'domain-1', 'position' => 4]);
    $this->socialNetwork('Domain 2', ['en' => 'https://e.test'], ['domainId' => 'domain-2', 'position' => 5]);
    $this->doctrine()->clear();
    $repository = $this->doctrine()->getRepository(SocialNetwork::class);
    self::assertInstanceOf(SocialNetworkRepository::class, $repository);

    self::assertSame(
      ['For all', 'Master', 'Legacy', 'Domain 1'],
      $this->names($repository->selectActive(['domain-1', DomainsManagement::DOMAIN_ID_MASTER, DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS])),
      'The master domain: its id, "master", NULL and all the domains.'
    );
    self::assertSame(['For all', 'Domain 2'], $this->names($repository->selectActive(['domain-2', DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS])), 'Another domain: never NULL.');
    self::assertSame(['Domain 2'], $this->names($repository->selectActive(['domain-2'])));
    self::assertSame([], $this->names($repository->selectActive(['unknown'])));
    self::assertSame(['For all', 'Master', 'Legacy', 'Domain 1', 'Domain 2'], $this->names($repository->selectActive(null)), 'Without domain: not filtered, the inactive excluded.');

    $first = $repository->selectActive(null)[0];
    self::assertInstanceOf(SocialNetwork::class, $first);
    $translate = $first->getTranslateByLanguage('en');
    self::assertInstanceOf(SocialNetworkTranslate::class, $translate, 'The translations are loaded with the social network.');
    self::assertSame('https://b.test', $translate->getUrl());
  }

  /**
   * names
   *
   * @param list<\Austral\WebsiteBundle\Entity\Interfaces\SocialNetworkInterface> $socialNetworks
   *
   * @return list<string|null>
   */
  private function names(array $socialNetworks): array
  {
    return array_map(static fn ($socialNetwork): ?string => $socialNetwork->getName(), $socialNetworks);
  }
}
