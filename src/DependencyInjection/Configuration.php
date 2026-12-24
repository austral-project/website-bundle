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

use Austral\ContentBlockBundle\DependencyInjection\Configuration as ContentBlockConfiguration;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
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
        ->arrayNode('page_areas')
          ->info('Areas of content blocks of the pages, by name, shown in the admin in this order before the content (area "master"); declared in austral_content_block.areas by the bundle')
          ->useAttributeAsKey('name')
          ->normalizeKeys(false)
          ->validate()
            ->ifTrue(static fn (array $areas): bool => [] !== array_filter(array_keys($areas), static fn (int|string $area): bool => ComponentsInterface::DEFAULT_AREA === $area || 1 !== preg_match(ContentBlockConfiguration::AREA_PATTERN, (string) $area)))
            ->thenInvalid('The names of "austral_website.page_areas" contain letters, digits, "_" and "-", and are not "'.ComponentsInterface::DEFAULT_AREA.'" (the content of the page): %s')
          ->end()
          ->arrayPrototype()
            ->children()
              ->scalarNode('label')
                ->info('Title of the area in the form of the pages: translation key (domain austral) or text, the name of the area by default')
                ->defaultNull()
              ->end()
              ->arrayNode('containers')
                ->info('Keynames of the containers accepted by the area, every container by default')
                ->performNoDeepMerging()
                ->scalarPrototype()->cannotBeEmpty()->end()
              ->end()
              ->integerNode('max')
                ->info('Maximum number of containers of the area, no maximum by default')
                ->defaultNull()
                ->min(1)
              ->end()
              ->scalarNode('auto')
                ->info('Keyname of a container added to the area by the editor when it has none, one of its containers: it cannot be removed or moved (e.g. hero-banner)')
                ->defaultNull()
                ->cannotBeEmpty()
              ->end()
            ->end()
          ->end()
        ->end()
      ->end();

    return $treeBuilder;
  }
}
