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

namespace Austral\WebsiteBundle\SocialNetwork;

use Austral\WebsiteBundle\Entity\Interfaces\SocialNetworkInterface;

/**
 * Austral Social Network Link.
 *
 * An active social network of a URL context and its http(s) URL in the language of the context (SocialNetworks).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class SocialNetworkLink
{
  /**
   * SocialNetworkLink constructor
   *
   * @param SocialNetworkInterface $socialNetwork
   * @param string                 $url           http(s) URL of the profile in the language of the context
   */
  public function __construct(
    public SocialNetworkInterface $socialNetwork,
    public string $url,
  ) {
  }
}
