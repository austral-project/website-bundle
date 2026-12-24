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

use Austral\AdminBundle\DependencyInjection\AdminModulesPrepender;
use Austral\WebsiteBundle\Handler\WebsiteHandlerInterface;
use Austral\WebsiteBundle\Hero\HeroBanner;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/**
 * Austral Website Extension.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class AustralWebsiteExtension extends Extension implements PrependExtensionInterface
{
  /**
   * Parameter of the configuration austral_website.
   */
  public const string PARAMETER_CONFIG = 'austral_website';

  /**
   * Parameter of the service id of the default handler.
   */
  public const string PARAMETER_HANDLER = 'austral_website.handler';

  /**
   * Parameter of the areas of content blocks of the pages: titles by name.
   */
  public const string PARAMETER_PAGE_AREAS = 'austral_website.page_areas';

  /**
   * Parameter of the areas that accept the container "hero-banner": names of the areas by short classname of their
   * owner (the pages and the entities of the application), in the order of their declaration.
   */
  public const string PARAMETER_HERO_AREAS = 'austral_website.hero_areas';

  /**
   * Bridge: the modules of website-bundle in admin-bundle, when it is enabled, the areas of the pages in the
   * configuration of content-block-bundle, and the container "hero-banner" when an area accepts it.
   *
   * @param ContainerBuilder $container
   *
   * @return void
   */
  public function prepend(ContainerBuilder $container): void
  {
    if (class_exists(AdminModulesPrepender::class))
    {
      AdminModulesPrepender::prepend($container, __DIR__.'/../Bridge/Admin/austral_admin.yaml');
    }
    $this->prependPageAreas($container);
    $this->prependHeroBanner($container);
  }

  /**
   * prependPageAreas
   * The areas of austral_website.page_areas are declared, with their limits, in austral_content_block.areas for the
   * class of the pages (austral.entity.page.class): the application declares them once.
   *
   * @param ContainerBuilder $container
   *
   * @return void
   */
  private function prependPageAreas(ContainerBuilder $container): void
  {
    if (!$container->hasExtension('austral_content_block'))
    {
      return;
    }
    $configs = $container->getParameterBag()->resolveValue($container->getExtensionConfig($this->getAlias()));
    $pageAreas = $this->processConfiguration(new Configuration(), $configs)['page_areas'];
    $areas = [];
    foreach ($pageAreas as $name => $area)
    {
      $areas[$name] = ['containers' => $area['containers']] + (null !== $area['max'] ? ['max' => $area['max']] : []) + (null !== $area['auto'] ? ['auto' => $area['auto']] : []);
    }
    if ([] === $areas)
    {
      return;
    }
    $container->prependExtensionConfig('austral_content_block', ['areas' => [$this->pageOwner($container) => $areas]]);
  }

  /**
   * prependHeroBanner
   * The areas of austral_content_block.areas that accept the container "hero-banner", whatever their owner (the pages
   * by austral_website.page_areas, prepended before, or an entity of the application such as a project), are kept in
   * austral_website.hero_areas for load(); when there are some, the template of the container and its style axis are
   * added to the configuration of content-block-bundle.
   *
   * @param ContainerBuilder $container
   *
   * @return void
   */
  private function prependHeroBanner(ContainerBuilder $container): void
  {
    if (!$container->hasExtension('austral_content_block'))
    {
      return;
    }
    $heroAreas = $this->contentBlockHeroAreas($container->getExtensionConfig('austral_content_block'));
    $container->setParameter(self::PARAMETER_HERO_AREAS, $heroAreas);
    if ([] === $heroAreas)
    {
      return;
    }
    $container->prependExtensionConfig('austral_content_block', [
      'template_namespaces' => ['AustralWebsite'],
      'style_axes' => [HeroBanner::AXIS_MEDIA_POSITION => ['responsive' => false, 'values' => HeroBanner::MEDIA_POSITIONS]],
    ]);
  }

  /**
   * contentBlockHeroAreas
   * The areas that accept the container "hero-banner" by short classname of their owner, read in the configurations
   * of content-block-bundle (austral_content_block.areas) as they are merged: the containers of an area given again
   * replace the previous ones, an area without containers keeps them. The configurations are read as they are written
   * (an area in a list has no containers): only the names and the containers are needed.
   *
   * @param array<array-key, mixed> $configs configurations of content-block-bundle, the first one first
   *
   * @return array<string, list<string>>
   */
  private function contentBlockHeroAreas(array $configs): array
  {
    $containers = [];
    foreach ($configs as $config)
    {
      $owners = \is_array($config) ? ($config['areas'] ?? null) : null;
      if (!\is_array($owners))
      {
        continue;
      }
      foreach ($owners as $owner => $areas)
      {
        if (!\is_array($areas))
        {
          continue;
        }
        foreach ($areas as $name => $area)
        {
          if (\is_array($area) && \is_array($area['containers'] ?? null))
          {
            $containers[(string) $owner][(string) $name] = $area['containers'];
          }
        }
      }
    }

    $heroAreas = [];
    foreach ($containers as $owner => $areas)
    {
      $names = array_keys(array_filter($areas, static fn (array $accepted): bool => \in_array(HeroBanner::KEYNAME, $accepted, true)));
      if ([] !== $names)
      {
        $heroAreas[$owner] = array_map('strval', $names);
      }
    }

    return $heroAreas;
  }

  /**
   * ownerHeroAreas
   * The areas that accept the container "hero-banner" by short classname of their owner: the ones of
   * austral_content_block.areas found by prepend(), with the ones of austral_website.page_areas for the pages first (the
   * only ones when prepend() was not called).
   *
   * @param ContainerBuilder                       $container
   * @param array<array-key, array<string, mixed>> $pageAreas austral_website.page_areas
   *
   * @return array<string, list<string>>
   */
  private function ownerHeroAreas(ContainerBuilder $container, array $pageAreas): array
  {
    $found = $container->hasParameter(self::PARAMETER_HERO_AREAS) ? $container->getParameter(self::PARAMETER_HERO_AREAS) : [];
    $heroAreas = [];
    foreach (\is_array($found) ? $found : [] as $owner => $areas)
    {
      $heroAreas[(string) $owner] = array_values(array_map('strval', \is_array($areas) ? $areas : []));
    }
    $pageHeroAreas = $this->heroAreas($pageAreas);
    if ([] !== $pageHeroAreas)
    {
      $page = $this->pageOwner($container);
      $heroAreas[$page] = array_values(array_unique([...$pageHeroAreas, ...($heroAreas[$page] ?? [])]));
    }

    return array_filter($heroAreas, static fn (array $areas): bool => [] !== $areas);
  }

  /**
   * pageOwner
   * The short classname of the pages (austral.entity.page.class), the key of their areas in austral_content_block.areas.
   *
   * @param ContainerBuilder $container
   *
   * @return string
   */
  private function pageOwner(ContainerBuilder $container): string
  {
    $pageClass = $container->hasParameter('austral.entity.page.class') ? (string) $container->getParameter('austral.entity.page.class') : 'Page';

    return basename(str_replace('\\', '/', $pageClass));
  }

  /**
   * heroAreas
   * The names of the areas of the pages that accept the container "hero-banner" by its keyname.
   *
   * @param array<array-key, array<string, mixed>> $pageAreas austral_website.page_areas
   *
   * @return list<string>
   */
  private function heroAreas(array $pageAreas): array
  {
    return array_map('strval', array_keys(array_filter($pageAreas, static fn (array $area): bool => \in_array(HeroBanner::KEYNAME, $area['containers'], true))));
  }

  /**
   * {@inheritDoc}
   *
   * @throws \Exception
   */
  public function load(array $configs, ContainerBuilder $container): void
  {
    $config = $this->processConfiguration(new Configuration(), $configs);
    $config['templates'] += ['default' => Configuration::DEFAULT_TEMPLATE];
    $container->setParameter(self::PARAMETER_CONFIG, $config);
    $container->setParameter(self::PARAMETER_HANDLER, $config['handler']);
    $container->setParameter(self::PARAMETER_PAGE_AREAS, array_map(static fn (array $area): ?string => $area['label'], $config['page_areas']));
    // Read before parameters.yaml: the class of the pages of the application, as in prepend()
    $heroAreas = $this->ownerHeroAreas($container, $config['page_areas']);
    $container->setParameter(self::PARAMETER_HERO_AREAS, $heroAreas);

    $loader = new YamlFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config'));
    $loader->load('parameters.yaml');
    $loader->load('services.yaml');
    // Rules of the uploads of the images of the pages and of the pictos of the social networks, cropper of these
    // pictos, merged by entity-file-bundle (EntityFileCompiler)
    $loader->load('austral_entity_file.yaml');
    $this->loadBridges($container, $loader);
    if ([] !== $heroAreas && $this->hasBundle($container, 'Austral\\ContentBlockBundle\\AustralContentBlockBundle'))
    {
      $loader->load('hero_banner.yaml');
    }

    // The handlers of the application (WebsiteHandlerInterface): service locator of HandlerLocator, reset between two
    // requests
    $container->registerForAutoconfiguration(WebsiteHandlerInterface::class)
      ->addTag(WebsiteHandlerInterface::TAG)
      ->addTag('kernel.reset', ['method' => 'reset']);
  }

  /**
   * loadBridges
   * The services of the bridges of the bundles that are enabled: admin-bundle, and admin-bundle with
   * graphic-items-bundle (the picto of graphic-items-bundle of the social networks).
   *
   * @param ContainerBuilder $container
   * @param YamlFileLoader   $loader
   *
   * @return void
   *
   * @throws \Exception
   */
  protected function loadBridges(ContainerBuilder $container, YamlFileLoader $loader): void
  {
    if ($this->hasBundle($container, 'Austral\\AdminBundle\\AustralAdminBundle'))
    {
      $loader->load('bridge/admin.yaml');
      if ($this->hasBundle($container, 'Austral\\GraphicItemsBundle\\AustralGraphicItemsBundle'))
      {
        $loader->load('bridge/admin_graphic_items.yaml');
      }
    }
  }

  /**
   * hasBundle
   *
   * @param ContainerBuilder $container
   * @param string           $class
   *
   * @return bool
   */
  private function hasBundle(ContainerBuilder $container, string $class): bool
  {
    $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

    return \is_array($bundles) && \in_array($class, $bundles, true);
  }

  /**
   * {@inheritDoc}
   */
  public function getNamespace(): string
  {
    return 'https://austral.dev/schema/dic/austral_website';
  }
}
