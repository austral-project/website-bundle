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

use Austral\AdminBundle\DependencyInjection\AustralAdminExtension;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Module\ModuleResolver;
use Austral\AdminBundle\Page\EntityQuery;
use Austral\AdminBundle\Page\ListUrlStore;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\Contracts\Link\LinkResolverInterface;
use Austral\DomainBundle\Services\DomainRedirectResolver;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\EntityBundle\Event\EntityManagerEvent;
use Austral\EntityFileBundle\File\Link\Generator;
use Austral\HttpBundle\Event\Interfaces\HttpEventInterface;
use Austral\SeoBundle\Configuration\SeoConfiguration;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Event\TreePageParentEvent;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\JsonLd\Variable\SiteVariableProviderInterface;
use Austral\SeoBundle\Protection\ProtectionChecker;
use Austral\SeoBundle\Routing\UrlResolver;
use Austral\ToolsBundle\Services\Debug;
use Austral\WebsiteBundle\AustralWebsiteBundle;
use Austral\WebsiteBundle\Bridge\Admin\ConfigAdmin;
use Austral\WebsiteBundle\Bridge\Admin\HeroBannerFields;
use Austral\WebsiteBundle\Bridge\Admin\Listener\DashboardListener;
use Austral\WebsiteBundle\Bridge\Admin\Listener\PageBranchDeleteListener;
use Austral\WebsiteBundle\Bridge\Admin\Listener\PageHasChildrenListener;
use Austral\WebsiteBundle\Bridge\Admin\Listener\PageSortListener;
use Austral\WebsiteBundle\Bridge\Admin\Listener\TemplateFormListener;
use Austral\WebsiteBundle\Bridge\Admin\Listener\WysiwygVariablesListener;
use Austral\WebsiteBundle\Bridge\Admin\PageAdmin;
use Austral\WebsiteBundle\Bridge\Admin\PageLinkSelectorProvider;
use Austral\WebsiteBundle\Bridge\Admin\SocialNetworkAdmin;
use Austral\WebsiteBundle\Bridge\GraphicItems\GraphicItemPicto;
use Austral\WebsiteBundle\Config\ConfigKeynames;
use Austral\WebsiteBundle\Config\ConfigVariable;
use Austral\WebsiteBundle\Config\ConfigVariableReplacer;
use Austral\WebsiteBundle\Configuration\WebsiteConfiguration;
use Austral\WebsiteBundle\Controller\WebsiteController;
use Austral\WebsiteBundle\DependencyInjection\AustralWebsiteExtension;
use Austral\WebsiteBundle\DependencyInjection\Compiler\WebsiteHandlerPass;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigInterface;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigTranslateInterface;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigValueByDomainInterface;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\Entity\Interfaces\PageTranslateInterface;
use Austral\WebsiteBundle\Entity\Interfaces\SocialNetworkInterface;
use Austral\WebsiteBundle\Entity\Interfaces\SocialNetworkTranslateInterface;
use Austral\WebsiteBundle\EntityManager\ConfigEntityManager;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Austral\WebsiteBundle\EntityManager\SocialNetworkEntityManager;
use Austral\WebsiteBundle\Error\ErrorPageRenderer;
use Austral\WebsiteBundle\Event\WebsiteHttpEvent;
use Austral\WebsiteBundle\EventSubscriber\WebsiteHttpEventSubscriber;
use Austral\WebsiteBundle\Handler\HandlerLocator;
use Austral\WebsiteBundle\Handler\WebsiteHandler;
use Austral\WebsiteBundle\Handler\WebsiteHandlerInterface;
use Austral\WebsiteBundle\Listener\ConfigDuplicateListener;
use Austral\WebsiteBundle\Listener\ConfigVariableResponseListener;
use Austral\WebsiteBundle\Listener\ErrorPageListener;
use Austral\WebsiteBundle\Listener\PageDeleteListener;
use Austral\WebsiteBundle\Listener\PageDomainReassignListener;
use Austral\WebsiteBundle\Listener\PageDuplicateListener;
use Austral\WebsiteBundle\Listener\TreePageParentListener;
use Austral\WebsiteBundle\Page\PageDomainIds;
use Austral\WebsiteBundle\Page\PageKeynames;
use Austral\WebsiteBundle\Page\PageParentResolver;
use Austral\WebsiteBundle\Request\WebsiteRequestProcessor;
use Austral\WebsiteBundle\SocialNetwork\SocialNetworks;
use Austral\WebsiteBundle\Template\TemplateParameters;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Config;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\ConfigTranslate;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\ConfigValueByDomain;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\PageTranslate;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\SocialNetwork;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\SocialNetworkTranslate;
use Austral\WebsiteBundle\Tests\Fixtures\FrozenClock;
use Austral\WebsiteBundle\Tests\Fixtures\Handler\ShopHandler;
use Austral\WebsiteBundle\Twig\WebsiteExtension;
use Austral\WebsiteBundle\Twig\WebsiteRuntime;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\ORM\Tools\ResolveTargetEntityListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The services are defined explicitly: a missing or misnamed argument only shows up when the container is compiled or
 * the service is created. This test loads the extension, compiles the container and creates every service of the
 * bundle, without admin-bundle, with the bridge of admin-bundle and with the bridges of admin-bundle and
 * graphic-items-bundle; the services of the other bundles (domain-bundle,
 * seo-bundle, entity-file-bundle, Doctrine, the router, Twig, the security) are set after the compilation.
 */
