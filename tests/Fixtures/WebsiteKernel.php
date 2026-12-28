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

namespace Austral\WebsiteBundle\Tests\Fixtures;

use Austral\AdminBundle\AustralAdminBundle;
use Austral\CacheBundle\AustralCacheBundle;
use Austral\ContentBlockBundle\AustralContentBlockBundle;
use Austral\DesignBundle\AustralDesignBundle;
use Austral\DomainBundle\AustralDomainBundle;
use Austral\EntityBundle\AustralEntityBundle;
use Austral\EntityFileBundle\AustralEntityFileBundle;
use Austral\EntityTranslateBundle\AustralEntityTranslateBundle;
use Austral\FilterBundle\AustralFilterBundle;
use Austral\FormBundle\AustralFormBundle;
use Austral\HttpBundle\AustralHttpBundle;
use Austral\ListBundle\AustralListBundle;
use Austral\SecurityBundle\AustralSecurityBundle;
use Austral\SecurityBundle\Entity\Interfaces\GroupInterface;
use Austral\SecurityBundle\Entity\Interfaces\RoleInterface;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\SeoBundle\AustralSeoBundle;
use Austral\ToolsBundle\AustralToolsBundle;
use Austral\TrashBundle\AustralTrashBundle;
use Austral\WebsiteBundle\AustralWebsiteBundle;
use Austral\WebsiteBundle\Config\ConfigVariable;
use Austral\WebsiteBundle\Configuration\WebsiteConfiguration;
use Austral\WebsiteBundle\Controller\WebsiteController;
use Austral\WebsiteBundle\Event\WebsiteHttpEvent;
use Austral\WebsiteBundle\Handler\WebsiteHandlerInterface;
use Austral\WebsiteBundle\Request\WebsiteRequestProcessor;
use Austral\WebsiteBundle\Tests\Fixtures\Admin\Entity\Group;
use Austral\WebsiteBundle\Tests\Fixtures\Admin\Entity\Role;
use Austral\WebsiteBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Config;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\ConfigTranslate;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\ConfigValueByDomain;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Domain;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\JsonLdMapping;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\JsonLdMappingObject;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\JsonLdMappingTranslate;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\PageTranslate;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Password;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\PasswordList;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Redirection;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\SocialNetwork;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\SocialNetworkTranslate;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\WebsiteBundle\Tests\Fixtures\Handler\ShopHandler;
use Austral\WebsiteBundle\Tests\Fixtures\Handler\TestWebsiteHandler;
use Austral\WebsiteBundle\Tests\Fixtures\Trash\TrashItem;
use Composer\InstalledVersions;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\UX\TwigComponent\TwigComponentBundle;

/**
 * Application of the functional tests: the website on SQLite with seo-bundle, domain-bundle and http-bundle, the
 * handler of the application (TestWebsiteHandler, autoconfigured) and a second handler (ShopHandler, "_handler: shop"),
 * a front firewall with an editor (role ROLE_ADMIN_ACCESS, the default draft_role) and a login page (/login, the
 * entry point of the protected URLs without password); with $withAdmin, admin-bundle and content-block-bundle too (the
 * bridge of the admin). The absolute redirections of seo-bundle may go to www.partner.test only
 * (austral_seo.redirection.allowed_domains).
 *
 * The routes of the application come before the routes of the website, as in an application: a step of a page
 * (/{slug}/etape, _austral_page), a route of the website served by the handler "shop" (/_shop), an error of the
 * application (/_boom), a JSON response and a redirection of the website (/_json, /_go).
 */
final class WebsiteKernel extends Kernel
{
  use MicroKernelTrait;

  /**
   * Editor of the front firewall: sees the drafts (ROLE_ADMIN_ACCESS).
   */
  public const string EDITOR = 'editor';

  /**
   * Name of the front firewall.
   */
  public const string FIREWALL = 'main';

  /**
   * User of the front firewall with the role of the protection of seo-bundle.
   */
  public const string MEMBER = 'member';

  /**
   * Role of the protection of seo-bundle (default of austral_seo.protection.role).
   */
  public const string ROLE_PROTECTION = 'ROLE_SEO_PROTECTED_ACCESS';

  /**
   * Login page of the front firewall.
   */
  public const string LOGIN_PATH = '/login';

