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

use Austral\Contracts\File\CropperInterface;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\WebsiteBundle\Config\ConfigType;
use Austral\WebsiteBundle\Entity\Config as BaseConfig;
use Austral\WebsiteBundle\Entity\ConfigTranslate as BaseConfigTranslate;
use Austral\WebsiteBundle\Entity\ConfigValueByDomain as BaseConfigValueByDomain;
use Austral\WebsiteBundle\Entity\Page as BasePage;
use Austral\WebsiteBundle\Entity\PageTranslate as BasePageTranslate;
use Austral\WebsiteBundle\Entity\SocialNetwork as BaseSocialNetwork;
use Austral\WebsiteBundle\Repository\ConfigRepository;
use Austral\WebsiteBundle\Repository\PageRepository;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Config;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\ConfigTranslate;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\ConfigValueByDomain;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\PageTranslate;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\SocialNetwork;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Non-regression with 3.1: the columns of the entities (none renamed or removed without UPGRADE-4.0), the page (key
 * unique by domain, parent and children, homepage, position, picto, entityExtends, template, translations) and the
 * variables (types, withDomain) are kept; the pages and the variables are written and read again on SQLite.
 */
#[CoversClass(BasePage::class)]
#[CoversClass(BasePageTranslate::class)]
#[CoversClass(BaseConfig::class)]
#[CoversClass(BaseConfigTranslate::class)]
#[CoversClass(BaseConfigValueByDomain::class)]
#[CoversClass(BaseSocialNetwork::class)]
#[CoversClass(PageRepository::class)]
final class EntityTest extends WebsiteWebTestCase
{
  /**
   * The columns of 3.1 (the columns of the social networks, removed in 4.0, excepted: UPGRADE-4.0).
   *
   * @return iterable<string, array{class-string, list<string>}>
   */
  public static function columnsOf31(): iterable
  {
    yield 'page' => [Page::class, ['id', 'keyname', 'parent_id', 'position', 'is_homepage', 'austral_picto_class', 'entity_extends', 'template', 'domain_id', 'created', 'updated']];
    yield 'page translate' => [PageTranslate::class, ['id', 'master_id', 'name', 'ref_h1', 'summary', 'image', 'image_reelname', 'image_alt', 'language', 'is_referent', 'created', 'updated']];
    yield 'config' => [Config::class, ['id', 'name', 'with_domain', 'keyname', 'type', 'function_name', 'created', 'updated']];
    yield 'config translate' => [ConfigTranslate::class, ['id', 'master_id', 'image', 'file', 'content_text', 'content_boolean', 'internal_link', 'language', 'is_referent', 'created', 'updated']];
    yield 'config value by domain' => [ConfigValueByDomain::class, ['id', 'config_id', 'image', 'file', 'content_text', 'content_boolean', 'internal_link', 'domain_id', 'created', 'updated']];
  }