#[CoversClass(AustralWebsiteExtension::class)]
#[CoversClass(AustralWebsiteBundle::class)]
#[CoversClass(WebsiteHandlerPass::class)]
final class ContainerTest extends TestCase
{
  private const string ADMIN_BUNDLE = 'Austral\\AdminBundle\\AustralAdminBundle';

  private const string GRAPHIC_ITEMS_BUNDLE = 'Austral\\GraphicItemsBundle\\AustralGraphicItemsBundle';

  private const string RESOLVE_TARGET_ENTITY = 'doctrine.orm.listeners.resolve_target_entity';

  /**
   * Services of the application and of the other bundles, set after the compilation.
   */
  private const array SYNTHETIC_SERVICES = [
    'doctrine.orm.entity_manager' => EntityManagerInterface::class,
    'router' => RouterInterface::class,
    'translator' => TranslatorInterface::class,
    'twig' => Environment::class,
    'austral.entity_file.link.generator' => Generator::class,
    DomainsManagement::class => DomainsManagement::class,
    DomainRedirectResolver::class => DomainRedirectResolver::class,
    UrlContextProviderInterface::class => UrlContextProviderInterface::class,
    UrlResolver::class => UrlResolver::class,
    UrlIndex::class => UrlIndex::class,
    ProtectionChecker::class => ProtectionChecker::class,
    SeoConfiguration::class => SeoConfiguration::class,
    LinkResolverInterface::class => LinkResolverInterface::class,
  ];

  /**
   * Optional service of the security (SecurityBundle), left out by $withSecurity = false.
   */
  private const string AUTHORIZATION_CHECKER = 'security.authorization_checker';

  /**
   * Services of admin-bundle used by the bridge, set after the compilation.
   */
  private const array ADMIN_SERVICES = [
    'austral.admin.module_registry' => ModuleRegistry::class,
    ContentBlockTargets::class => ContentBlockTargets::class,
    ModuleAccess::class => ModuleAccess::class,
    'austral.admin.url_generator' => AdminUrlGenerator::class,
    EntityQuery::class => EntityQuery::class,
    ModuleResolver::class => ModuleResolver::class,
    ListUrlStore::class => ListUrlStore::class,
  ];

  /**
   * Public aliases defined by the extension: the supported way to get a service from the container.
   */
  private const array PUBLIC_ALIASES = [
    'austral.entity_manager.config' => ConfigEntityManager::class,
    'austral.entity_manager.page' => PageEntityManager::class,
    'austral.entity_manager.social_network' => SocialNetworkEntityManager::class,
    'austral.website.config' => WebsiteConfiguration::class,
    'austral.website.config_variable' => ConfigVariable::class,
    'austral.website.social_networks' => SocialNetworks::class,
    'austral.website.template' => TemplateParameters::class,
  ];

  /**
   * Private aliases of the interfaces of the other bundles implemented by the bundle: none (the variables of the site
   * of seo-bundle are given by a tag, SocialProfileProviderInterface no longer exists).
   */
  private const array PRIVATE_ALIASES = [];

  /**
   * @return iterable<string, array{class-string, bool, bool}>
   */
  public static function serviceIds(): iterable
  {
    foreach ([[false, false], [true, false], [true, true]] as [$withAdmin, $withGraphicItems])
    {
      foreach (self::bundleServices($withAdmin, $withGraphicItems) as $class)
      {
        yield ($withAdmin ? 'with admin: ' : '').($withGraphicItems ? 'with graphic-items: ' : '').$class => [$class, $withAdmin, $withGraphicItems];
      }
    }
  }

  /**
   * @param class-string $class
   */
  #[DataProvider('serviceIds')]
  public function testEveryServiceCanBeCreated(string $class, bool $withAdmin, bool $withGraphicItems): void
  {
    self::assertInstanceOf($class, $this->compiledContainer(withAdmin: $withAdmin, withGraphicItems: $withGraphicItems)->get($class));
  }

  public function testTheBundleDefinesNoOtherService(): void
  {
    foreach ([[false, false], [true, false], [true, true], [false, true]] as [$withAdmin, $withGraphicItems])
    {
      $ids = [];
      foreach (self::loadExtension(withAdmin: $withAdmin, withGraphicItems: $withGraphicItems)->getDefinitions() as $id => $definition)
      {
        if (str_starts_with($id, 'Austral\\WebsiteBundle\\'))
        {
          $ids[] = $id;
        }
      }
      sort($ids);

      $expected = self::bundleServices($withAdmin, $withGraphicItems);
      sort($expected);

      self::assertSame($expected, $ids, ($withAdmin ? 'with admin' : 'without admin').', '.($withGraphicItems ? 'with graphic-items' : 'without graphic-items'));
    }
  }

