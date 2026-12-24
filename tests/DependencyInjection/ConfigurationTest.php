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

namespace Austral\WebsiteBundle\Tests\DependencyInjection;

use Austral\ContentBlockBundle\DependencyInjection\AustralContentBlockExtension;
use Austral\WebsiteBundle\Command\HeroBannerCommand;
use Austral\WebsiteBundle\Configuration\WebsiteConfiguration;
use Austral\WebsiteBundle\DependencyInjection\AustralWebsiteExtension;
use Austral\WebsiteBundle\DependencyInjection\Configuration;
use Austral\WebsiteBundle\Handler\WebsiteHandler;
use Austral\WebsiteBundle\Hero\HeroBanner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The configuration austral_website: the default handler, the role of the drafts, the templates of the pages (the
 * template "default" is added when the application does not give it).
 */
#[CoversClass(Configuration::class)]
#[CoversClass(AustralWebsiteExtension::class)]
#[CoversClass(WebsiteConfiguration::class)]
final class ConfigurationTest extends TestCase
{
  public function testTheDefaults(): void
  {
    self::assertSame([
      'handler' => WebsiteHandler::class,
      'draft_role' => 'ROLE_ADMIN_ACCESS',
      'templates' => [],
      'page_areas' => [],
    ], $this->process([]));
  }

  public function testTheParametersOfTheExtension(): void
  {
    $container = $this->load([]);

    self::assertSame([
      'handler' => WebsiteHandler::class,
      'draft_role' => 'ROLE_ADMIN_ACCESS',
      'templates' => ['default' => Configuration::DEFAULT_TEMPLATE],
      'page_areas' => [],
    ], $container->getParameter(AustralWebsiteExtension::PARAMETER_CONFIG));
    self::assertSame(WebsiteHandler::class, $container->getParameter(AustralWebsiteExtension::PARAMETER_HANDLER));
    self::assertSame(['isChoice' => true, 'path' => '@AustralWebsite/page/page.html.twig'], Configuration::DEFAULT_TEMPLATE);
  }

  public function testTheTemplatesOfTheApplication(): void
  {
    $config = $this->load([[
      'templates' => [
        'default' => ['path' => 'pages/default.html.twig'],
        'Landing_Page' => ['path' => 'pages/landing.html.twig', 'isChoice' => false],
      ],
    ]])->getParameter(AustralWebsiteExtension::PARAMETER_CONFIG);

    self::assertIsArray($config);
    self::assertEquals([
      'default' => ['isChoice' => true, 'path' => 'pages/default.html.twig'],
      'Landing_Page' => ['isChoice' => false, 'path' => 'pages/landing.html.twig'],
    ], $config['templates'], 'The template "default" of the application is kept, the names are not normalized.');
  }

  public function testTheDefaultTemplateIsAddedToTheTemplatesOfTheApplication(): void
  {
    $config = $this->load([['templates' => ['landing' => ['path' => 'pages/landing.html.twig']]]])->getParameter(AustralWebsiteExtension::PARAMETER_CONFIG);

    self::assertIsArray($config);
    self::assertSame(['landing', 'default'], array_keys($config['templates']));
    self::assertSame(Configuration::DEFAULT_TEMPLATE, $config['templates']['default']);
  }

  public function testTheDraftRoleAndTheHandler(): void
  {
    self::assertNull($this->process([['draft_role' => null]])['draft_role'], 'null: nobody sees the drafts.');
    self::assertSame('ROLE_EDITOR', $this->process([['draft_role' => 'ROLE_EDITOR']])['draft_role']);
    self::assertSame('App\Handler\WebsiteHandler', $this->process([['handler' => 'App\Handler\WebsiteHandler']])['handler']);
  }

  public function testTheHandlerCannotBeEmpty(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->process([['handler' => '']]);
  }

  public function testATemplateNeedsAPath(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->process([['templates' => ['landing' => ['isChoice' => true]]]]);
  }

  public function testTheAreasOfThePages(): void
  {
    $configs = [['page_areas' => ['hero' => ['label' => 'fieldset.heroBanner', 'containers' => ['hero-banner'], 'max' => 1, 'auto' => 'hero-banner'], 'side-bar' => null]]];

    self::assertSame([
      'hero' => ['label' => 'fieldset.heroBanner', 'containers' => ['hero-banner'], 'max' => 1, 'auto' => 'hero-banner'],
      'side-bar' => ['label' => null, 'containers' => [], 'max' => null, 'auto' => null],
    ], $this->process($configs)['page_areas']);
    self::assertSame(['hero' => 'fieldset.heroBanner', 'side-bar' => null], $this->load($configs)->getParameter(AustralWebsiteExtension::PARAMETER_PAGE_AREAS));
  }

