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

namespace Austral\WebsiteBundle\DependencyInjection;

use Austral\WebsiteBundle\Handler\WebsiteHandler;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * Austral Website Configuration.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class Configuration implements ConfigurationInterface
{
  /**
   * Template "default", added when the application does not give it.
   */
  public const array DEFAULT_TEMPLATE = [
    'isChoice' => true,
    'path' => '@AustralWebsite/page/page.html.twig',
  ];

  /**
   * {@inheritDoc}
   */
  public function getConfigTreeBuilder(): TreeBuilder
  {
    $treeBuilder = new TreeBuilder('austral_website');

    $treeBuilder->getRootNode()
      ->children()
        ->scalarNode('handler')
          ->info('Service id of the default handler of the website (a WebsiteHandlerInterface), public alias austral.website.handler')
          ->defaultValue(WebsiteHandler::class)
          ->cannotBeEmpty()
        ->end()
        ->scalarNode('draft_role')
          ->info('Role of the users who see the draft pages (private, not indexed); null: nobody')
          ->defaultValue('ROLE_ADMIN_ACCESS')
        ->end()
        ->arrayNode('templates')
          ->info('Templates of the pages, by name (the column template of the pages, "default" when it is empty); isChoice: offered in the admin')
          ->useAttributeAsKey('name')
          ->normalizeKeys(false)
          ->arrayPrototype()
            ->children()
              ->booleanNode('isChoice')->defaultTrue()->end()
              ->scalarNode('path')->isRequired()->cannotBeEmpty()->end()
            ->end()
          ->end()
        ->end()
      ->end();

    return $treeBuilder;
  }
}