  public function testTheAdminBridgeIsLoadedOnlyWithAdminBundle(): void
  {
    $withoutAdmin = self::loadExtension();
    foreach ([PageAdmin::class, ConfigAdmin::class, DashboardListener::class, TemplateFormListener::class, WysiwygVariablesListener::class, PageSortListener::class, PageHasChildrenListener::class, PageBranchDeleteListener::class] as $class)
    {
      self::assertFalse($withoutAdmin->hasDefinition($class), $class);
    }

    $withAdmin = self::loadExtension(withAdmin: true);
    self::assertTrue($withAdmin->getDefinition(PageAdmin::class)->hasTag('austral.admin'));
    self::assertTrue($withAdmin->getDefinition(ConfigAdmin::class)->hasTag('austral.admin'));
    self::assertTrue($withAdmin->getDefinition(SocialNetworkAdmin::class)->hasTag('austral.admin'));
    // The fieldset of the hero banner, shared by the form of the pages and the admins of the application
    self::assertEquals(new Reference(HeroBannerFields::class), $withAdmin->getDefinition(PageAdmin::class)->getArgument('$heroBannerFields'));
    self::assertSame('%austral_website.hero_areas%', $withAdmin->getDefinition(HeroBannerFields::class)->getArgument('$heroAreas'));
  }

  /**
   * The picto of graphic-items-bundle of the social networks: its bridge is loaded only with admin-bundle and
   * graphic-items-bundle, and given to SocialNetworkAdmin when it exists (optional argument).
   */
  public function testTheBridgeOfGraphicItemsIsLoadedOnlyWithAdminAndGraphicItems(): void
  {
    self::assertFalse(self::loadExtension()->hasDefinition(GraphicItemPicto::class), 'Without admin-bundle nor graphic-items-bundle.');
    self::assertFalse(self::loadExtension(withGraphicItems: true)->hasDefinition(GraphicItemPicto::class), 'Without admin-bundle.');
    self::assertFalse(self::loadExtension(withAdmin: true)->hasDefinition(GraphicItemPicto::class), 'Without graphic-items-bundle.');
    self::assertTrue(self::loadExtension(withAdmin: true, withGraphicItems: true)->hasDefinition(GraphicItemPicto::class));

    $argument = self::loadExtension(withAdmin: true)->getDefinition(SocialNetworkAdmin::class)->getArgument('$graphicItemPicto');
    self::assertInstanceOf(Reference::class, $argument);
    self::assertSame(GraphicItemPicto::class, (string) $argument);
    self::assertSame(ContainerInterface::IGNORE_ON_INVALID_REFERENCE, $argument->getInvalidBehavior());

    $withoutGraphicItems = $this->compiledContainer(withAdmin: true);
    self::assertNull(self::property($withoutGraphicItems->get(SocialNetworkAdmin::class), 'graphicItemPicto'));
    $withGraphicItems = $this->compiledContainer(withAdmin: true, withGraphicItems: true);
    self::assertInstanceOf(GraphicItemPicto::class, self::property($withGraphicItems->get(SocialNetworkAdmin::class), 'graphicItemPicto'));
  }

  /**
   * The social networks: a provider of the variables of the site of seo-bundle (tag austral_seo.site_variable_provider,
   * priority 0: after domain-bundle, before seo-bundle), the function austral_social_networks() of Twig (extension and
   * runtime), the services they need.
   */
  public function testTheSocialNetworks(): void
  {
    $container = self::loadExtension();

    self::assertSame([['priority' => 0]], $container->getDefinition(SocialNetworks::class)->getTag(SiteVariableProviderInterface::TAG));
    self::assertFalse($container->hasAlias('Austral\\SeoBundle\\Seo\\SocialProfileProviderInterface'), 'No alias of the old interface.');
    self::assertSame([[]], $container->getDefinition(WebsiteExtension::class)->getTag('twig.extension'));
    self::assertSame([[]], $container->getDefinition(WebsiteRuntime::class)->getTag('twig.runtime'));
    $definition = $container->getDefinition(SocialNetworks::class);
    self::assertEquals(new Reference(SocialNetworkEntityManager::class), $definition->getArgument('$socialNetworkEntityManager'));
    self::assertEquals(new Reference(UrlContextProviderInterface::class), $definition->getArgument('$urlContextProvider'));
    self::assertEquals(new Reference(PageDomainIds::class), $definition->getArgument('$pageDomainIds'));
    self::assertEquals(new Reference(DomainsManagement::class), $definition->getArgument('$domainsManagement'));
    $runtime = $container->getDefinition(WebsiteRuntime::class);
    self::assertEquals(new Reference(SocialNetworks::class), $runtime->getArgument('$socialNetworks'));
    self::assertEquals(new Reference('austral.entity_file.link.generator'), $runtime->getArgument('$fileLinkGenerator'));
    $entityManager = $container->getDefinition(SocialNetworkEntityManager::class);
    self::assertSame('%austral.entity.social_network.class%', $entityManager->getArgument('$class'));
    self::assertSame('%kernel.default_locale%', $entityManager->getArgument('$defaultLanguage'));

    $this->compile($container, true);
    self::assertInstanceOf(SocialNetworks::class, $container->get(SocialNetworks::class));
  }

