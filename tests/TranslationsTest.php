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

namespace Austral\WebsiteBundle\Tests;

use Austral\WebsiteBundle\Listener\PageDomainReassignListener;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The translations of the messages of the pages in the page "Elements to attach" of domain-bundle
 * (PageDomainReassignListener), in English and in French, with their parameters.
 */
#[CoversNothing]
final class TranslationsTest extends TestCase
{
  private const string TRANSLATIONS = __DIR__.'/../translations';

  /**
   * @return iterable<string, array{string, list<string>}>
   */
  public static function messages(): iterable
  {
    yield 'parent' => ['errors.page_domain_parent', ['%name%', '%parent%']];
    yield 'parent unattached' => ['errors.page_domain_parent_unattached', ['%name%', '%parent%']];
    yield 'child' => ['errors.page_domain_child', ['%name%', '%parent%']];
    yield 'homepage' => ['errors.page_domain_homepage', ['%name%']];
    yield 'homepage to every domain' => ['errors.page_domain_homepage_all', ['%name%']];
    yield 'key renamed' => [PageDomainReassignListener::NOTICE_KEYNAME_RENAMED, ['%name%', '%keyname%', '%new%']];
  }

  /**
   * @param list<string> $parameters
   */
  #[DataProvider('messages')]
  public function testTheMessagesOfTheReassignment(string $key, array $parameters): void
  {
    foreach (['en', 'fr'] as $language)
    {
      $values = Yaml::parseFile(self::TRANSLATIONS."/austral.{$language}.yaml");
      self::assertIsArray($values);
      foreach (explode('.', $key) as $part)
      {
        self::assertIsArray($values, "{$key} ({$language})");
        self::assertArrayHasKey($part, $values, "{$key} ({$language})");
        $values = $values[$part];
      }
      self::assertIsString($values, "{$key} ({$language})");
      foreach ($parameters as $parameter)
      {
        self::assertStringContainsString($parameter, $values, "{$key} ({$language})");
      }
    }
  }
}
