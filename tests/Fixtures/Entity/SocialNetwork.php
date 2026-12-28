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

use Austral\Contracts\Trash\TrashableInterface;
use Austral\WebsiteBundle\Entity\SocialNetwork as BaseSocialNetwork;
use Austral\WebsiteBundle\Repository\SocialNetworkRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Social network of the test application, as in the skeleton of the recipe.
 *
 * @extends BaseSocialNetwork<object>
 */
#[ORM\Table(name: 'austral_social_network')]
#[ORM\Entity(repositoryClass: SocialNetworkRepository::class)]
#[ORM\HasLifecycleCallbacks]
class SocialNetwork extends BaseSocialNetwork implements TrashableInterface
{
  /**
   * {@inheritDoc}
   */
  public function getTranslateClassname(): string
  {
    return SocialNetworkTranslate::class;
  }
}