  /**
   * @param class-string $class
   * @param list<string> $columns
   */
  #[DataProvider('columnsOf31')]
  public function testTheColumnsOf31AreKept(string $class, array $columns): void
  {
    $metadata = $this->doctrine()->getClassMetadata($class);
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

  public function testAPageIsWrittenAndReadAgain(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $page = $this->page('About us', 'about', ['parent' => $homepage, 'template' => 'landing', 'entityExtends' => 'App\Entity\News, App\Entity\Event']);
    $page->setCurrentLanguage(self::LANGUAGE);
    $page->setRefH1('About Austral')->setSummary('<p>Summary</p>')->setImageAlt('Alt')->setImageReelname('about.png');
    $page->setAustralPictoClass('austral-picto-star');
    $this->doctrine()->flush();
    $this->doctrine()->clear();

    $read = $this->doctrine()->find(Page::class, $page->getId());
    self::assertInstanceOf(Page::class, $read);
    $read->setCurrentLanguage(self::LANGUAGE);
    self::assertSame('about', $read->getKeyname());
    self::assertSame('About us', $read->getName());
    self::assertSame('About Austral', $read->getRefH1());
    self::assertSame('Summary', $read->getSummary());
    self::assertSame('Alt', $read->getImageAlt());
    self::assertSame('about.png', $read->getImageReelname());
    self::assertSame('landing', $read->getTemplate());
    self::assertSame('austral-picto-star', $read->getAustralPictoClass());
    self::assertSame(['App\Entity\News', 'App\Entity\Event'], $read->getEntityExtendsClasses());
    self::assertSame($homepage->getId(), $read->getParent()?->getId());
    self::assertSame($homepage->getId(), $read->getHomepage()->getId(), 'The homepage of a page: its first parent homepage.');
    self::assertSame(2, $read->getPosition());

    $readHomepage = $this->doctrine()->find(Page::class, $homepage->getId());
    self::assertInstanceOf(Page::class, $readHomepage);
    self::assertTrue($readHomepage->getIsHomepage());
    self::assertSame([$page->getId()], array_map(static fn ($child): string => $child->getId(), $readHomepage->getChildren()->toArray()));
    self::assertSame('austral-picto-home', $readHomepage->getAustralPictoClass(), 'The picto of the homepage by default.');
  }

  public function testTheDefaultsOfAPage(): void
  {
    $page = new Page();

    self::assertSame('default', $page->getTemplate());
    self::assertSame('austral-picto-file-paper', $page->getAustralPictoClass());
    self::assertSame([], $page->getEntityExtendsClasses());
    self::assertFalse($page->getIsHomepage());
    self::assertNull($page->getParent());
    self::assertCount(0, $page->getChildren());
  }

  /**
   * Every field written in the translation: entity, field and two values.
   *
   * @return iterable<string, array{class-string<Page|Config|SocialNetwork>, string, mixed, mixed}>
   */
  public static function translatedFields(): iterable
  {
    foreach (['name', 'refH1', 'summary', 'image', 'imageAlt', 'imageReelname'] as $field)
    {
      yield "page, {$field}" => [Page::class, $field, 'English', 'French'];
    }
    foreach (['cropperData', 'generateCropperByKey'] as $field)
    {
      yield "page, {$field}" => [Page::class, $field, ['image' => ['desktop' => 1]], ['image' => ['desktop' => 2]]];
    }
    foreach (['contentText', 'internalLink', 'image', 'file'] as $field)
    {
      yield "variable, {$field}" => [Config::class, $field, 'English', 'French'];
    }
    yield 'variable, contentBoolean' => [Config::class, 'contentBoolean', true, false];
    yield 'social network, url' => [SocialNetwork::class, 'url', 'https://austral.test/en', 'https://austral.test/fr'];
  }

  /**
   * The first translation is created by the write. In a language without translation, the reference one is read but
   * nothing is written: the value would be lost.
   *
   * @param class-string<Page|Config|SocialNetwork> $class
   * @param string                                  $field
   * @param mixed                                   $value
   * @param mixed                                   $otherValue
   *
   * @return void
   */
  #[DataProvider('translatedFields')]
  public function testATranslatedFieldIsNeverWrittenInALanguageWithoutTranslation(string $class, string $field, mixed $value, mixed $otherValue): void
  {
    $setter = 'set'.ucfirst($field);
    $getter = 'get'.ucfirst($field);
    $entity = new $class();
    $entity->setCurrentLanguage('en');
    $entity->{$setter}($value);
    self::assertSame(['en'], $entity->getLanguages(), 'The first translation.');

    foreach (['fr', null] as $language)
    {
      $entity->setCurrentLanguage($language);
      self::assertSame($value, $entity->{$getter}());
      try
      {
        $entity->{$setter}($otherValue);
        self::fail('A LogicException was expected.');
      }
      catch (\LogicException $exception)
      {
        self::assertStringContainsString($language ? "no translation in the language \"{$language}\"" : 'no language is chosen', $exception->getMessage());
      }
      self::assertSame($value, $entity->{$getter}());
    }

    self::assertCount(1, $entity->getTranslates());
    $entity->setCurrentLanguage('fr');
    $entity->createNewTranslateByLanguage();
    $entity->{$setter}($otherValue);
    self::assertSame($otherValue, $entity->{$getter}());
    $entity->setCurrentLanguage('en');
    self::assertSame($value, $entity->{$getter}(), 'The other language does not change.');
  }

  /**
   * The class of the translations is checked before the first one is created.
   *
   * @return void
   */
  public function testTheCroppingNeedsATranslationWithCroppers(): void
  {
    $page = new class extends Page {
      /**
       * {@inheritDoc}
       */
      public function getTranslateClassname(): string
      {
        return ConfigTranslate::class;
      }
    };
    $page->setCurrentLanguage('en');
    self::assertSame([], $page->getCropperData());

    try
    {
      $page->setCropperData(['image' => []]);
      self::fail('A LogicException was expected.');
    }
    catch (\LogicException $exception)
    {
      self::assertStringContainsString(CropperInterface::class, $exception->getMessage());
    }
    self::assertCount(0, $page->getTranslates());
  }

  /**
   * The key of a page is unique in its domain (validator UniqueEntity on domainId and keyname).
   */
  public function testTheKeyOfAPageIsUniqueInItsDomain(): void
  {
    $this->page('About us', 'about', ['domainId' => 'domain-1']);
    $validator = static::getContainer()->get('validator');
    self::assertInstanceOf(ValidatorInterface::class, $validator);

    $sameDomain = new Page();
    $sameDomain->setCurrentLanguage(self::LANGUAGE);
    $sameDomain->setName('Copy')->setKeyname('about')->setDomainId('domain-1');
    $otherDomain = new Page();
    $otherDomain->setCurrentLanguage(self::LANGUAGE);
    $otherDomain->setName('Copy')->setKeyname('about')->setDomainId('domain-2');

    self::assertContains('keyname', $this->violationPaths($validator, $sameDomain));
    self::assertNotContains('keyname', $this->violationPaths($validator, $otherDomain));
  }

  /**
   * The variables of every type, with their values by domain (withDomain), written and read again in one query.
   */
  public function testAVariableIsWrittenAndReadAgain(): void
  {
    $config = new Config();
    $config->setCurrentLanguage(self::LANGUAGE);
    $config->setKeyname('phone')->setName('Phone')->setType(ConfigType::Text->value)->setWithDomain(true);
    $config->setContentText('01 02 03 04 05');
    $translate = $config->getTranslateCurrent();
    self::assertInstanceOf(ConfigTranslate::class, $translate);
    $value = new ConfigValueByDomain();
    $value->setDomainId('domain-1');
    $value->setContentText('06 07 08 09 10');
    $translate->addValueByDomain($value);
    $this->doctrine()->persist($config);
    $this->doctrine()->flush();
    $this->doctrine()->clear();

    $repository = $this->doctrine()->getRepository(Config::class);
    self::assertInstanceOf(ConfigRepository::class, $repository);
    $configs = $repository->selectAllWithValues();
    self::assertCount(1, $configs);
    $read = $configs[0];
    self::assertInstanceOf(Config::class, $read);
    $read->setCurrentLanguage(self::LANGUAGE);
    self::assertTrue($read->getWithDomain());
    self::assertSame('01 02 03 04 05', $read->getContentText());
    $readTranslate = $read->getTranslateCurrent();
    self::assertInstanceOf(ConfigTranslate::class, $readTranslate);
    self::assertSame('06 07 08 09 10', $readTranslate->getValueByDomainId('domain-1')?->getContentText());
    self::assertNull($readTranslate->getValueByDomainId('domain-2'));

    self::assertSame([['keyname' => 'phone', 'name' => 'Phone', 'type' => 'text']], $repository->selectVariablesDefinition());
  }

  /**
   * The queries of the pages: the homepage of a domain, the keys of a domain, the pages listing classes.
   */
  public function testTheQueriesOfThePages(): void
  {
    $this->page('Home 1', 'homepage', ['isHomepage' => true, 'domainId' => 'domain-1']);
    $homepage2 = $this->page('Home 2', 'homepage', ['isHomepage' => true, 'domainId' => 'domain-2']);
    $this->page('About', 'about', ['domainId' => 'domain-2']);
    $this->page('About 2', 'about-2', ['domainId' => 'domain-2']);
    $this->page('About 1', 'about', ['domainId' => 'domain-1', 'entityExtends' => 'App\Entity\News']);
    $this->page('Empty', 'empty', ['domainId' => 'domain-1', 'entityExtends' => '']);
    $this->doctrine()->clear();

    $repository = $this->doctrine()->getRepository(Page::class);
    self::assertInstanceOf(PageRepository::class, $repository);
    self::assertSame($homepage2->getId(), $repository->retrieveHomepage(['domain-2'])?->getId());
    $keynames = $repository->selectKeynamesLike('about', ['domain-2']);
    sort($keynames);
    self::assertSame(['about', 'about-2'], $keynames);
    self::assertSame(['about'], array_map(static fn ($page): ?string => $page->getKeyname(), $repository->selectByEntityExtends()));
    self::assertCount(2, $repository->selectByKeynames(['homepage', 'about'], ['domain-1']));
  }

  /**
   * A page without domain (domainId NULL, saved by 3.1) is a page of the master domain: the queries given "master"
   * find it, the queries of another domain do not.
   */
  public function testAPageWithoutDomainIsAPageOfTheMasterDomain(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true, 'domainId' => null]);
    $about = $this->page('About', 'about', ['domainId' => null]);
    $this->page('Home 2', 'homepage', ['isHomepage' => true, 'domainId' => 'domain-2']);
    $this->doctrine()->clear();
    $master = ['domain-master', DomainsManagement::DOMAIN_ID_MASTER];