  #[DataProvider('invalidPageAreas')]
  public function testAnInvalidAreaIsRefused(string $name, string $message): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage($message);
    $this->process([['page_areas' => [$name => []]]]);
  }

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function invalidPageAreas(): iterable
  {
    yield 'master' => ['master', 'and are not "master"'];
    yield 'with a space' => ['side bar', 'The names of "austral_website.page_areas"'];
  }

  /**
   * The areas of the pages are declared, with their limits, in the configuration of content-block-bundle, for the class
   * of the pages.
   */
  public function testTheAreasAreDeclaredToContentBlock(): void
  {
    $container = new ContainerBuilder();
    $container->registerExtension(new AustralContentBlockExtension());
    $container->registerExtension(new AustralWebsiteExtension());
    $container->loadFromExtension('austral_website', []);
    new AustralWebsiteExtension()->prepend($container);
    self::assertSame([], $container->getExtensionConfig('austral_content_block'), 'Without area: nothing.');

    $container->loadFromExtension('austral_website', ['page_areas' => ['hero' => ['containers' => ['banner'], 'max' => 1, 'auto' => 'banner'], 'sidebar' => null]]);
    new AustralWebsiteExtension()->prepend($container);
    $areas = ['hero' => ['containers' => ['banner'], 'max' => 1, 'auto' => 'banner'], 'sidebar' => ['containers' => []]];
    self::assertSame([['areas' => ['Page' => $areas]]], $container->getExtensionConfig('austral_content_block'));

    $container->setParameter('austral.entity.page.class', 'App\Entity\WebPage');
    new AustralWebsiteExtension()->prepend($container);
    self::assertSame(['areas' => ['WebPage' => $areas]], $container->getExtensionConfig('austral_content_block')[0]);
  }

  /**
   * An area that accepts the container "hero-banner" enables it: its template, its style axis and its services.
   */
  public function testTheHeroBannerIsEnabledByItsArea(): void
  {
    $container = new ContainerBuilder();
    $container->registerExtension(new AustralContentBlockExtension());
    $container->registerExtension(new AustralWebsiteExtension());
    $container->loadFromExtension('austral_website', ['page_areas' => ['top' => ['containers' => ['hero-banner']], 'sidebar' => null]]);
    new AustralWebsiteExtension()->prepend($container);

    $config = $container->getExtensionConfig('austral_content_block')[0];
    self::assertSame(['AustralWebsite'], $config['template_namespaces']);
    self::assertSame(HeroBanner::MEDIA_POSITIONS, $config['style_axes'][HeroBanner::AXIS_MEDIA_POSITION]['values']);

    foreach ([[['hero-banner'], true], [['banner'], false]] as [$containers, $enabled])
    {
      $container = new ContainerBuilder();
      $container->setParameter('kernel.bundles', ['AustralContentBlockBundle' => 'Austral\ContentBlockBundle\AustralContentBlockBundle']);
      new AustralWebsiteExtension()->load([['page_areas' => ['top' => ['containers' => $containers]]]], $container);
      self::assertSame($enabled ? ['Page' => ['top']] : [], $container->getParameter('austral_website.hero_areas'));
      self::assertSame($enabled, $container->hasDefinition(HeroBanner::class));
      self::assertSame($enabled, $container->hasDefinition(HeroBannerCommand::class));
    }
  }

  /**
   * An area of an entity of the application (austral_content_block.areas) that accepts the container "hero-banner"
   * enables it, without area of the pages: its template, its style axis, its services and its areas by owner.
   */
  public function testTheHeroBannerIsEnabledByAnAreaOfAnotherOwner(): void
  {
    $container = new ContainerBuilder();
    $container->setParameter('kernel.bundles', ['AustralContentBlockBundle' => 'Austral\ContentBlockBundle\AustralContentBlockBundle']);
    $container->registerExtension(new AustralContentBlockExtension());
    $container->registerExtension(new AustralWebsiteExtension());
    $container->loadFromExtension('austral_content_block', ['areas' => ['Project' => ['hero' => ['containers' => ['hero-banner'], 'max' => 1], 'sidebar' => null]]]);
    $container->loadFromExtension('austral_website', []);
    new AustralWebsiteExtension()->prepend($container);

    $config = $container->getExtensionConfig('austral_content_block')[0];
    self::assertSame(['AustralWebsite'], $config['template_namespaces']);
    self::assertSame(HeroBanner::MEDIA_POSITIONS, $config['style_axes'][HeroBanner::AXIS_MEDIA_POSITION]['values']);
    self::assertSame(['Project' => ['hero']], $container->getParameter(AustralWebsiteExtension::PARAMETER_HERO_AREAS));

    new AustralWebsiteExtension()->load([[]], $container);
    self::assertSame(['Project' => ['hero']], $container->getParameter(AustralWebsiteExtension::PARAMETER_HERO_AREAS));
    self::assertTrue($container->hasDefinition(HeroBanner::class));
    self::assertTrue($container->hasDefinition(HeroBannerCommand::class));
    self::assertSame('%austral_website.hero_areas%', $container->getDefinition(HeroBanner::class)->getArgument('$areas'));
  }

  /**
   * The areas of the hero banner of every owner, in the order of their declaration: the ones of the pages
   * (austral_website.page_areas) first; the containers of an area given again replace the previous ones; an area in a
   * list, without containers, does not accept the container.
   */
  public function testTheHeroAreasByOwner(): void
  {
    $container = new ContainerBuilder();
    $container->setParameter('kernel.bundles', ['AustralContentBlockBundle' => 'Austral\ContentBlockBundle\AustralContentBlockBundle']);
    $container->registerExtension(new AustralContentBlockExtension());
    $container->registerExtension(new AustralWebsiteExtension());
    $container->loadFromExtension('austral_content_block', ['areas' => [
      'Page' => ['bottom' => ['containers' => ['hero-banner']]],
      'Project' => ['hero' => ['containers' => ['hero-banner']], 'cover' => ['containers' => ['hero-banner']]],
      'Article' => ['header'],
    ]]);
    $container->loadFromExtension('austral_content_block', ['areas' => ['Project' => ['cover' => ['containers' => ['slider']], 'hero' => ['max' => 1]]]]);
    $pageAreas = ['page_areas' => ['top' => ['containers' => ['hero-banner']], 'sidebar' => null]];
    $container->loadFromExtension('austral_website', $pageAreas);
    new AustralWebsiteExtension()->prepend($container);
    new AustralWebsiteExtension()->load([$pageAreas], $container);

    self::assertSame(['Page' => ['top', 'bottom'], 'Project' => ['hero']], $container->getParameter(AustralWebsiteExtension::PARAMETER_HERO_AREAS));
  }

  /**
   * The configuration read by key (WebsiteConfiguration): the path of a template, "default" for an unknown one, the
   * templates offered in the admin.
   */
  public function testTheConfigurationOfTheServices(): void
  {
    $config = $this->load([[
      'draft_role' => null,
      'templates' => [
        'landing' => ['path' => 'pages/landing.html.twig'],
        'error' => ['path' => 'pages/error.html.twig', 'isChoice' => false],
      ],
    ]])->getParameter(AustralWebsiteExtension::PARAMETER_CONFIG);
    self::assertIsArray($config);
    $configuration = new WebsiteConfiguration($config);

    self::assertSame('pages/landing.html.twig', $configuration->getTemplatePath('landing'));
    self::assertSame('@AustralWebsite/page/page.html.twig', $configuration->getTemplatePath('unknown'));
    self::assertSame('@AustralWebsite/page/page.html.twig', $configuration->getTemplatePath(null));
    self::assertSame(['choices.templates.landing' => 'landing', 'choices.templates.default' => 'default'], $configuration->getTemplateChoices());
    self::assertNull($configuration->get('draft_role'));
  }

  /**
   * process
   *
   * @param list<array<string, mixed>> $configs
   *
   * @return array<string, mixed>
   */
  private function process(array $configs): array
  {
    return new Processor()->processConfiguration(new Configuration(), $configs);
  }

  /**
   * load
   *
   * @param list<array<string, mixed>> $configs
   *
   * @return ContainerBuilder
   */
  private function load(array $configs): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $container->setParameter('kernel.bundles', []);
    new AustralWebsiteExtension()->load($configs, $container);

    return $container;
  }
}
