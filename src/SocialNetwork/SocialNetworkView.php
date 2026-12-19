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

/**
 * Austral Social Network View.
 *
 * A social network shown on the website (austral_social_networks()): its name, key, http(s) URL in the language of
 * the page and its pictos. The URL of the uploaded picto is generated only when the template reads it
 * ({{ socialNetwork.pictoUrl }}), once.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SocialNetworkView
{
  /**
   * @var bool the URL of the picto was generated
   */
  private bool $pictoUrlGenerated = false;

  /**
   * @var string|null
   */
  private ?string $pictoUrl = null;

  /**
   * SocialNetworkView constructor
   *
   * @param string                     $name
   * @param string|null                $keyname
   * @param string                     $url             http(s) URL of the profile in the language of the page
   * @param string|null                $pictoAlt
   * @param string|null                $graphicItemIcon Picto of graphic-items-bundle (<library>/<name>), null without one
   * @param (\Closure(): ?string)|null $pictoUrlFactory Generates the URL of the uploaded picto, null without picto
   */
  public function __construct(
    public readonly string $name,
    public readonly ?string $keyname,
    public readonly string $url,
    public readonly ?string $pictoAlt = null,
    public readonly ?string $graphicItemIcon = null,
    private readonly ?\Closure $pictoUrlFactory = null,
  ) {
  }

  /**
   * getPictoUrl
   * The URL of the uploaded picto (entity-file-bundle), null without one; generated on first use.
   *
   * @return string|null
   *
   * @throws \Exception when the URL of the picto cannot be generated (entity-file-bundle)
   */
  public function getPictoUrl(): ?string
  {
    if (!$this->pictoUrlGenerated)
    {
      $this->pictoUrl = null !== $this->pictoUrlFactory ? ($this->pictoUrlFactory)() : null;
      $this->pictoUrlGenerated = true;
    }

    return $this->pictoUrl;
  }
}
