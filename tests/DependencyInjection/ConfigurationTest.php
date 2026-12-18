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

use Austral\WebsiteBundle\Configuration\WebsiteConfiguration;
use Austral\WebsiteBundle\DependencyInjection\AustralWebsiteExtension;
use Austral\WebsiteBundle\DependencyInjection\Configuration;
use Austral\WebsiteBundle\Handler\WebsiteHandler;
use PHPUnit\Framework\Attributes\CoversClass;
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
    ], $this->process([]));
  }

  public function testTheParametersOfTheExtension(): void
  {
    $container = $this->load([]);

    self::assertSame([
      'handler' => WebsiteHandler::class,
      'draft_role' => 'ROLE_ADMIN_ACCESS',
      'templates' => ['default' => Configuration::DEFAULT_TEMPLATE],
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