    $repository = $this->pageRepository();
    self::assertSame($homepage->getId(), $repository->retrieveHomepage($master)?->getId());
    self::assertNotSame($homepage->getId(), $repository->retrieveHomepage(['domain-2'])?->getId());
    self::assertNull($repository->retrieveHomepage(['domain-other']));

    self::assertSame([$about->getId()], array_map(static fn ($page): string => (string) $page->getId(), $repository->selectByKeynames(['about'], $master)));
    self::assertSame([], $repository->selectByKeynames(['about'], ['domain-2']));
    self::assertCount(2, $repository->selectByKeynames(['homepage'], null), 'Without domain: not filtered.');

    self::assertSame(['about'], $repository->selectKeynamesLike('about', $master));
    self::assertSame([], $repository->selectKeynamesLike('about', ['domain-2', DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS]));
  }

  /**
   * The "%" and "_" of a key are not wildcards in selectKeynamesLike() (a keyname never holds "!", the escape
   * character: AustralTools::generatorKey() removes it).
   */
  public function testTheSpecialCharactersOfAKeyAreNotWildcards(): void
  {
    foreach (['promo_1', 'promox1', 'promo%1', 'promoy%1'] as $keyname)
    {
      $this->page(ucfirst($keyname), $keyname, ['domainId' => 'domain-1']);
    }
    $this->doctrine()->clear();

    $repository = $this->pageRepository();
    self::assertSame(['promo_1'], $repository->selectKeynamesLike('promo_', ['domain-1']));
    self::assertSame(['promo%1'], $repository->selectKeynamesLike('promo%', ['domain-1']));
    $all = $repository->selectKeynamesLike('promo', ['domain-1']);
    sort($all);
    self::assertSame(['promo%1', 'promo_1', 'promox1', 'promoy%1'], $all);
  }

  /**
   * pageRepository
   *
   * @return PageRepository
   */
  private function pageRepository(): PageRepository
  {
    $repository = $this->doctrine()->getRepository(Page::class);
    self::assertInstanceOf(PageRepository::class, $repository);

    return $repository;
  }

  /**
   * violationPaths
   * The paths of the violations of an object.
   *
   * @param ValidatorInterface $validator
   * @param object             $object
   *
   * @return list<string>
   */
  private function violationPaths(ValidatorInterface $validator, object $object): array
  {
    $paths = [];
    foreach ($validator->validate($object) as $violation)
    {
      $paths[] = $violation->getPropertyPath();
    }

    return $paths;
  }
}