  /**
   * The rule of the uploads of the pictos of the social networks and their cropper, merged by entity-file-bundle.
   */
  public function testTheUploadsAndTheCropperOfThePictos(): void
  {
    $container = self::loadExtension();

    $uploads = $container->getParameter('austral_entity_file.uploads.website_bundle');
    self::assertIsArray($uploads);
    self::assertArrayHasKey('page_image', $uploads);
    self::assertSame('2M', $uploads['social_network_picto']['size']['max'] ?? null);
    $croppers = $container->getParameter('austral_entity_file.cropper.website_bundle');
    self::assertIsArray($croppers);
    self::assertArrayHasKey('social_network_picto', $croppers);
  }

  /**
   * Only the controller (read by the controller resolver) is public; the other services are reached by the documented
   * public aliases.
   */
  public function testOnlyTheDocumentedAliasesArePublic(): void
  {
    $container = self::loadExtension(withAdmin: true, withGraphicItems: true);

    foreach ($container->getDefinitions() as $id => $definition)
    {
      if (str_starts_with($id, 'Austral\\WebsiteBundle\\'))
      {
        self::assertSame(WebsiteController::class === $id, $definition->isPublic(), \sprintf('The service "%s".', $id));
      }
    }

    $aliases = [];
    $privateAliases = [];
    foreach ($container->getAliases() as $id => $alias)
    {
      if (str_starts_with((string) $alias, 'Austral\\WebsiteBundle\\'))
      {
        if ($alias->isPublic())
        {
          $aliases[$id] = (string) $alias;
        }
        else
        {
          $privateAliases[$id] = (string) $alias;
        }
      }
    }
    ksort($aliases);
    ksort($privateAliases);

    self::assertSame(self::PUBLIC_ALIASES, $aliases);
    self::assertSame(self::PRIVATE_ALIASES, $privateAliases, 'Only the aliases of the interfaces of the other bundles are private.');
  }

  public function testThePublicAliasesCanBeFetched(): void
  {
    $container = $this->compiledContainer(publicServices: false);

    foreach (self::PUBLIC_ALIASES as $alias => $class)
    {
      self::assertInstanceOf($class, $container->get($alias));
    }
    self::assertInstanceOf(WebsiteHandler::class, $container->get(WebsiteHandlerPass::DEFAULT_HANDLER_ALIAS), 'austral.website.handler: the default handler.');
    self::assertInstanceOf(WebsiteController::class, $container->get(WebsiteController::class));
  }

  public function testTheStateIsResetBetweenTwoRequests(): void
  {
    $container = self::loadExtension(withAdmin: true);

    foreach ([ConfigVariable::class, WebsiteHandler::class, TemplateParameters::class, TreePageParentListener::class, WysiwygVariablesListener::class, PageLinkSelectorProvider::class, SocialNetworks::class] as $class)
    {
      self::assertSame([['method' => 'reset']], $container->getDefinition($class)->getTag('kernel.reset'), $class);
    }
  }

  public function testTheListenersListenToTheirEvents(): void
  {
    $container = self::loadExtension(withAdmin: true);

    self::assertSame([[]], $container->getDefinition(WebsiteHttpEventSubscriber::class)->getTag('kernel.event_subscriber'));
    self::assertSame([
      HttpEventInterface::EVENT_AUSTRAL_HTTP_REQUEST_INITIALISE => ['onRequestInitialise', WebsiteHttpEventSubscriber::PRIORITY],
      WebsiteHttpEvent::EVENT_AUSTRAL_HTTP_REQUEST => ['onRequest', WebsiteHttpEventSubscriber::PRIORITY],
      WebsiteHttpEvent::EVENT_AUSTRAL_HTTP_RESPONSE => ['onResponse', WebsiteHttpEventSubscriber::PRIORITY],
    ], WebsiteHttpEventSubscriber::getSubscribedEvents());
    self::assertSame(
      [['event' => WebsiteHttpEvent::EVENT_AUSTRAL_HTTP_RESPONSE, 'method' => 'onResponse']],
      $container->getDefinition(ConfigVariableResponseListener::class)->getTag('kernel.event_listener')
    );
    self::assertSame(
      [['event' => WebsiteHttpEvent::EVENT_AUSTRAL_HTTP_EXCEPTION, 'method' => 'onException']],
      $container->getDefinition(ErrorPageListener::class)->getTag('kernel.event_listener')
    );
    self::assertSame(
      [['event' => TreePageParentEvent::NAME, 'method' => 'onTreePageParent']],
      $container->getDefinition(TreePageParentListener::class)->getTag('kernel.event_listener')
    );
    self::assertSame(
      [['event' => EntityManagerEvent::EVENT_DUPLICATE, 'method' => 'duplicate', 'priority' => PageDuplicateListener::PRIORITY]],
      $container->getDefinition(PageDuplicateListener::class)->getTag('kernel.event_listener')
    );
    self::assertSame(
      [
        ['event' => 'austral.domain.unattached', 'method' => 'onUnattached'],
        ['event' => 'austral.domain.reassign', 'method' => 'onReassign'],
        ['event' => 'austral.domain.reassign.apply', 'method' => 'onReassignApply'],
      ],
      $container->getDefinition(PageDomainReassignListener::class)->getTag('kernel.event_listener')
    );
    self::assertSame(
      [['event' => 'austral.admin.dashboard', 'method' => 'dashboard']],
      $container->getDefinition(DashboardListener::class)->getTag('kernel.event_listener')
    );
    self::assertSame(
      [['event' => 'austral.admin.form.configure', 'method' => 'formConfigure']],
      $container->getDefinition(TemplateFormListener::class)->getTag('kernel.event_listener')
    );
    self::assertSame(
      [['event' => 'austral.form.field.build', 'method' => 'buildField']],
      $container->getDefinition(WysiwygVariablesListener::class)->getTag('kernel.event_listener')
    );
    self::assertSame(
      [['priority' => PageLinkSelectorProvider::PRIORITY]],
      $container->getDefinition(PageLinkSelectorProvider::class)->getTag('austral_content_block.link_selector_provider')
    );
  }

