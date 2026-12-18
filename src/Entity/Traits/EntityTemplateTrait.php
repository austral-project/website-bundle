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

namespace Austral\WebsiteBundle\Entity\Traits;

use Doctrine\ORM\Mapping as ORM;

/**
 * Austral Entity Template Trait.
 *
 * The template of the page of an object (column template): a key of austral_website.templates, "default" when it has
 * none. The admin offers the templates whose isChoice is true (Bridge\Admin\Listener\TemplateFormListener).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait EntityTemplateTrait
{
  /**
   * @var string|null
   */
  #[ORM\Column(name: 'template', type: 'string', length: 128, nullable: true)]
  protected ?string $template = null;

  /**
   * getTemplate
   * The key of the template, "default" when the object has none.
   *
   * @return string
   */
  public function getTemplate(): string
  {
    return $this->template ?: 'default';
  }

  /**
   * setTemplate
   *
   * @param string|null $template
   *
   * @return $this
   */
  public function setTemplate(?string $template): static
  {
    $this->template = $template;

    return $this;
  }
}
