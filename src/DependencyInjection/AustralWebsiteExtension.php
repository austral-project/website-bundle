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
   * Bridge: the modules of website-bundle in admin-bundle, when it is enabled.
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

    $loader = new YamlFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config'));
    $loader->load('parameters.yaml');
    $loader->load('services.yaml');
    // Rules of the uploads of the images of the pages and of the pictos of the social networks, cropper of these
    // pictos, merged by entity-file-bundle (EntityFileCompiler)
    $loader->load('austral_entity_file.yaml');
    $this->loadBridges($container, $loader);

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
    $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];
    $bundles = \is_array($bundles) ? $bundles : [];

    if (\in_array('Austral\\AdminBundle\\AustralAdminBundle', $bundles, true))
    {
      $loader->load('bridge/admin.yaml');
      if (\in_array('Austral\\GraphicItemsBundle\\AustralGraphicItemsBundle', $bundles, true))
      {
        $loader->load('bridge/admin_graphic_items.yaml');
      }
    }
  }

  /**
   * {@inheritDoc}
   */
  public function getNamespace(): string
  {
    return 'https://austral.dev/schema/dic/austral_website';
  }
}