  /**
   * The keys of the pages unique in their domain (PageKeynames), shared by the copy of a page and the page "Elements to
   * attach" of domain-bundle (PageDomainReassignListener, loaded without admin-bundle: the events are dispatched by
   * domain-bundle).
   */
  public function testThePageKeysAndTheReassignmentOfThePages(): void
  {
    $container = self::loadExtension();

    $keynames = $container->getDefinition(PageKeynames::class);
    self::assertFalse($keynames->isPublic());
    self::assertEquals(new Reference(PageEntityManager::class), $keynames->getArgument('$pageEntityManager'));
    self::assertEquals(new Reference(PageKeynames::class), $container->getDefinition(PageDuplicateListener::class)->getArgument('$pageKeynames'));

    $listener = $container->getDefinition(PageDomainReassignListener::class);
    self::assertFalse($listener->isPublic());
    self::assertEquals(new Reference(PageEntityManager::class), $listener->getArgument('$pageEntityManager'));
    self::assertEquals(new Reference(PageDomainIds::class), $listener->getArgument('$pageDomainIds'));
    self::assertEquals(new Reference(PageKeynames::class), $listener->getArgument('$pageKeynames'));
    self::assertEquals(new Reference(DomainsManagement::class), $listener->getArgument('$domainsManagement'));
    self::assertFalse($listener->hasTag('kernel.reset'), 'No state.');

    $compiled = $this->compiledContainer();
    $keynamesService = $compiled->get(PageKeynames::class);
    self::assertSame($keynamesService, self::property($compiled->get(PageDuplicateListener::class), 'pageKeynames'));
    self::assertSame($keynamesService, self::property($compiled->get(PageDomainReassignListener::class), 'pageKeynames'));
  }

  /**
   * The modules "page" and "config/config" of 3.1 (keys and routes kept, the roles too), added to admin-bundle when it
   * is enabled; "config/tracking" is removed.
   */
  public function testTheModulesAreAddedToTheAdmin(): void
  {
    $container = new ContainerBuilder();
    new AustralWebsiteExtension()->prepend($container);
    self::assertSame([], $container->getExtensionConfig('austral_admin'), 'Without admin-bundle: nothing.');

    $container->registerExtension(new AustralAdminExtension());
    new AustralWebsiteExtension()->prepend($container);
    $modules = $container->getExtensionConfig('austral_admin')[0]['modules'] ?? null;

    self::assertIsArray($modules);
    self::assertSame(PageAdmin::class, $modules['page']['class']);
    self::assertSame('austral.entity_manager.page', $modules['page']['entity_manager']);
    self::assertSame('pages-manage', $modules['page']['route']);
    self::assertSame(ConfigAdmin::class, $modules['config']['children']['config']['class']);
    self::assertSame('austral.entity_manager.config', $modules['config']['children']['config']['entity_manager']);
    self::assertSame('config', $modules['config']['children']['config']['route']);
    self::assertArrayNotHasKey('tracking', $modules['config']['children']);
    // The module "config_social/social_network" of social-network-bundle 3.1, same route (so same roles)
    $socialNetwork = $modules['config']['children']['social_network'] ?? null;
    self::assertIsArray($socialNetwork);
    self::assertSame(SocialNetworkAdmin::class, $socialNetwork['class']);
    self::assertSame('austral.entity_manager.social_network', $socialNetwork['entity_manager']);
    self::assertSame('social-network', $socialNetwork['route']);
    self::assertSame('male_c', $socialNetwork['translate']);
    self::assertTrue($socialNetwork['sortable']);
  }

