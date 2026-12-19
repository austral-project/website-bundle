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

namespace Austral\WebsiteBundle\Entity\Interfaces;

use Austral\Contracts\Entity\EntityInterface;

/**
 * Austral Social Network Translate Interface.
 *
 * The translation of a social network: its URL in a language.
 *
 * @extends EntityInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface SocialNetworkTranslateInterface extends EntityInterface
{
  /**
   * getUrl
   *
   * @return string|null
   */
  public function getUrl(): ?string;

  /**
   * setUrl
   *
   * @param string|null $url
   *
   * @return $this
   */
  public function setUrl(?string $url): static;
}
