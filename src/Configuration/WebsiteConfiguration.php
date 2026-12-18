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

namespace Austral\WebsiteBundle\Configuration;

use Austral\ToolsBundle\Configuration\BaseConfiguration;

/**
 * Austral Website Configuration.
 *
 * The configuration austral_website, read by keys: get('handler'), get('draft_role'), get('templates.default.path'),
 * getConfig('templates')...
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class WebsiteConfiguration extends BaseConfiguration
{
  /**
   * @var string|null
   */
  protected ?string $prefix = 'website';

  /**
   * @var int|null
   */
  protected ?int $niveauMax = null;

  /**
   * getTemplatePath
   * The path of a template of austral_website.templates, the path of the template "default" when it is unknown.
   *
   * @param string|null $name
   *
   * @return string|null
   */
  public function getTemplatePath(?string $name): ?string
  {
    $path = null !== $name ? $this->get("templates.{$name}.path") : null;
    if (!\is_string($path) || '' === $path)
    {
      $path = $this->get('templates.default.path');
    }

    return \is_string($path) ? $path : null;
  }

  /**
   * templateOf
   * The name of the template of an object shown as a page: its template (getTemplate()), "default" without one.
   *
   * @param object $page
   *
   * @return string
   */
  public function templateOf(object $page): string
  {
    $templateName = method_exists($page, 'getTemplate') ? $page->getTemplate() : null;

    return \is_string($templateName) && '' !== $templateName ? $templateName : 'default';
  }

  /**
   * getTemplateChoices
   * The templates offered in the admin (isChoice): translation key (domain austral) => name.
   *
   * @return array<string, string>
   */
  public function getTemplateChoices(): array
  {
    $choices = [];
    $templates = $this->getConfig('templates') ?? [];
    foreach (\is_array($templates) ? $templates : [] as $name => $template)
    {
      if (\is_array($template) && ($template['isChoice'] ?? true))
      {
        $choices["choices.templates.{$name}"] = (string) $name;
      }
    }

    return $choices;
  }
}