  public function testTheInterfacesAreResolvedToTheEntitiesOfTheApplication(): void
  {
    $definition = $this->compiledContainer()->getDefinition(self::RESOLVE_TARGET_ENTITY);

    self::assertEqualsCanonicalizing([
      ['addResolveTargetEntity', [ConfigInterface::class, Config::class, []]],
      ['addResolveTargetEntity', [ConfigTranslateInterface::class, ConfigTranslate::class, []]],
      ['addResolveTargetEntity', [ConfigValueByDomainInterface::class, ConfigValueByDomain::class, []]],
      ['addResolveTargetEntity', [PageInterface::class, Page::class, []]],
      ['addResolveTargetEntity', [PageTranslateInterface::class, PageTranslate::class, []]],
      ['addResolveTargetEntity', [SocialNetworkInterface::class, SocialNetwork::class, []]],
      ['addResolveTargetEntity', [SocialNetworkTranslateInterface::class, SocialNetworkTranslate::class, []]],
    ], $definition->getMethodCalls());
    self::assertSame(
      [Events::loadClassMetadata, Events::onClassMetadataNotFound],
      array_column($definition->getTag('doctrine.event_listener'), 'event')
    );
  }

  /**
   * A handler of the application (WebsiteHandlerInterface, autoconfigured) is in the locator of the handlers by the
   * attribute "alias" of its tag and by its id, and is reset between two requests.
   */
  public function testTheHandlersOfTheApplication(): void
  {
    $container = self::loadExtension();
    self::registerShopHandler($container, ['alias' => ShopHandler::ALIAS]);
    $this->compile($container, true);

    $locator = $container->get(HandlerLocator::class);
    self::assertInstanceOf(HandlerLocator::class, $locator);
    self::assertInstanceOf(ShopHandler::class, $locator->get(ShopHandler::ALIAS));
    self::assertInstanceOf(ShopHandler::class, $locator->get(ShopHandler::class));
    self::assertSame($locator->get(ShopHandler::ALIAS), $locator->get(ShopHandler::class), 'One shared service.');
    self::assertInstanceOf(WebsiteHandler::class, $locator->get());
    self::assertNotInstanceOf(ShopHandler::class, $locator->get(), 'The default handler.');
    self::assertInstanceOf(WebsiteHandler::class, $locator->get('unknown'));

    $definition = $container->getDefinition(ShopHandler::class);
    self::assertContains(['method' => 'reset'], $definition->getTag('kernel.reset'), 'The autoconfiguration resets the handlers.');
    self::assertTrue($definition->hasTag(WebsiteHandlerInterface::TAG));
  }

  public function testTheDefaultHandlerOfTheApplication(): void
  {
    $container = self::loadExtension([['handler' => ShopHandler::class]]);
    self::registerShopHandler($container);
    $this->compile($container, true);

    $locator = $container->get(HandlerLocator::class);
    self::assertInstanceOf(HandlerLocator::class, $locator);
    self::assertInstanceOf(ShopHandler::class, $locator->get());
    self::assertInstanceOf(ShopHandler::class, $container->get(WebsiteHandlerPass::DEFAULT_HANDLER_ALIAS));
  }

  public function testTheDefaultHandlerMustBeAService(): void
  {
    $container = self::loadExtension([['handler' => 'app.unknown_handler']]);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('app.unknown_handler');
    $container->compile();
  }

  /**
   * The argument $environment of http-bundle (a string) cannot be autowired: the pass gives kernel.environment to an
   * autowired handler.
   */
  public function testTheEnvironmentIsGivenToAnAutowiredHandler(): void
  {
    $container = self::loadExtension();
    $container->register(ShopHandler::class, ShopHandler::class)->setAutowired(true)->addTag(WebsiteHandlerInterface::TAG);
    $container->register('app.explicit_handler', ShopHandler::class)->setAutowired(true)->setArgument('$environment', 'prod')->addTag(WebsiteHandlerInterface::TAG);

    new WebsiteHandlerPass()->process($container);

    self::assertSame('%kernel.environment%', $container->getDefinition(ShopHandler::class)->getArgument('$environment'));
    self::assertSame('prod', $container->getDefinition('app.explicit_handler')->getArgument('$environment'));
  }

  /**
   * The optional services (a logger, a clock, the AuthorizationChecker of the security) are given when the
   * application has them; the link resolver of seo-bundle is always given (required).
   */
  public function testTheOptionalServices(): void
  {
    $container = self::loadExtension();
    $container->setDefinition('clock', new Definition(FrozenClock::class)->setSynthetic(true)->setPublic(true));
    $this->compile($container, true);
    $clock = new FrozenClock(new \DateTimeImmutable('2026-01-01'));
    $container->set('clock', $clock);

    self::assertSame($clock, self::property($container->get(ConfigVariableReplacer::class), 'clock'));
    self::assertSame($container->get(LinkResolverInterface::class), self::property($container->get(ConfigVariable::class), 'linkResolver'));
    self::assertInstanceOf(LoggerInterface::class, self::property($container->get(ErrorPageListener::class), 'logger'));
    self::assertInstanceOf(LoggerInterface::class, self::property($container->get(ConfigVariable::class), 'logger'));
    self::assertInstanceOf(LoggerInterface::class, self::property($container->get(ConfigVariableReplacer::class), 'logger'));
    self::assertSame($container->get(self::AUTHORIZATION_CHECKER), self::property($container->get(WebsiteHandler::class), 'authorizationChecker'));
  }

