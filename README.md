# Austral Website

[![Version](https://img.shields.io/packagist/v/austral/website-bundle?label=version)](https://packagist.org/packages/austral/website-bundle)
[![CI](https://github.com/austral-project/website-bundle/actions/workflows/ci.yml/badge.svg?branch=4.x)](https://github.com/austral-project/website-bundle/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/austral/website-bundle/php?version=4.x-dev)](https://packagist.org/packages/austral/website-bundle)
[![Symfony](https://img.shields.io/badge/symfony-7.4-black)](https://symfony.com/releases/7.4)
[![License](https://img.shields.io/github/license/austral-project/website-bundle)](LICENSE)

The pages, the variables and the requests of the website of an Austral project.

> This bundle is part of [Austral](https://github.com/austral-project), a modular back office and CMS for Symfony.

## Requirements

- PHP 8.4 or higher
- Symfony 7.4
- Doctrine ORM 3
- [austral/content-block-bundle](https://github.com/austral-project/content-block-bundle),
  [austral/domain-bundle](https://github.com/austral-project/domain-bundle),
  [austral/entity-bundle](https://github.com/austral-project/entity-bundle),
  [austral/entity-file-bundle](https://github.com/austral-project/entity-file-bundle),
  [austral/entity-translate-bundle](https://github.com/austral-project/entity-translate-bundle),
  [austral/http-bundle](https://github.com/austral-project/http-bundle),
  [austral/seo-bundle](https://github.com/austral-project/seo-bundle) and
  [austral/tools-bundle](https://github.com/austral-project/tools-bundle) 4.x, `austral/contracts` 4.x
- [austral/admin-bundle](https://github.com/austral-project/admin-bundle) and
  [austral/form-bundle](https://github.com/austral-project/form-bundle) 4.x, installed by content-block-bundle, which
  requires them
- `gedmo/doctrine-extensions` 3 (position of the pages)

domain-bundle and seo-bundle are required: the domains give the sites, seo-bundle gives the URLs, the redirections,
the SEO and the protection of the pages.

`symfony/polyfill-intl-messageformatter` is installed too: the lists of the admin work without the `intl` extension of
PHP.

Optional: [austral/graphic-items-bundle](https://github.com/austral-project/graphic-items-bundle) 4 (picto of its
library for the social networks, in their admin).

## Installation

```bash
composer require austral/website-bundle
```

The Flex recipe registers the bundle, creates `config/packages/austral_website.yaml`, the entities of the application
(`src/Entity/Austral/WebsiteBundle/`) and an example handler (`src/Handler/WebsiteHandler.php`).

If you do not use Symfony Flex, register the bundle in `config/bundles.php`:

```php
return [
    // ...
    Austral\WebsiteBundle\AustralWebsiteBundle::class => ['all' => true],
];
```

Then, without Flex, create the entities of the application in `src/Entity/Austral/WebsiteBundle/` (the classes of the
bundle are mapped superclasses): `Page` (table `austral_website_page`), `PageTranslate`
(`austral_website_page_translate`), `Config` (`austral_website_config`), `ConfigTranslate`
(`austral_website_config_translate`), `ConfigValueByDomain` (`austral_website_config_value_by_domain`), `SocialNetwork`
(`austral_social_network`) and `SocialNetworkTranslate` (`austral_social_network_translate`). `Page`, `Config` and
`SocialNetwork` give the class of their translations:

```php
namespace App\Entity\Austral\WebsiteBundle;

use Austral\ContentBlockBundle\Attribute\ContentBlockTarget;
use Austral\Contracts\Trash\TrashableInterface;
use Austral\WebsiteBundle\Entity\Page as BasePage;
use Austral\WebsiteBundle\Repository\PageRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'austral_website_page')]
#[ORM\Entity(repositoryClass: PageRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ContentBlockTarget(label: 'pages.names.pagesManage.singular', object: true, link: true, orderBy: 'position')]
class Page extends BasePage implements TrashableInterface
{
  public function getTranslateClassname(): string
  {
    return PageTranslate::class;
  }
}
```

`TrashableInterface` (on `Page` and `SocialNetwork`, optional) sends their deletions in the admin to the trash when
trash-bundle is installed; without it, it changes nothing.

Other classes are set with the parameters `austral.entity.page.class`, `austral.entity.page_translate.class`,
`austral.entity.config.class`, `austral.entity.config_translate.class`,
`austral.entity.config_value_by_domain.class`, `austral.entity.social_network.class` and
`austral.entity.social_network_translate.class`; the interfaces of the bundle are resolved to them.

The routes of the bundle are imported **at the end** of `config/routes.yaml`, after the routes of the application: the
route of the pages (`/{slug}`) takes the paths that no route before it took. The Flex recipe adds these lines at the
end of the file (configurator `add-lines`) and removes them with the bundle; without Flex, add them yourself. A route
added later to `config/routes.yaml` must stay above them.

```yaml
# config/routes.yaml
# ... the routes of the application first

austral_website:
    resource: '@AustralWebsiteBundle/config/routes.yaml'
```

> **Warning:** do not put this import in a file of `config/routes/`: Symfony loads these files before
> `config/routes.yaml`, so the route of the pages would hide the routes of the application declared there (the
> controllers with attributes of the default skeleton).

Update the database schema (`doctrine:migrations:diff`, then `doctrine:migrations:migrate`), then generate the URLs of
the pages with `php bin/console austral:seo:generate`. To upgrade from 3.1, read [UPGRADE-4.0](UPGRADE-4.0.md) first.

## Configuration

All the keys, with their default values:

```yaml
# config/packages/austral_website.yaml
austral_website:
    # Service id of the default handler of the website (a WebsiteHandlerInterface), public alias austral.website.handler
    handler: Austral\WebsiteBundle\Handler\WebsiteHandler

    # Role of the users who see the draft pages (private, not indexed); null: nobody
    draft_role: ROLE_ADMIN_ACCESS

    # Templates of the pages, by name (the column "template" of the pages, "default" when it is empty);
    # isChoice: offered in the admin
    templates:
        default: { isChoice: true, path: '@AustralWebsite/page/page.html.twig' }

    # Areas of content blocks of the pages, by name, before their content (area "master"); none by default
    page_areas: []
```

- `handler`: set the handler of your application (`App\Handler\WebsiteHandler` in the recipe). The service must exist:
  the container is not compiled otherwise.
- `templates`: `path` is a Twig template name, `isChoice` (default `true`) offers the template in the form of the
  pages. When the application does not give `default`, it is added with the empty template of the bundle
  (`@AustralWebsite/page/page.html.twig`): give your own.

```yaml
austral_website:
    handler: App\Handler\WebsiteHandler
    templates:
        default:  { path: 'front/page.html.twig' }
        landing:  { path: 'front/landing.html.twig' }
        search:   { isChoice: false, path: 'front/search.html.twig' }
```

- `page_areas`: each area has its own editor of blocks in the form of the pages, in a fieldset before the content. The
  bundle declares it in `austral_content_block.areas` for the class of the pages: do not declare it again. `label` is
  the title of the fieldset (a translation key of the domain `austral` or a text, the name of the area by default),
  `containers` the keynames of the containers accepted (every container by default), `max` their maximum number (no
  maximum by default), `auto` a container that the editor adds to each page and that cannot be removed or moved (one of
  `containers`). A name contains letters, digits, `_` and `-`, and is not `master`. See
  [Areas of the pages](#areas-of-the-pages).

```yaml
austral_website:
    page_areas:
        hero: { containers: ['hero-banner'], max: 1, auto: hero-banner }
        sidebar: { label: 'Sidebar' }
```

The label of a template in the admin is the translation key `choices.templates.<name>` of the domain `austral`.

The upload rule of the image of the pages is merged by entity-file-bundle: `page_image`, 10 MB at most, JPEG, PNG, GIF
or SVG. Change it in `austral_entity_file.uploads.page_image`.

## Usage

### Pages and templates

A `Page` is a tree of pages by domain, sorted by position, with the homepage at its root:

- a key (`keyname`) unique in its domain, a picto, a template (`EntityTemplateTrait`), a parent and its children;
- its translations (`PageTranslate`): name, H1 (`refH1`, the name without H1), summary, image (croppers `desktop`,
  `tablet`, `mobile`), alternative text and file name of the image, and the content blocks of the area `master`
  (content-block-bundle);
- one URL by domain and language (seo-bundle, `#[UrlParameterObject]`): its last segment is the name of the page,
  empty for the homepage;
- its domain (`#[DomainFilter(autoDomainId: true, forAllDomainEnabled: true)]` of domain-bundle): a domain, or all the
  domains (`for-all-domains`). A page without domain (`domain_id` `NULL`, saved by 3.1) belongs to the master domain;
- `entityExtends`: the classes of the objects listed by the page, see
  [Parent page of the objects](#parent-page-of-the-objects-entityextends).

With `#[ContentBlockTarget(link: true)]`, a page is the target of the internal links of content-block-bundle. In the
selector of the internal links of the admin, `Bridge\Admin\PageLinkSelectorProvider` gives one group by site (the
domains without the virtual ones, the master first; one group "Pages" without domain), its pages as a tree with their
URL, and a search on their name. The group of the master site replaces the flat list of content-block. The pages of
all the domains are in every site.

Any entity using `Austral\WebsiteBundle\Entity\Traits\EntityTemplateTrait` (column `template`) is rendered with the
template of its name, `default` when it has none.

The template of a page gets the variables `currentPage` (the object of the URL), `pageParent` (its parent page, see
below) and the variables added by the handler:

```twig
{# templates/front/page.html.twig #}
<!DOCTYPE html>
<html lang="{{ app.request.locale }}">
<head>
  <twig:Austral:SeoHead />
</head>
<body>
  <h1>{{ currentPage.refH1OrDefault }}</h1>
  {% if pageParent %}<a href="{{ austral_path(pageParent) }}">{{ pageParent }}</a>{% endif %}
  {{ austral_content_block(currentPage, 'master') }}
</body>
</html>
```

### Areas of the pages

An area of `austral_website.page_areas` is rendered where the template of the page calls it, e.g. a hero banner always
at the top, whatever the content of the page:

```twig
{{ austral_content_block(currentPage, 'hero') }}
{{ austral_content_block(currentPage, 'master') }}
```

An area without block renders nothing. As the content, its blocks are saved by language (`PageTranslate`). The
containers are components of content-block-bundle, with their fields, variants, styles and templates; the bundle gives
the one of the [hero banner](#hero-banner).

### Hero banner

The hero banner is an area of content blocks at the top of the page, limited to one container `hero-banner`:

```yaml
# config/packages/austral_website.yaml
austral_website:
    page_areas:
        hero: { containers: [hero-banner], max: 1, auto: hero-banner }
```

An area that accepts `hero-banner` enables the container: its template, its data, the style axis `media_position` and the
command that creates it. A container is an entity of content-block-bundle: create it once, in the default language of
the application (a container that exists is never changed, the command can be run at each deployment).

```bash
php bin/console austral:website:hero-banner
```

With `auto: hero-banner`, the editor of each page adds the banner first in the area, once the container exists: it is
saved with the page and cannot be removed or moved; to show the page without banner, disable the block.

The page keeps what presents it elsewhere, the banner only its own settings:

| | From the page | In the banner |
|---|---|---|
| H1 | `refH1`, the name without H1 | - |
| Text | its summary | `custom_text`: the field `text` instead (empty: no text) |
| Media | its image (variant `page-image`, the default) | variants `image`, `video`, `embed`, `none` |
| Other | - | `overtitle`, `subtitle`, `buttons` (3 at most), blocks of the category `text`, axes `align` and `media_position` (`full`, `left`, `right`, `top`, `bottom`) |

The data of the page are read at each render, out of the cache of the content blocks. In the form of a page, the H1 is
above the blocks of the banner. The fields, the axes and the accepted blocks are changed in the module "Editor
Component" of the admin.

A page can have no banner: its template then gives the H1.

```twig
{% set hero %}{{ austral_content_block(currentPage, 'hero') }}{% endset %}
{{ hero }}
{% if hero is empty %}<h1>{{ currentPage.refH1OrDefault }}</h1>{% endif %}
```

The template of the bundle is semantic HTML without style. Override it in
`templates/bundles/AustralWebsiteBundle/content-block/hero-banner/hero-banner.html.twig` (blocks `media`, `title`, `text`
and `buttons`).

In the form of a page, the H1 is in the fieldset of the first area that accepts `hero-banner`; the other ones are shown
as any area.

#### Hero banner of an entity of the application

An entity of the application with its own module of admin and its own URLs (e.g. the projects of a portfolio) has a
hero banner as the pages:

1. The entity implements `HeroBannerInterface`: the H1 (its name without H1), the summary and the image of the banner.
   When the blocks are saved by language, the banner reads the translation when it implements the interface, its
   master otherwise. The image is the field `image` of the master, a `FileInterface` of entity-file-bundle, with the
   croppers `desktop`, `tablet` and `mobile` as the image of the pages. The form edits its `refH1`.

```php
namespace App\Entity;

use Austral\Contracts\File\FileInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\WebsiteBundle\Entity\Interfaces\HeroBannerInterface;

class Project extends Entity implements HeroBannerInterface, FileInterface /* , ... */
{
  public function getRefH1OrDefault(): ?string
  {
    return $this->refH1 ?: $this->name;
  }

  // getSummary(), getImage(), getImageAlt()
}
```

2. Its area is declared in `austral_content_block.areas`, by the short classname of the entity, and accepts the container
   `hero-banner` (any area of any owner that accepts it enables the container):

```yaml
# config/packages/austral_content_block.yaml
austral_content_block:
    areas:
        Project:
            hero: { containers: [hero-banner], max: 1, auto: hero-banner }
```

3. Its admin adds the fieldset of the hero banner with `HeroBannerFields` (`fieldset.heroBanner`, or the label given):
   the H1, then the editor of the blocks of the area. Without area of the hero banner, nothing is added and the form
   gives the H1. The service is autowired: nothing to declare in `config/services.yaml`.

```php
use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockField;
use Austral\FormBundle\Field\TextField;
use Austral\WebsiteBundle\Bridge\Admin\HeroBannerFields;

class ProjectAdmin extends Admin
{
  public function __construct(private readonly HeroBannerFields $heroBannerFields)
  {
  }

  public function configureFormMapper(FormAdminEvent $event): void
  {
    $mapper = $event->getMapper();
    $general = $mapper->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(TextField::create('name'));
    if (null === $this->heroBannerFields->configure($mapper, $event->getObject()))
    {
      $general->add($this->heroBannerFields->refH1Field());
    }
    $mapper->addFieldset('contentBlock', 'fieldset.contentBlock')
      ->add(ContentBlockField::create());
  }
}
```

4. Its template renders the area: `{{ austral_content_block(project, 'hero') }}`.

The command `austral:website:hero-banner` gives the container a restriction `<Owner>:all` by area that accepts it
(parameter `austral_website.hero_areas`: the areas by short classname of their owner). A container that exists is never
changed: for an area added later, add its restriction in the module "Editor Component" of the admin.

### Handler

The handler prepares the variables of the template of a page. The default handler of the website is
`austral_website.handler` (public alias `austral.website.handler`); the handler of the application extends
`Austral\WebsiteBundle\Handler\WebsiteHandler` and is set in the configuration:

```php
namespace App\Handler;

use Austral\WebsiteBundle\Handler\WebsiteHandler as BaseWebsiteHandler;

class WebsiteHandler extends BaseWebsiteHandler
{
  // First step of every page
  protected function pageBefore(): void
  {
  }

  // Called for the pages whose object is an Article (short class name of the object)
  protected function initPageEntityArticle(): void
  {
    $this->templateParameters?->addParameters('related', []);
  }

  // After initPageEntity<Class>()
  protected function init(): void
  {
  }

  // Last step of every page
  protected function pageAfter(): void
  {
    if ('old-page' === $this->page?->getKeyname())
    {
      $this->setRedirectUrl('/new-page')->setRedirectStatus(302);
    }
  }
}
```

For a page, the method `page()` of the handler calls `pageBefore()`, `initPageEntity<short class name of the
object>()` when the handler has it, `init()`, then `pageAfter()`. The handler reads the object with `getPage()`, its
URL with `getUrlParameter()`, the template parameters with `getTemplateParameters()` and the variables of the website
with `getConfigVariable()`; `isGranted()` checks a role of the user (always `false` without SecurityBundle).

- **Redirection.** `setRedirectUrl()` and `setRedirectStatus()` (301 by default, http-bundle) end the request with a
  redirection, from any step of the handler.
- **Statuses.** `getStatusAccepted()` gives the statuses of the URLs the handler displays: published, and draft for
  the users with the role `austral_website.draft_role`. Override it to change the rule; another status is a 404.
- **Response.** `executeResponse(Response $response)` is called with the response of the main request, before the
  variables of the website are replaced. It is not called when the method of the handler was not executed (a
  protected URL that the visitor does not open).
- **Several handlers.** Every service implementing `WebsiteHandlerInterface` is a handler (autoconfiguration: tag
  `austral_website.handler`, `kernel.reset`). A route chooses one with its default `_handler`: the attribute `alias` of
  the tag, or the service id. An unknown name gives the default handler, without error.

  ```yaml
  # config/services.yaml
  services:
      App\Handler\ShopHandler:
          tags: [{ name: austral_website.handler, alias: shop }]
  ```

- **Dependencies.** The handler is a shared service: its dependencies come by its constructor, and the container is
  not injected. Add yours after the arguments of the parent. When the handler is autowired, `$environment` gets
  `%kernel.environment%` (autowiring cannot guess it).

  ```php
  use Austral\EntityFileBundle\File\Link\Generator as FileLinkGenerator;
  use Austral\SeoBundle\Routing\UrlGenerator;
  use Austral\ToolsBundle\Services\Debug;
  use Austral\WebsiteBundle\Config\ConfigVariable;
  use Austral\WebsiteBundle\Configuration\WebsiteConfiguration;
  use Symfony\Component\EventDispatcher\EventDispatcherInterface;
  use Symfony\Component\HttpFoundation\RequestStack;
  use Symfony\Component\Routing\RouterInterface;
  use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
  use Symfony\Contracts\Translation\TranslatorInterface;

  public function __construct(
    EventDispatcherInterface $dispatcher,
    TranslatorInterface $translator,
    RouterInterface $router,
    RequestStack $requestStack,
    string $environment,
    ?Debug $debug,
    ?AuthorizationCheckerInterface $authorizationChecker,
    WebsiteConfiguration $websiteConfiguration,
    ConfigVariable $configVariable,
    private readonly UrlGenerator $urlGenerator,
    private readonly FileLinkGenerator $fileLinkGenerator,
  ) {
    parent::__construct($dispatcher, $translator, $router, $requestStack, $environment, $debug, $authorizationChecker, $websiteConfiguration, $configVariable);
  }
  ```

- **State.** The page, the URL, the template parameters and the redirection of a request are forgotten by `reset()`
  (`kernel.reset`, and before each request of the website). A handler that keeps its own state overrides `reset()` and
  calls `parent::reset()`.

### A request of the website

The routes of the website have the default `_austral_http_event: Austral\WebsiteBundle\Event\WebsiteHttpEvent`: the
`HttpListener` of http-bundle dispatches the events `austral.event.http.website.*`. On the main request (never on a
sub-request), after the router and the firewall and before `kernel.controller`, `WebsiteRequestProcessor`:

1. **Domain.** Calls `DomainRedirectResolver` of domain-bundle: 301 to the master domain for an unknown host, 301 to
   the redirection of a domain (with the path when `redirectWithUri` is set), 404 for an unknown host on a site with
   several domains and no master domain.
2. **URL.** For a route with `_austral_page: true`, resolves the path of the attribute `slug` (empty for the homepage)
   in the current URL context (`UrlResolver::resolve()` of seo-bundle).
3. **Redirections of seo-bundle.** An active redirection of this path answers with its status code: `Location` is
   `/` followed by its internal destination, or its absolute URL. The destination is checked again: an internal path,
   or an absolute URL whose host is in `austral_seo.redirection.allowed_domains`; a 404 otherwise. A redirection 410
   shows the error page `error-410`.
4. **One page.** Without URL, a domain with `onePage` shows the homepage for every path; a 404 otherwise.
5. **Statuses.** A status that `getStatusAccepted()` refuses is a 404 (`unpublished` always). A draft shown to a user
   with the role `austral_website.draft_role` is sent with `Cache-Control: private` and `X-Robots-Tag: noindex`.
6. **Object.** The object of the URL is loaded with its translation in the language of the URL
   (`UrlResolver::resolveObject()`), a 404 without object. The URL is set on the request
   (`UrlResolver::setRequestUrlParameter()`, attribute `UrlResolver::REQUEST_ATTRIBUTE`) for the protection and the
   SEO of the page, before `kernel.controller`.
7. **Template and handler.** The handler of the route (`_handler`), the template of the object, `currentPage` and
   `pageParent`.
8. **Protection.** A protected URL that the visitor does not open stops here: the method of the handler is not called
   (nor `executeResponse()`), and the `ProtectionListener` of seo-bundle answers on `kernel.controller` (password form
   or access denied). The response of a protected URL stays `Cache-Control: private`, even when the handler makes it
   public.
9. **Handler.** The method of the route is called: `_handler_method`, `page` by default. A redirection asked by the
   handler ends the request.

The controller `WebsiteController` renders the template with its variables. On the response, the redirection asked by
the handler after the controller is sent, `executeResponse()` is called, and the variables of the website are replaced
in the HTML.

To see the drafts on the website, the user of the admin must be known by the firewall of the website: share the
security context of the two firewalls (see "Sharing the login with the website" in the README of admin-bundle).
Without it, a draft is a 404.

### Routes of the application

A route of the application served by the website keeps `_austral_http_event`; with `_austral_page: true`, the page of
its `slug` is resolved too, and `_handler_method` gives the method of the handler. Declare these routes before the
import of the routes of the bundle.

A step of a page (`/{slug}/step`):

```yaml
# config/routes.yaml
quiz_step:
    path:       /{slug}/step
    controller: Austral\WebsiteBundle\Controller\WebsiteController::page
    requirements:
        slug:   .+
    defaults:
        _austral_http_event:  Austral\WebsiteBundle\Event\WebsiteHttpEvent
        _austral_page:        true
        _handler_method:      step

# ... then the import of the routes of the bundle
```

```php
// App\Handler\WebsiteHandler
protected function step(): void
{
  $this->templateParameters?->setPath('front/quiz-step.html.twig')
    ->addParameters('step', $this->getRequest()?->query->getInt('n', 1));
}
```

The page of the `slug` is resolved as for `/{slug}` (redirections, statuses, protection); the template of the page is
set, and the handler changes it. No URL is created for the step: seo-bundle only knows the URL of the page.

A route without `_austral_page` (a search page, for example) is rendered with the template named as its
`_handler_method` in `austral_website.templates` (the `default` template otherwise), and calls this method of the
handler.

The routes of the bundle:

| Route | Path | Controller |
|-------|------|------------|
| `austral_website_homepage` | `/` | `WebsiteController::homepage` |
| `austral_website_page` | `/{slug}` (requirement `(?!_).+`) | `WebsiteController::page` |

The route of the pages takes every path that does not start with `_`: the paths of Symfony (`/_profiler`, `/_wdt`,
`/_fragment`, `/_error`) are never a page. An old address with a `_` (`/old_page`) can be redirected by seo-bundle.

They are the default routes `austral_seo.routes.homepage` and `austral_seo.routes.page` of seo-bundle.

### Error pages

Outside of the environment `dev`, on the main request of a route of the website:

- the page whose key is `error-<status code>`, else `error`, of the domain of the request or of all the domains, with
  a published URL that is not protected, is rendered as a page by the default handler (its template, `page()` of the
  handler, the variable `statusCode`);
- without such a page, a 500, and any error page that cannot be rendered, shows the fallback page
  `@AustralWebsite/error/error.html.twig`: standalone (no query, no layout of the site), CSS inline with the nonce of
  the Content Security Policy, English and French. Override it in
  `templates/bundles/AustralWebsiteBundle/error/error.html.twig` (variables `status_code`, `status_text`,
  `language`);
- a 404 (or another status code under 500) without error page is left to Symfony;
- the response keeps the status code and the headers of the exception, and is sent with `Cache-Control: private` and
  `X-Robots-Tag: noindex`;
- the security exceptions (`AccessDeniedException`, `AuthenticationException`, `LazyResponseException`,
  `LogoutException`), also when another exception wraps them (`getPrevious()`), are left to the firewall.

The exception answered by an error page is logged on the channel `austral_website`, as the `ErrorListener` of Symfony
would (it is not called any more): `error` for a 4xx, `critical` for a 5xx or an exception that is not an HTTP one. A
failure of the rendering of an error page is logged too.

### Variables of the website

The variables (`Config`, module "Configuration" of the admin) are written `%key%` in the pages and the content blocks
by the editors. They are replaced in the whole HTML of the pages of the website (main request of a route of the
website, error pages included), never in the admin or the other routes. A redirection, a file, a streamed response or a
response that is not HTML is not changed. The variables are loaded at their first use in a request (one query): a page
without `%` costs no query.

> **Warning:** `%key%` is replaced anywhere in the HTML response, and every variable can be written in any public page
> by an editor. A variable must never hold a secret (API key, password, token...) nor a personal data.

| Type | Variables | Value |
|------|-----------|-------|
| `text` | `%key%` | the text, its line breaks as `<br />` |
| `image` | `%key%` | the URL of the image |
| `image-text` | `%key.text%`, `%key.image%` | the text, the URL of the image |
| `file` | `%key%` | the URL of download of the file |
| `file-text` | `%key.text%`, `%key.file%` | the text, the URL of download |
| `checkbox` | `%key%` | `1` or an empty string |
| `internal-link` | `%key%` | the URL of the object linked |
| `function-name` | `%key%` | the value given by the application, see below |
| `all` | `%key.text%`, `%key.boolean%`, `%key.image%`, `%key.file%`, `%key.internal-link%` | the values above |

- **Domains.** With `withDomain`, a variable has values by domain (`ConfigValueByDomain`): the values of the current
  domain are used. A value left empty for a language domain (`isTranslate`) is the one of its site, in the translation of
  the current language; a checkbox saved for the domain keeps its own value. Without `withDomain`, the values of the
  translation of the current language.
- **Key.** It is unique, whatever the domain: the form refuses the key of another variable, and the copy of a variable
  gets a free key (`<key>-2`, `<key>-3`..., `Config\ConfigKeynames`). The database has no unique constraint.
- **Outside the pages.** `isExposed` (false by default) tells whether the value can be given outside the pages of the
  site. With api-bundle, the form has the field "Visible in the API", and the API gives only these variables. The copy of a variable is
  not exposed.
- **Copy.** The copy of a variable, and its translation created in another language in the admin, get the values by
  domain of their source, with their own images and files (`Listener\ConfigDuplicateListener`).
- **Internal link.** `<class or key of the object>:<id>` (`::` and `_` are read as separators too) is resolved by
  `LinkResolverInterface` of seo-bundle: the URL of the object when it is published, empty otherwise.
  `ROUTE_<route name>` gives the path of a route without parameter.
- **Texts.** The text of a variable is cleaned when it is written through Doctrine (`#[AustralEntitySanitize('html')]`
  of entity-bundle, on `prePersist` / `preUpdate`): it is not escaped again when it is read, only its line breaks
  become `<br />`. A text inserted without Doctrine (SQL, DBAL, fixtures) is not cleaned: save it through the admin or
  the entity manager.
- **Suffixes.** `%key_nl2br%` gives the value with its line breaks as `<br />`; `%key_span%` gives the value in
  `<span class='config-element element_<key>'>`; both can be combined (`%key_nl2br_span%`).
- **Date.** `%dateNow.year%`, `%dateNow.month%` and `%dateNow.day%` give the current date (`Y`, `m`, `d`).
- **Domain.** `%domain.name%` gives the name of the current domain, escaped; the host of the request without domain in
  the database.
- **Nested.** A variable written in the value of another one is replaced in it once.
- An unknown key is left as it is.

In PHP, `Austral\WebsiteBundle\Config\ConfigVariable` (public alias `austral.website.config_variable`) gives the
variables of the request:

```php
$configVariable->getValueVariableByKey('phone');   // the value, or null
$configVariable->getVariableByKey('phone');        // key, label, type of the value, value, object holding the value
$configVariable->getAllVariables();
$configVariable->addTextVariable('product.name', $product->getName());
```

`addTextVariable()` adds a text variable to the request (HTML escaped, then the line breaks as `<br />`); a variable of
the same key given by a `Config` wins. `ConfigVariableReplacer::replace($text)` replaces the variables in another text.

A variable of type `function-name` gets its value from a listener of
`austral.event.config.variable.function.<function name>` (`ConfigVariableFunctionEvent`), called at the first use of
the variables in a request. The value is put in the page as it is (HTML allowed, not escaped): escape what you give.

```php
use Austral\WebsiteBundle\Event\ConfigVariableFunctionEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(event: ConfigVariableFunctionEvent::EVENT_AUSTRAL_CONFIG_VARIABLE_FUNCTION_BASE.'.openingHours')]
public function openingHours(ConfigVariableFunctionEvent $event): void
{
  $event->setValue(htmlspecialchars($this->hours->today()));
}
```

### Parent page of the objects (`entityExtends`)

An object of the application (an article, a service...) can have its URL under the URL of a page: the page lists the
class of the object in `entityExtends` (classes separated by `,`, field of the root users in the admin), and the object
implements `WebsitePageParentInterface`:

```php
use Austral\EntityBundle\Entity\Entity;
use Austral\SeoBundle\Attribute\UrlParameterObject;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterAwareInterface;
use Austral\SeoBundle\Entity\Traits\TreePageParentTrait;
use Austral\SeoBundle\Entity\Traits\UrlParameterTrait;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\Entity\Interfaces\WebsitePageParentInterface;

#[UrlParameterObject(methodGenerateLastPath: 'getTitle', methodUrlName: 'getTitle')]
class Article extends Entity implements WebsitePageParentInterface, UrlParameterAwareInterface
{
  use TreePageParentTrait;
  use UrlParameterTrait;

  // Whether a page listing App\Entity\Article can be the parent of this article
  public function checkTreePageParent(PageInterface $page): bool
  {
    return true;
  }
}
```

When seo-bundle generates the URLs of the object and it has no parent in memory, it dispatches `TreePageParentEvent`:
website-bundle answers with the first page (by position) listing its class, in the domain of the URL context (its
pages, the pages of all the domains), accepted by `checkTreePageParent()`. `TreePageParentTrait` keeps the parent given.
The pages with `entityExtends` are loaded once, when the URLs are generated (when objects are written), never when an
object is read. On the website, the `pageParent` of the object shown is found the same way when it is not in memory.

### SEO, links and protection (seo-bundle)

The title, the description, the robots, the canonical URL, the `hreflang` and the social tags of a page are rendered by
`<twig:Austral:SeoHead />` of seo-bundle, the links by `austral_path(object)` and `austral_url(object)`. The sitemap,
`/robots.txt`, the redirections and the protection of the pages are served by seo-bundle. See its README.

### Social networks

The social networks of the site (the accounts of the site on Facebook, LinkedIn, X...) were given by
social-network-bundle in 3.1; they are now in website-bundle. A social network (`Entity\SocialNetwork`, table
`austral_social_network`) has a name, a key (`keyname`), a position, an active flag, a domain (one domain, or all the
domains) and two pictos: an uploaded image (`picto`, `pictoAlt`, `pictoReelname`; upload rule and square cropper
`social_network_picto`) and a picto of the library of graphic-items-bundle (`graphicItemIcon`, `<library>/<name>`). Its
URL is translated (`Entity\SocialNetworkTranslate`, table `austral_social_network_translate`).

`SocialNetwork\SocialNetworks` (public alias `austral.website.social_networks`) gives the social networks of a URL
context, of the current request by default (one query by context and request, `kernel.reset`):

- the active social networks of the domain of the context and of all the domains, by position;
- with their URL in the language of the context: a social network without URL in this language, or whose URL is not
  `http` or `https`, is left out;
- an unknown domain gives no social network, neither those of the master domain nor those of all the domains; without
  domain (single site), every active social network is given.

In the templates, `austral_social_networks()` (optional argument: a `UrlContext`) returns these social networks as
`SocialNetwork\SocialNetworkView`: `name`, `keyname`, `url`, `pictoAlt`, `graphicItemIcon` and `pictoUrl`
(`getPictoUrl()`: the URL of the uploaded picto by entity-file-bundle, generated only when it is read, `null` without
picto). A footer:

```twig
{% set socialNetworks = austral_social_networks() %}
{% if socialNetworks is not empty %}
  <ul class="social-networks">
    {% for socialNetwork in socialNetworks %}
      <li>
        <a href="{{ socialNetwork.url }}" target="_blank" rel="noopener noreferrer">
          {% if socialNetwork.pictoUrl is not null %}
            <img src="{{ socialNetwork.pictoUrl }}" alt="{{ socialNetwork.pictoAlt ?? '' }}">
          {% elseif socialNetwork.graphicItemIcon is not null %}
            {# component of graphic-items-bundle #}
            <twig:Austral:GraphicItem keyname="{{ socialNetwork.graphicItemIcon }}" size="sm"/>
          {% endif %}
          <span>{{ socialNetwork.name }}</span>
        </a>
      </li>
    {% endfor %}
  </ul>
{% endif %}
```

`{{ socialNetwork.url }}` is escaped by Twig, as every value: never add `|raw`. Only `http(s)` URLs are given, so a
`javascript:` URL saved in 3.1 is never written in a link.

`SocialNetworks` is also a `SiteVariableProviderInterface` of seo-bundle (tag `austral_seo.site_variable_provider`,
priority 0): it gives two variables of the site of a context.

- `site.sameAs`: the URLs above. seo-bundle reads the `@account` of `twitter:site` in them, and they are the `sameAs`
  of the `Organization` by default.
- `site.name`: the name of the domain of the site (the master domain on a single site). A virtual domain (the master
  domain created by domain-bundle when the database has none) or an unknown domain has no name: seo-bundle then uses
  the title suffix of the context. With domain-bundle, the name of the domain given by domain-bundle (priority 10)
  comes first.

The `Organization` of the homepage is set in the module "Structured data" of seo-bundle; see its README.
`getSocialProfileUrls()` and `getOrganizationName()` stay public.

### Copy of a page

When a page is copied (`austral.entity_manager.duplicate`, after the listener of domain-bundle that gives the copy its
domain): the copy into another domain gets the homepage of this domain as parent, and its key stays unique in its domain
(`<key>-2`, `<key>-3`..., `Page\PageKeynames`; a long key is shortened to the 128 characters of its column). The copy of a
homepage is not a homepage, one by site: it is a page under the homepage of its domain. A copy into every domain
(`for-all-domains`) is seen by every site: its key is compared to the keys of the pages of every site.

### Deletion of a page

A page that has sub-pages is not deleted: move or delete its sub-pages first. Nothing is changed:

- in the admin, a message says so, and the user goes back to the list (`409` and `{"status": "refused", "message": ...}`
  for an asynchronous request);
- `PageEntityManager::delete()`, and the `flush()` of a page removed from Doctrine, throw
  `Austral\WebsiteBundle\Exception\PageHasChildrenException` (`Listener\PageDeleteListener`).

To delete a branch, give all its pages to `PageEntityManager::deletes()`, in any order. The action "delete all" of the
admin (`austral_admin: { modules: { page: { truncate: true } } }`) deletes the sub-pages with their page.

With trash-bundle and a `Page` that implements `TrashableInterface`, nothing is deleted from the database in the admin: a
page goes to the trash with all its sub-pages, their URLs are unpublished, and they are restored together. "Delete all"
puts every page in the trash. Only the homepage of a site that has sub-pages is still refused, except by "delete all":
its branch is the whole site.

### Pages without site (domain-bundle)

In the page "Unattached elements" of domain-bundle (pages of a deleted domain, and pages without domain on a site with
several master domains), `Listener\PageDomainReassignListener` keeps a page and its sub-pages in the same site, as the
URLs of seo-bundle require:

- the list shows the roots of the branches only: a page whose parent is listed too goes with it;
- a page goes to its site with its sub-pages not attached to a domain;
- the reassignment is refused, and nothing is changed, when a page chosen is under a page of another site, or under a
  page not attached to a domain that is not chosen (attach the parent first); when one of its sub-pages attached to a
  domain is in another site; when a homepage goes to every domain (`for-all-domains`: choose a site); when the domain
  chosen already has a homepage and a homepage goes there, or two homepages go there;
- then, the domains changed (event `austral.domain.reassign.apply`), a key already used in the domain chosen, or twice
  in the pages that go there, is renamed `<key>-2`, `<key>-3`... as for a copy, and a message gives each key renamed.
  For `for-all-domains`, the keys of the pages of every site are read. The homepage of the domain is read without the
  pages moved (`PageRepository::retrieveHomepage($domainIds, $excludedIds)`), and so are the keys
  (`selectKeynamesLike($keyname, $domainIds, $excludedIds)`).

> **Known limitation:** the database has no unique constraint on the key of a page in its domain (`domain_id`,
> `keyname`): the key is checked by a query before the flush. Two copies or reattachments made at the same time by two
> users can give two pages of a domain the same key.

### Administration (admin-bundle)

The bridge `src/Bridge/Admin/` adds to admin-bundle:

| Module | Route | Content |
|--------|-------|---------|
| `page` | `pages-manage` | The tree of the pages of a domain (homepage, then the pages under it with their children; the pages of all the domains); the form of a page |
| `config/config` | `config` | The variables of the website (export CSV); the fields of the values follow the type; values by domain with `withDomain` |
| `config/social_network` | `config/social-network` | The social networks of a domain and of all the domains (variant by domain of domain-bundle), sortable: picto, name, active; the form of a social network |

- In the form of a page, a page that is not the homepage has a parent (the homepage of the domain by default); a page
  or one of its descendants cannot be its parent. The key, the picto and `entityExtends` are shown to the root users
  only; a page without key gets `<name>-<id>`, the name shortened to the length of the column. A domain has one homepage:
  another page cannot become the homepage. The SEO of the URLs is added by seo-bundle.
- With `<twig:Austral:QuickEdit/>` in the layout of the website, a user who can edit a page changes its name, its H1 and
  the SEO of its URL from the page itself (see "Quick edit from the website" in the README of admin-bundle). The path of
  the URL does not change with the name.
- The form of every object using `EntityTemplateTrait` gets the choice of its template (templates with `isChoice`).
- `HeroBannerFields` (private service, injected by its class name) adds the fieldset of the hero banner to the form of a
  page and to the forms of the application: see [Hero banner of an entity of the application](#hero-banner-of-an-entity-of-the-application).
- The dashboard gets the button "Create a page" for the users who can create a page (the choice of the domain on a site
  with several domains).
- The keys and the routes of the modules of 3.1 are kept, so are their roles (`ROLE_PAGES_MANAGE`,
  `ROLE_PAGES_MANAGE_EDIT`..., `ROLE_CONFIG_CONFIG`...).

The application changes or disables the modules in `config/packages/austral_admin.yaml`:

```yaml
austral_admin:
  modules:
    config:
      children:
        config: { enabled: false }
```

### Variables in the wysiwyg editors

With form-bundle 4, a `WysiwygField` that accepts the variables of the bundles (option `wysiwyg_options.variables`
left to `null`, `WysiwygField::acceptsVariables()`) gets the variables of the website: key, name and group (the type of
the variable); the editor inserts them as `%key%`. Only the keys, names and types are read (one light query, at the
first field of the request), never the values. `variables: false` gives no variable to a field.

### Services

| Service | Public alias |
|---------|--------------|
| `Configuration\WebsiteConfiguration` | `austral.website.config` |
| `EntityManager\PageEntityManager` | `austral.entity_manager.page` |
| `EntityManager\ConfigEntityManager` | `austral.entity_manager.config` |
| `EntityManager\SocialNetworkEntityManager` | `austral.entity_manager.social_network` |
| `SocialNetwork\SocialNetworks` | `austral.website.social_networks` |
| `Config\ConfigVariable` | `austral.website.config_variable` |
| `Template\TemplateParameters` | `austral.website.template` |
| the default handler (`austral_website.handler`) | `austral.website.handler` |

The other services are private; their ids are the class names.

## Documentation

The full documentation is available at https://austral.dev.

## Versions

| Bundle | Symfony | PHP | Branch |
|--------|---------|-----|---------|
| 4.x    | 7.4     | ≥ 8.4 | `4.x` |
| 3.1    | 5.4 / 6.4 | ≥ 8.0 | `3.1` (maintenance) |

See the [CHANGELOG](CHANGELOG.md) and, to upgrade from 3.1, [UPGRADE-4.0](UPGRADE-4.0.md).

## Contributing

Contributions are welcome: see the [contributing guide](https://github.com/austral-project/.github/blob/master/CONTRIBUTING.md). To report a security issue, follow the [security policy](https://github.com/austral-project/.github/blob/master/SECURITY.md).

## License

MIT, see [LICENSE](LICENSE).

## Credits

Created by [Matthieu Beurel](https://www.mbeurel.com). Sponsored by [Yipikai Studio](https://yipikai.studio).

Austral V4 is designed and maintained by Matthieu Beurel. Parts of the code, tests and documentation were written with the assistance of Claude (Anthropic); every change is reviewed by the maintainer.
