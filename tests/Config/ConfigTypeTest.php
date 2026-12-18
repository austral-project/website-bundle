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

use Austral\WebsiteBundle\Config\ConfigType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The types of the variables (column type of Config): the ones of 3.1, and the variables each one gives.
 */
#[CoversClass(ConfigType::class)]
final class ConfigTypeTest extends TestCase
{
  /**
   * The values of the column type of 3.1 are kept: the variables of the projects stay readable.
   */
  public function testTheTypesOf31AreKept(): void
  {
    $types = array_map(static fn (ConfigType $type): string => $type->value, ConfigType::cases());
    sort($types);

    self::assertSame(['all', 'checkbox', 'file', 'file-text', 'function-name', 'image', 'image-text', 'internal-link', 'text'], $types);
  }

  public function testTheVariablesOfAType(): void
  {
    self::assertSame(['phone' => ['key' => 'phone', 'label' => 'Phone', 'type' => ConfigType::VALUE_TEXT]], ConfigType::Text->variables('phone', 'Phone'));
    self::assertSame(['partner.text', 'partner.image'], array_keys(ConfigType::ImageText->variables('partner', 'Partner')));
    self::assertSame(['terms.text', 'terms.file'], array_keys(ConfigType::FileText->variables('terms', 'Terms')));
    self::assertSame(
      ['contact.text', 'contact.boolean', 'contact.image', 'contact.file', 'contact.internal-link'],
      array_keys(ConfigType::All->variables('contact', 'Contact'))
    );
    self::assertSame('Contact - Internal link', ConfigType::All->variables('contact', 'Contact')['contact.internal-link']['label']);
    self::assertSame(ConfigType::VALUE_BOOLEAN, ConfigType::Checkbox->variables('banner', 'Banner')['banner']['type']);
    self::assertSame(ConfigType::VALUE_FUNCTION, ConfigType::FunctionName->variables('hours', 'Hours')['hours']['type']);
    self::assertSame(ConfigType::VALUE_INTERNAL_LINK, ConfigType::InternalLink->variables('cgv', 'CGV')['cgv']['type']);
  }

  public function testTheChoicesOfTheAdmin(): void
  {
    $choices = ConfigType::choices();

    self::assertCount(\count(ConfigType::cases()), $choices);
    self::assertSame('image-text', $choices['choices.config.type.image-text']);
  }
}