  /**
   * Host allowed as destination of an absolute redirection of seo-bundle.
   */
  public const string ALLOWED_REDIRECTION_HOST = 'www.partner.test';

  /**
   * WebsiteKernel constructor
   *
   * @param string               $environment
   * @param bool                 $debug
   * @param bool                 $withAdmin    admin-bundle and content-block-bundle enabled
   * @param array<string, mixed> $adminModules Configuration of the modules of admin-bundle (austral_admin.modules)
   *                                           merged with the ones of the bundles, e.g. an action disabled
   * @param bool                 $withCache    cache of cache-bundle and of the content blocks enabled
   * @param bool                 $withTrash    trash-bundle enabled (the pages and the social networks have a trash)
   */
  public function __construct(string $environment, bool $debug, private readonly bool $withAdmin = false, private readonly array $adminModules = [], private readonly bool $withCache = false, private readonly bool $withTrash = false)
  {
    parent::__construct($environment, $debug);
  }

  /**
   * {@inheritDoc}
   */
  public function registerBundles(): iterable
  {
    yield new FrameworkBundle();
    yield new SecurityBundle();
    yield new TwigBundle();
    yield new TwigComponentBundle();
    yield new DoctrineBundle();
    yield new AustralToolsBundle();
    yield new AustralEntityBundle();
    yield new AustralEntityTranslateBundle();
    yield new AustralEntityFileBundle();
    yield new AustralHttpBundle();
    yield new AustralCacheBundle();
    yield new AustralSeoBundle();
    yield new AustralDomainBundle();
    if ($this->withAdmin)
    {
      yield new AustralFormBundle();
      yield new AustralListBundle();
      yield new AustralFilterBundle();
      yield new AustralSecurityBundle();
      yield new AustralDesignBundle();
      yield new AustralAdminBundle();
      yield new AustralContentBlockBundle();
    }
    if ($this->withTrash)
    {
      yield new AustralTrashBundle();
    }
    yield new AustralWebsiteBundle();
  }

  /**
   * {@inheritDoc}
   */
  public function getProjectDir(): string
  {
    return \dirname(__DIR__, 2);
  }

  /**
   * {@inheritDoc}
   */
  public function getCacheDir(): string
  {
    // A configuration of the modules has its own container (and database)
    return sys_get_temp_dir().'/austral-website-tests/cache'.($this->withAdmin ? '-admin' : '').($this->withCache ? '-cached' : '').($this->withTrash ? '-trash' : '').([] !== $this->adminModules ? '-'.md5(serialize($this->adminModules)) : '');
  }

  /**
   * {@inheritDoc}
   */
  public function getLogDir(): string
  {
    return sys_get_temp_dir().'/austral-website-tests/logs';
  }

  /**
   * getDatabasePath
   *
   * @return string
   */
  public function getDatabasePath(): string
  {
    return $this->getCacheDir().'/test.sqlite';
  }

  /**
   * jsonResponse
   * Controller of /_json: a response of the website that is not HTML (its variables are never replaced).
   *
   * @return JsonResponse
   */
  public static function jsonResponse(): JsonResponse
  {
    return new JsonResponse(['site' => '%site%']);
  }

  /**
   * redirectResponse
   * Controller of /_go: a redirection of the website (its variables are never replaced).
   *
   * @return RedirectResponse
   */
  public static function redirectResponse(): RedirectResponse
  {
    return new RedirectResponse('/target?site=%site%', 302);
  }

  /**
   * build
   * symfony/form is only a dev dependency (pulled by the bundles of the admin) while symfony/twig-bundle may not see
   * it: the form services of TwigBundle are loaded before its ExtensionPass needs them (as in the tests of
   * email-bundle).
   *
   * {@inheritDoc}
   */
  protected function build(ContainerBuilder $container): void
  {
    $container->addCompilerPass(new class implements CompilerPassInterface {
      /**
       * {@inheritDoc}
       */
      public function process(ContainerBuilder $container): void
      {
        if (!$container->has('form.extension') || $container->has('twig.extension.form'))
        {
          return;
        }
        $configDir = \dirname(new \ReflectionClass(TwigBundle::class)->getFileName() ?: '').'/Resources/config';
        new PhpFileLoader($container, new FileLocator($configDir))->load('form.php');
      }
    }, PassConfig::TYPE_BEFORE_OPTIMIZATION, 20);
  }