  /**
   * "@?logger", "@?clock", "@?security.authorization_checker": the services can be created without them.
   */
  public function testTheServicesCanBeCreatedWithoutTheOptionalServices(): void
  {
    $container = $this->compiledContainer(withLogger: false, withSecurity: false);

    self::assertNull(self::property($container->get(ConfigVariableReplacer::class), 'clock'));
    self::assertNull(self::property($container->get(ErrorPageListener::class), 'logger'));
    self::assertNull(self::property($container->get(ConfigVariable::class), 'logger'));
    self::assertNull(self::property($container->get(ConfigVariableReplacer::class), 'logger'));
    self::assertNull(self::property($container->get(WebsiteHandler::class), 'authorizationChecker'));
    self::assertInstanceOf(LinkResolverInterface::class, self::property($container->get(ConfigVariable::class), 'linkResolver'));
  }

  /**
   * The link resolver of seo-bundle is required by the variables of the website (internal links).
   */
  public function testTheLinkResolverIsRequired(): void
  {
    $container = self::loadExtension();
    $container->removeDefinition(LinkResolverInterface::class);

    $this->expectException(ServiceNotFoundException::class);
    $this->expectExceptionMessage(LinkResolverInterface::class);
    $container->compile();
  }

  /**
   * Every handler of the locator is reset between two requests: WebsiteHandlerPass tags kernel.reset a handler tagged
   * austral_website.handler without autoconfiguration and the default handler declared without tag, never twice.
   */
  public function testThePassTagsTheHandlersKernelReset(): void
  {
    $container = self::loadExtension([['handler' => 'app.default_handler']]);
    $container->register('app.default_handler', ShopHandler::class);
    $container->register('app.tagged_handler', ShopHandler::class)->addTag(WebsiteHandlerInterface::TAG, ['alias' => 'tagged']);
    $container->register('app.reset_handler', ShopHandler::class)
      ->addTag(WebsiteHandlerInterface::TAG)
      ->addTag(WebsiteHandlerPass::TAG_KERNEL_RESET, ['method' => 'reset']);

    new WebsiteHandlerPass()->process($container);

    foreach (['app.default_handler', 'app.tagged_handler', 'app.reset_handler', WebsiteHandler::class] as $id)
    {
      self::assertSame([['method' => 'reset']], $container->getDefinition($id)->getTag(WebsiteHandlerPass::TAG_KERNEL_RESET), $id);
    }
    self::assertSame('app.default_handler', (string) $container->getAlias(WebsiteHandlerPass::DEFAULT_HANDLER_ALIAS));
  }

  public function testTheXmlNamespace(): void
  {
    self::assertSame('https://austral.dev/schema/dic/austral_website', new AustralWebsiteExtension()->getNamespace());
  }

  /**
   * @return list<class-string>
   */
  private static function bundleServices(bool $withAdmin, bool $withGraphicItems = false): array
  {
    $services = [
      WebsiteConfiguration::class,
      PageEntityManager::class,
      ConfigEntityManager::class,
      PageDomainIds::class,
      PageKeynames::class,
      PageParentResolver::class,
      ConfigKeynames::class,
      ConfigVariable::class,
      ConfigVariableReplacer::class,
      WebsiteHandler::class,
      HandlerLocator::class,
      TemplateParameters::class,
      WebsiteRequestProcessor::class,
      WebsiteHttpEventSubscriber::class,
      ConfigVariableResponseListener::class,
      ErrorPageRenderer::class,
      ErrorPageListener::class,
      WebsiteController::class,
      TreePageParentListener::class,
      PageDomainReassignListener::class,
      PageDeleteListener::class,
      PageDuplicateListener::class,
      ConfigDuplicateListener::class,
      SocialNetworkEntityManager::class,
      SocialNetworks::class,
      WebsiteExtension::class,
      WebsiteRuntime::class,
    ];
    if ($withAdmin)
    {
      array_push($services, PageAdmin::class, HeroBannerFields::class, ConfigAdmin::class, DashboardListener::class, TemplateFormListener::class, WysiwygVariablesListener::class, PageLinkSelectorProvider::class, SocialNetworkAdmin::class, PageSortListener::class, PageHasChildrenListener::class, PageBranchDeleteListener::class);
    }
    if ($withAdmin && $withGraphicItems)
    {
      $services[] = GraphicItemPicto::class;
    }

    return $services;
  }

  private static function property(?object $object, string $name): mixed
  {
    self::assertNotNull($object);

    return new \ReflectionProperty($object, $name)->getValue($object);
  }

