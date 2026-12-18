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

namespace Austral\WebsiteBundle\Bridge\Admin\Listener;

use Austral\FormBundle\Event\FieldBuildEvent;
use Austral\FormBundle\Field\WysiwygField;
use Austral\WebsiteBundle\Config\ConfigType;
use Austral\WebsiteBundle\EntityManager\ConfigEntityManager;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Wysiwyg Variables Listener.
 *
 * Listener of austral.form.field.build: a WysiwygField that accepts the variables of the bundles
 * (WysiwygField::acceptsVariables()) gets the variables of the website (key, name, group = type of the variable),
 * inserted as %key% by the editor. Only the keys, names and types are read (one light query, at the first field of
 * the request), never the values; they are forgotten by reset() (kernel.reset).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class WysiwygVariablesListener implements ResetInterface
{
  /**
   * @var list<array{key: string, label: string, group: string}>|null
   */
  private ?array $variables = null;

  /**
   * WysiwygVariablesListener constructor
   *
   * @param ConfigEntityManager $configEntityManager
   */
  public function __construct(private readonly ConfigEntityManager $configEntityManager)
  {
  }

  /**
   * buildField
   *
   * @param FieldBuildEvent $event
   *
   * @return void
   */
  public function buildField(FieldBuildEvent $event): void
  {
    $field = $event->getField();
    if (!$field instanceof WysiwygField || !$field->acceptsVariables())
    {
      return;
    }
    $variables = $this->variables();
    if ([] !== $variables)
    {
      $field->setVariables($variables);
    }
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->variables = null;
  }

  /**
   * variables
   * The variables of the Config entities, loaded at the first call.
   *
   * @return list<array{key: string, label: string, group: string}>
   */
  private function variables(): array
  {
    if (null === $this->variables)
    {
      $this->variables = [];
      foreach ($this->configEntityManager->getRepository()?->selectVariablesDefinition() ?? [] as $definition)
      {
        $type = ConfigType::tryFrom($definition['type']);
        if (null === $type)
        {
          continue;
        }
        foreach ($type->variables($definition['keyname'], $definition['name']) as $key => $variable)
        {
          if (1 === preg_match(WysiwygField::VARIABLE_KEY_PATTERN, $key))
          {
            $this->variables[] = ['key' => $key, 'label' => $variable['label'], 'group' => $type->value];
          }
        }
      }
    }

    return $this->variables;
  }
}