  /**
   * {@inheritDoc}
   */
  protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
  {
    $loader->load(function (ContainerBuilder $container): void {
      // The entities of the application (parameters.yaml of the bundles points to App\Entity\...)
      $container->setParameter('austral.entity.page.class', Page::class);
      $container->setParameter('austral.entity.page_translate.class', PageTranslate::class);
      $container->setParameter('austral.entity.config.class', Config::class);
      $container->setParameter('austral.entity.config_translate.class', ConfigTranslate::class);
      $container->setParameter('austral.entity.config_value_by_domain.class', ConfigValueByDomain::class);
      $container->setParameter('austral.entity.social_network.class', SocialNetwork::class);
      $container->setParameter('austral.entity.social_network_translate.class', SocialNetworkTranslate::class);
      $container->setParameter('austral.entity.domain.class', Domain::class);
      $container->setParameter('austral.entity.url_parameter.class', UrlParameter::class);
      $container->setParameter('austral.entity.redirection.class', Redirection::class);
      $container->setParameter('austral.entity.password_list.class', PasswordList::class);
      $container->setParameter('austral.entity.password.class', Password::class);
      $container->setParameter('austral.entity.json_ld_mapping.class', JsonLdMapping::class);
      $container->setParameter('austral.entity.json_ld_mapping_translate.class', JsonLdMappingTranslate::class);
      $container->setParameter('austral.entity.json_ld_mapping_object.class', JsonLdMappingObject::class);

      $container->loadFromExtension('framework', [
        'secret' => 'test',
        'test' => true,
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
        'csrf_protection' => true,
        'form' => true,
        'validation' => ['email_validation_mode' => 'html5'],
        'translator' => ['default_path' => '%kernel.project_dir%/translations', 'fallbacks' => ['en']],
        'default_locale' => 'en',
        'property_access' => true,
        'router' => ['utf8' => true],
        'assets' => true,
      ]);
      $container->loadFromExtension('twig', [
        'strict_variables' => true,
        'paths' => [__DIR__.'/templates' => 'WebsiteTest'],
      ]);
      $container->loadFromExtension('twig_component', ['anonymous_template_directory' => 'components/']);
      $mappings = [
        'Website' => ['type' => 'attribute', 'dir' => __DIR__.'/Entity', 'prefix' => 'Austral\WebsiteBundle\Tests\Fixtures\Entity', 'is_bundle' => false],
      ];
      $resolveTargetEntities = [];
      if ($this->withAdmin)
      {
        $mappings['Admin'] = ['type' => 'attribute', 'dir' => __DIR__.'/Admin/Entity', 'prefix' => 'Austral\WebsiteBundle\Tests\Fixtures\Admin\Entity', 'is_bundle' => false];
        $mappings['ContentBlock'] = ['type' => 'attribute', 'dir' => __DIR__.'/ContentBlock', 'prefix' => 'Austral\WebsiteBundle\Tests\Fixtures\ContentBlock', 'is_bundle' => false];
        $resolveTargetEntities = [UserInterface::class => User::class, RoleInterface::class => Role::class, GroupInterface::class => Group::class];
      }
      if ($this->withTrash)
      {
        $mappings['Trash'] = ['type' => 'attribute', 'dir' => __DIR__.'/Trash', 'prefix' => 'Austral\WebsiteBundle\Tests\Fixtures\Trash', 'is_bundle' => false];
        $container->loadFromExtension('austral_trash', ['entities' => ['item' => TrashItem::class]]);
      }
      $container->loadFromExtension('doctrine', [
        'dbal' => ['driver' => 'pdo_sqlite', 'path' => $this->getDatabasePath()],
        'orm' => self::nativeLazyObjects() + ['mappings' => $mappings] + ([] !== $resolveTargetEntities ? ['resolve_target_entities' => $resolveTargetEntities] : []),
      ]);
      $container->loadFromExtension('austral_http', ['env' => ['list' => ['prod', 'preprod']]]);
      $container->loadFromExtension('austral_cache', ['enabled' => $this->withCache]);
      $container->loadFromExtension('austral_domain', ['cache' => false]);
      $container->loadFromExtension('austral_seo', [
        'languages' => ['en'],
        'redirection' => ['allowed_domains' => [self::ALLOWED_REDIRECTION_HOST]],
      ]);
      $container->loadFromExtension('austral_website', [
        'handler' => TestWebsiteHandler::class,
        'page_areas' => ['hero' => ['label' => 'Hero banner', 'containers' => ['hero-banner'], 'max' => 1]],
        'templates' => [
          'default' => ['path' => '@WebsiteTest/page.html.twig'],
          'landing' => ['path' => '@WebsiteTest/page.html.twig'],
          'broken' => ['path' => '@WebsiteTest/broken.html.twig', 'isChoice' => false],
          'listing' => ['path' => '@WebsiteTest/listing.html.twig', 'isChoice' => false],
        ],
      ]);
      $this->configureSecurity($container);

      // The logs are kept (the errors of the rendering of the error pages are read by the tests)
      $container->register('logger', MemoryLogger::class)->setPublic(true);
      $container->register(RequestProbe::class, RequestProbe::class)
        ->addTag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'onRequest', 'priority' => -2048])
        ->addTag('kernel.event_listener', ['event' => 'kernel.controller', 'method' => 'onController', 'priority' => -1024]);

      // The handlers of the application: their dependencies by the constructor, their tags by the autoconfiguration
      foreach ([TestWebsiteHandler::class => [], ShopHandler::class => ['alias' => ShopHandler::ALIAS]] as $class => $alias)
      {
        $definition = $container->register($class, $class)
          ->setAutoconfigured(true)
          ->setArguments(self::handlerArguments());
        if ([] !== $alias)
        {
          $definition->addTag(WebsiteHandlerInterface::TAG, $alias);
        }
      }
    });
  }

  /**
   * {@inheritDoc}
   */
  protected function configureRoutes(RoutingConfigurator $routes): void
  {
    if ($this->withAdmin)
    {
      $routes->import('.', 'austral_admin');
    }
    $website = ['_austral_http_event' => WebsiteHttpEvent::class];
    $routes->add('test_page_step', '/{slug}/etape')
      ->controller(WebsiteController::class.'::page')
      ->defaults($website + [WebsiteRequestProcessor::ATTRIBUTE_PAGE => true, WebsiteRequestProcessor::ATTRIBUTE_HANDLER_METHOD => 'step']);
    $routes->add('test_shop', '/_shop')
      ->controller(WebsiteController::class.'::page')
      ->defaults($website + [WebsiteRequestProcessor::ATTRIBUTE_HANDLER => ShopHandler::ALIAS, WebsiteRequestProcessor::ATTRIBUTE_HANDLER_METHOD => 'listing']);
    $routes->add('test_shop_by_id', '/_shop-by-id')
      ->controller(WebsiteController::class.'::page')
      ->defaults($website + [WebsiteRequestProcessor::ATTRIBUTE_HANDLER => ShopHandler::class, WebsiteRequestProcessor::ATTRIBUTE_HANDLER_METHOD => 'listing']);
    $routes->add('test_boom', '/_boom')
      ->controller(WebsiteController::class.'::page')
      ->defaults($website + [WebsiteRequestProcessor::ATTRIBUTE_HANDLER_METHOD => 'boom']);
    $routes->add('test_json', '/_json')->controller([self::class, 'jsonResponse'])->defaults($website);
    $routes->add('test_go', '/_go')->controller([self::class, 'redirectResponse'])->defaults($website);
    // The routes of seo-bundle (form of the password of the protected URLs), before the route of the pages
    $routes->import('@AustralSeoBundle/config/routes.yaml');
    $routes->import(\dirname(__DIR__, 2).'/config/routes.yaml');
  }

  /**
   * configureSecurity
   * The front firewall (an editor in memory) and, with the admin, the firewall of the admin.
   *
   * @param ContainerBuilder $container
   *
   * @return void
   */
  private function configureSecurity(ContainerBuilder $container): void
  {
    $providers = [
      'test_users' => ['memory' => ['users' => [
        self::EDITOR => ['password' => self::EDITOR, 'roles' => ['ROLE_ADMIN_ACCESS']],
        self::MEMBER => ['password' => self::MEMBER, 'roles' => [self::ROLE_PROTECTION]],
      ]]],
    ];
    $firewalls = [];
    $accessControl = [];
    $passwordHashers = [InMemoryUser::class => 'plaintext'];
    if ($this->withAdmin)
    {
      $providers['austral_security_user'] = ['id' => 'austral.security.user_provider'];
      $passwordHashers[UserInterface::class] = 'plaintext';
      $firewalls['austral_admin'] = [
        'pattern' => '^%austral_admin.path%',
        'lazy' => true,
        'provider' => 'austral_security_user',
        'user_checker' => 'austral.security.user_checker',
        'form_login' => [
          'login_path' => 'austral_admin_security_login',
          'check_path' => 'austral_admin_security_login',
          'default_target_path' => 'austral_admin_index',
          'enable_csrf' => true,
        ],
        'logout' => ['path' => 'austral_admin_security_logout', 'target' => 'austral_admin_security_login'],
      ];
      $accessControl = [
        ['path' => '^%austral_admin.path%/(login|logout|password)', 'roles' => 'PUBLIC_ACCESS'],
        ['path' => '^%austral_admin.path%', 'roles' => 'ROLE_ADMIN_ACCESS'],
      ];
      $container->loadFromExtension('austral_security', [
        'entities' => ['user' => User::class, 'role' => Role::class, 'group' => Group::class],
      ]);
      $container->loadFromExtension('austral_admin', ['build' => __DIR__.'/build/entrypoints.json'] + ([] !== $this->adminModules ? ['modules' => $this->adminModules] : []));
      $container->loadFromExtension('austral_entity_file', ['private' => ['path' => sys_get_temp_dir().'/austral-website-tests/storage']]);
      $container->loadFromExtension('austral_content_block', [
        'cache' => ['enabled' => $this->withCache],
        'template_namespaces' => ['WebsiteTest'],
        'entities' => [
          'component' => ContentBlock\Component::class,
          'component_value' => ContentBlock\ComponentValue::class,
          'editor_component' => ContentBlock\EditorComponent::class,
          'editor_component_type' => ContentBlock\EditorComponentType::class,
          'library' => ContentBlock\Library::class,
          'library_translate' => ContentBlock\LibraryTranslate::class,
          'navigation' => ContentBlock\Navigation::class,
          'navigation_translate' => ContentBlock\NavigationTranslate::class,
        ],
      ]);
    }
    $firewalls[self::FIREWALL] = [
      'lazy' => true,
      'provider' => 'test_users',
      'form_login' => ['login_path' => self::LOGIN_PATH, 'check_path' => self::LOGIN_PATH],
    ];

    $container->loadFromExtension('security', [
      'role_hierarchy' => ['ROLE_ROOT' => ['ROLE_ADMIN_ACCESS', 'ROLE_USER_ACCESS']],
      'password_hashers' => $passwordHashers,
      'providers' => $providers,
      'firewalls' => $firewalls,
      'access_control' => $accessControl,
    ]);
  }

  /**
   * handlerArguments
   * The arguments of a handler of the application (the ones of WebsiteHandler).
   *
   * @return array<string, mixed>
   */
  private static function handlerArguments(): array
  {
    return [
      '$dispatcher' => new Reference('event_dispatcher'),
      '$translator' => new Reference('translator'),
      '$router' => new Reference('router'),
      '$requestStack' => new Reference('request_stack'),
      '$environment' => '%kernel.environment%',
      '$debug' => new Reference('austral.tools.debug'),
      '$authorizationChecker' => new Reference('security.authorization_checker'),
      '$websiteConfiguration' => new Reference(WebsiteConfiguration::class),
      '$configVariable' => new Reference(ConfigVariable::class),
    ];
  }

  /**
   * Native lazy objects: an option of DoctrineBundle 2.x, always on (option deprecated) from 3.1.
   *
   * @return array<string, bool>
   */
  private static function nativeLazyObjects(): array
  {
    $version = InstalledVersions::getVersion('doctrine/doctrine-bundle') ?? '0';

    return version_compare($version, '3.1', '>=') ? [] : ['enable_native_lazy_objects' => true];
  }
}
