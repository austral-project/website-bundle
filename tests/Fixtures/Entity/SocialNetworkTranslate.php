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

use Austral\WebsiteBundle\Entity\SocialNetworkTranslate as BaseSocialNetworkTranslate;
use Austral\WebsiteBundle\Repository\SocialNetworkTranslateRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Translation of a social network of the test application, as in the skeleton of the recipe.
 *
 * @extends BaseSocialNetworkTranslate<object>
 */
#[ORM\Table(name: 'austral_social_network_translate')]
#[ORM\Entity(repositoryClass: SocialNetworkTranslateRepository::class)]
#[ORM\HasLifecycleCallbacks]
class SocialNetworkTranslate extends BaseSocialNetworkTranslate
{
}
