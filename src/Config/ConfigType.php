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

/**
 * Austral Config Type.
 *
 * The types of the variables of the website (column type of Config), as in 3.1, and the variables each one gives:
 * one variable %keyname% for a single value, %keyname.<part>% for a type with several values (image-text, file-text,
 * all).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum ConfigType: string
{
  case All = 'all';
  case Text = 'text';
  case InternalLink = 'internal-link';
  case Image = 'image';
  case ImageText = 'image-text';
  case File = 'file';
  case FileText = 'file-text';
  case Checkbox = 'checkbox';
  case FunctionName = 'function-name';

  /**
   * Type of the value of a variable: a text (escaped), a boolean, an image (URL), a file (URL of download), an
   * internal link (URL) or the value of a function.
   */
  public const string VALUE_TEXT = 'text';
  public const string VALUE_BOOLEAN = 'boolean';
  public const string VALUE_IMAGE = 'image';
  public const string VALUE_FILE = 'file';
  public const string VALUE_INTERNAL_LINK = 'internal-link';
  public const string VALUE_FUNCTION = 'function-name';

  /**
   * parts
   * The variables of the type: suffix of the key ("" for %keyname%) => type of the value (VALUE_*).
   *
   * @return array<string, string>
   */
  public function parts(): array
  {
    return match ($this)
    {
      self::All => [
        'text' => self::VALUE_TEXT,
        'boolean' => self::VALUE_BOOLEAN,
        'image' => self::VALUE_IMAGE,
        'file' => self::VALUE_FILE,
        'internal-link' => self::VALUE_INTERNAL_LINK,
      ],
      self::Text => ['' => self::VALUE_TEXT],
      self::InternalLink => ['' => self::VALUE_INTERNAL_LINK],
      self::Image => ['' => self::VALUE_IMAGE],
      self::ImageText => ['text' => self::VALUE_TEXT, 'image' => self::VALUE_IMAGE],
      self::File => ['' => self::VALUE_FILE],
      self::FileText => ['text' => self::VALUE_TEXT, 'file' => self::VALUE_FILE],
      self::Checkbox => ['' => self::VALUE_BOOLEAN],
      self::FunctionName => ['' => self::VALUE_FUNCTION],
    };
  }

  /**
   * variables
   * The variables of a Config of this type: key => [key, label, type of the value].
   *
   * @param string $keyname
   * @param string $name
   *
   * @return array<string, array{key: string, label: string, type: string}>
   */
  public function variables(string $keyname, string $name): array
  {
    $variables = [];
    foreach ($this->parts() as $suffix => $valueType)
    {
      $key = '' === $suffix ? $keyname : "{$keyname}.{$suffix}";
      $variables[$key] = [
        'key' => $key,
        'label' => '' === $suffix ? $name : "{$name} - ".ucfirst(str_replace('-', ' ', $suffix)),
        'type' => $valueType,
      ];
    }

    return $variables;
  }

  /**
   * choices
   * The types for a choice of the admin: translation key (domain austral) => value.
   *
   * @return array<string, string>
   */
  public static function choices(): array
  {
    $choices = [];
    foreach (self::cases() as $case)
    {
      $choices["choices.config.type.{$case->value}"] = $case->value;
    }

    return $choices;
  }
}
