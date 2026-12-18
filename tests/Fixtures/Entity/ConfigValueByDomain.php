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

use Austral\WebsiteBundle\Entity\ConfigValueByDomain as BaseConfigValueByDomain;
use Austral\WebsiteBundle\Repository\ConfigValueByDomainRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Value of a variable for a domain, in the test application, as in the skeleton of the recipe.
 */
#[ORM\Table(name: 'austral_website_config_value_by_domain')]
#[ORM\Entity(repositoryClass: ConfigValueByDomainRepository::class)]
#[ORM\HasLifecycleCallbacks]
class ConfigValueByDomain extends BaseConfigValueByDomain
{
}