  /**
   * registerShopHandler
   * A handler of the application, autoconfigured, with its dependencies by its constructor.
   *
   * @param ContainerBuilder      $container
   * @param array<string, string> $tag       attributes of its tag austral_website.handler, none: no tag of its own
   *
   * @return void
   */
  private static function registerShopHandler(ContainerBuilder $container, array $tag = []): void
  {
    $definition = $container->register(ShopHandler::class, ShopHandler::class)
      ->setAutoconfigured(true)
      ->setPublic(true)
      ->setArguments([
        '$dispatcher' => new Reference('event_dispatcher'),
        '$translator' => new Reference('translator'),
        '$router' => new Reference('router'),
        '$requestStack' => new Reference('request_stack'),
        '$environment' => '%kernel.environment%',
        '$debug' => new Reference('austral.tools.debug'),
        '$authorizationChecker' => new Reference(self::AUTHORIZATION_CHECKER),
        '$websiteConfiguration' => new Reference(WebsiteConfiguration::class),
        '$configVariable' => new Reference(ConfigVariable::class),
      ]);
    if ([] !== $tag)
    {
      $definition->addTag(WebsiteHandlerInterface::TAG, $tag);
    }
  }

  /**
   * The services that the bundle needs from the application and the other bundles are added as minimal definitions,
   * set after the compilation.
   *
   * @param list<array<string, mixed>> $configs
   * @param bool                       $withSecurity     Whether the application has the security (AuthorizationChecker)
   * @param bool                       $withGraphicItems Whether graphic-items-bundle is enabled
   */
  private static function loadExtension(array $configs = [], bool $withAdmin = false, bool $withLogger = true, bool $withSecurity = true, bool $withGraphicItems = false): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $bundles = $withAdmin ? ['AustralAdminBundle' => self::ADMIN_BUNDLE] : [];
    if ($withGraphicItems)
    {
      $bundles['AustralGraphicItemsBundle'] = self::GRAPHIC_ITEMS_BUNDLE;
    }
    $container->setParameter('kernel.bundles', $bundles);
    $container->setParameter('kernel.default_locale', 'en');
    $container->setParameter('kernel.environment', 'test');
    $container->setDefinition('event_dispatcher', new Definition(EventDispatcher::class));
    $container->setDefinition('request_stack', new Definition(RequestStack::class));
    $container->setDefinition('austral.tools.debug', new Definition(Debug::class));
    $syntheticServices = self::SYNTHETIC_SERVICES;
    if ($withSecurity)
    {
      $syntheticServices[self::AUTHORIZATION_CHECKER] = AuthorizationCheckerInterface::class;
    }
    if ($withAdmin)
    {
      $syntheticServices += self::ADMIN_SERVICES;
    }
    foreach ($syntheticServices as $id => $class)
    {
      $container->setDefinition($id, new Definition($class)->setSynthetic(true)->setPublic(true));
    }
    if ($withLogger)
    {
      $container->setDefinition('logger', new Definition(NullLogger::class));
    }
    // Public: kept after the compilation, to read what the compiler pass of the bundle added
    $container->setDefinition(self::RESOLVE_TARGET_ENTITY, new Definition(ResolveTargetEntityListener::class)->setPublic(true));

    new AustralWebsiteBundle()->build($container);
    new AustralWebsiteExtension()->load($configs, $container);
    // Set by the application (parameters.yaml points to App\Entity\Austral\WebsiteBundle\...)
    $container->setParameter('austral.entity.page.class', Page::class);
    $container->setParameter('austral.entity.page_translate.class', PageTranslate::class);
    $container->setParameter('austral.entity.config.class', Config::class);
    $container->setParameter('austral.entity.config_translate.class', ConfigTranslate::class);
    $container->setParameter('austral.entity.config_value_by_domain.class', ConfigValueByDomain::class);
    $container->setParameter('austral.entity.social_network.class', SocialNetwork::class);
    $container->setParameter('austral.entity.social_network_translate.class', SocialNetworkTranslate::class);

    return $container;
  }

  /**
   * @param list<array<string, mixed>> $configs
   */
  private function compiledContainer(array $configs = [], bool $withAdmin = false, bool $publicServices = true, bool $withLogger = true, bool $withSecurity = true, bool $withGraphicItems = false): ContainerBuilder
  {
    $container = self::loadExtension($configs, $withAdmin, $withLogger, $withSecurity, $withGraphicItems);
    $this->compile($container, $publicServices);

    return $container;
  }

  /**
   * Compiles the container and sets the services of the application and of the other bundles: only stored by the
   * services of the bundle, no real instance is needed. $publicServices: the services of the bundle are made public
   * (kept by the compilation, read by the test).
   */
  private function compile(ContainerBuilder $container, bool $publicServices = false): void
  {
    if ($publicServices)
    {
      foreach ($container->getDefinitions() as $id => $definition)
      {
        if (str_starts_with($id, 'Austral\\'))
        {
          $definition->setPublic(true);
        }
      }
    }
    $container->compile();
    foreach ([...self::SYNTHETIC_SERVICES, self::AUTHORIZATION_CHECKER => AuthorizationCheckerInterface::class, ...self::ADMIN_SERVICES] as $id => $class)
    {
      if (!$container->has($id) || $container->initialized($id))
      {
        continue;
      }
      $container->set($id, interface_exists($class) ? $this->createStub($class) : new \ReflectionClass($class)->newInstanceWithoutConstructor());
    }
  }
}
