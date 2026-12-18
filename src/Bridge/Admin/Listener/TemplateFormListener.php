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

use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\ToolsBundle\AustralTools;
use Austral\WebsiteBundle\Configuration\WebsiteConfiguration;
use Austral\WebsiteBundle\Entity\Traits\EntityTemplateTrait;

/**
 * Austral Template Form Listener.
 *
 * Listener of austral.admin.form.configure: the form of an object using EntityTemplateTrait (the pages, the objects of
 * the application) gets the choice of its template in the column on the right, among the templates of
 * austral_website.templates whose isChoice is true (as the automatic field of 3.1).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TemplateFormListener
{
  /**
   * TemplateFormListener constructor
   *
   * @param WebsiteConfiguration $websiteConfiguration
   */
  public function __construct(private readonly WebsiteConfiguration $websiteConfiguration)
  {
  }

  /**
   * formConfigure
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  public function formConfigure(FormAdminEvent $event): void
  {
    $object = $event->getObject();
    if (!AustralTools::usedClass($object::class, EntityTemplateTrait::class))
    {
      return;
    }
    $choices = $this->websiteConfiguration->getTemplateChoices();
    if ([] === $choices)
    {
      return;
    }
    $event->getMapper()->addFieldset('right', false, Fieldset::POSITION_RIGHT)
      ->add(SelectField::create('template', $choices, ['required' => true]));
  }
}
