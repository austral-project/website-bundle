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

namespace Austral\WebsiteBundle\Twig;

use Austral\Contracts\File\FileInterface;
use Austral\EntityFileBundle\File\Link\Generator as FileLinkGenerator;
use Austral\SeoBundle\Context\UrlContext;
use Austral\WebsiteBundle\SocialNetwork\SocialNetworkLink;
use Austral\WebsiteBundle\SocialNetwork\SocialNetworks;
use Austral\WebsiteBundle\SocialNetwork\SocialNetworkView;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * Austral Website Twig Runtime.
 *
 * The work of the functions of WebsiteExtension.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class WebsiteRuntime implements RuntimeExtensionInterface
{
  /**
   * WebsiteRuntime constructor
   *
   * @param SocialNetworks            $socialNetworks
   * @param FileLinkGenerator<object> $fileLinkGenerator
   */
  public function __construct(
    private readonly SocialNetworks $socialNetworks,
    private readonly FileLinkGenerator $fileLinkGenerator,
  ) {
  }

  /**
   * socialNetworks
   * The social networks of a context (of the current request by default) for the templates; the URL of their
   * uploaded picto is generated when the template reads it (SocialNetworkView::getPictoUrl(), which can throw the
   * exception of entity-file-bundle).
   *
   * @param UrlContext|null $context
   *
   * @return list<SocialNetworkView>
   */
  public function socialNetworks(?UrlContext $context = null): array
  {
    return array_map($this->view(...), $this->socialNetworks->links($context));
  }

  /**
   * view
   *
   * @param SocialNetworkLink $link
   *
   * @return SocialNetworkView
   */
  private function view(SocialNetworkLink $link): SocialNetworkView
  {
    $socialNetwork = $link->socialNetwork;
    $picto = $socialNetwork->getPicto();
    $graphicItemIcon = $socialNetwork->getGraphicItemIcon();

    return new SocialNetworkView(
      $socialNetwork->getName() ?? '',
      $socialNetwork->getKeyname(),
      $link->url,
      $socialNetwork->getPictoAlt(),
      null !== $graphicItemIcon && '' !== trim($graphicItemIcon) ? trim($graphicItemIcon) : null,
      $socialNetwork instanceof FileInterface && null !== $picto && '' !== trim($picto)
        ? fn (): ?string => $this->fileLinkGenerator->image($socialNetwork, 'picto')
        : null,
    );
  }
}
