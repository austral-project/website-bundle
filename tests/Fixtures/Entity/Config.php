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

namespace Austral\WebsiteBundle\Tests\Fixtures\Entity;

use Austral\WebsiteBundle\Entity\Config as BaseConfig;
use Austral\WebsiteBundle\Repository\ConfigRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Variable of the test application, as in the skeleton of the recipe.
 *
 * @extends BaseConfig<object>
 */
#[ORM\Table(name: 'austral_website_config')]
#[ORM\Entity(repositoryClass: ConfigRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Config extends BaseConfig
{
  /**
   * {@inheritDoc}
   */
  public function getTranslateClassname(): string
  {
    return ConfigTranslate::class;
  }
}
