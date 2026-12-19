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

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Austral Website Twig Extension.
 *
 * Functions (their work is done by WebsiteRuntime, created only when a template uses them):
 *
 * austral_social_networks(): the social networks of the site of the current request (or of the UrlContext given), by
 * position, each with an http or https URL only (SocialNetworkView: name, keyname, url, pictoUrl, pictoAlt,
 * graphicItemIcon; pictoUrl is generated when it is read):
 *
 *   {% for socialNetwork in austral_social_networks() %}
 *     <a href="{{ socialNetwork.url }}" rel="noopener">{{ socialNetwork.name }}</a>
 *   {% endfor %}
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class WebsiteExtension extends AbstractExtension
{
  /**
   * {@inheritDoc}
   */
  public function getFunctions(): array
  {
    return [
      new TwigFunction('austral_social_networks', [WebsiteRuntime::class, 'socialNetworks']),
    ];
  }
}
