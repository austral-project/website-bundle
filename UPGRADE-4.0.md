# Upgrade from 3.1 to 4.0

website-bundle 4.0 is a complete rewrite: every class of 3.1 is removed or replaced, without compatibility layer. The
sitemap, robots.txt, the redirections, the SEO and the protection of the pages are served by seo-bundle; the domains by
domain-bundle. Read the whole document, then the `UPGRADE-4.0.md` of these bundles, before you update the database.

## Requirements

- PHP 8.4 minimum
- Symfony 7.4
- Doctrine ORM 3
- austral/content-block-bundle, austral/contracts, austral/domain-bundle, austral/entity-bundle,
  austral/entity-file-bundle, austral/entity-translate-bundle, austral/http-bundle, austral/seo-bundle and
  austral/tools-bundle 4.0

## Update the dependencies

```diff
- "austral/website-bundle": "^3.1"
+ "austral/website-bundle": "^4.0"
```

All `austral/*` packages must be upgraded to `^4.0` at the same time. domain-bundle and seo-bundle are now required.

### Order of the migration

Migrate the bundles from the lowest layer to the highest, and check each step:

1. entity-file-bundle;
2. seo-bundle (URLs, redirections, protection; read its `UPGRADE-4.0.md`, database section);
3. domain-bundle (the domains leave http-bundle; column `domain_id`, see [Database](#database));
4. content-block-bundle (libraries, navigations, guideline);
5. form-bundle, design-bundle, email-bundle;
6. website-bundle (this document).

Before any migration of the schema, read the SQL that Doctrine would run, and keep the data you need:

```bash
php bin/console doctrine:schema:update --dump-sql
# or
php bin/console doctrine:migrations:diff   # then read and edit the migration before you run it
```

Then generate the URLs: `php bin/console austral:seo:generate` (only once the URLs of 3.1 are moved, see the
UPGRADE-4.0 of seo-bundle).

## Breaking changes

### Routes

The routes of the bundle moved to `config/routes.yaml` of the bundle and call its controller. The routes of the
sitemap, robots.txt, guideline and `/translation.js` are removed.

Before (`config/routes.yaml` of the application):

```yaml
austral_website:
    resource: '@AustralWebsiteBundle/Resources/config/routes/website.yaml'
    prefix:   /
```

After (still at the end of `config/routes.yaml`, after the routes of the application):

```yaml
austral_website:
    resource: '@AustralWebsiteBundle/config/routes.yaml'
```

With Flex, **delete your old `austral_website` block before installing the recipe 4.0**: the recipe adds the new
block at the end of `config/routes.yaml` (configurator `add-lines`), and it adds it again when its text differs from
yours, so the old block left in place stops YAML on a duplicate key. Without Flex, change the path of your block:

```bash
sed -i "s#@AustralWebsiteBundle/Resources/config/routes/website.yaml#@AustralWebsiteBundle/config/routes.yaml#" config/routes.yaml
```

> **Warning:** keep this import in `config/routes.yaml`, after the routes of the application. A file of
> `config/routes/` is loaded before `config/routes.yaml`: the route `/{slug}` would hide the routes declared there.

| 3.1 | 4.0 |
|-----|-----|
| `austral_website_homepage` → `App\Controller\MainController::homepage` | `austral_website_homepage` → `Austral\WebsiteBundle\Controller\WebsiteController::homepage` |
| `austral_website_page` → `App\Controller\MainController::pageBySlug` | `austral_website_page` → `Austral\WebsiteBundle\Controller\WebsiteController::page` |
| `austral_website_sitemap` (`/sitemap.xml`), `front_robots` (`/robots.txt`) | `austral_seo_sitemap`, `austral_seo_robots` of seo-bundle |
| `austral_website_guideline` (`/_guideline`) | removed (the guideline is removed from content-block-bundle) |
| `austral_website_translation_json` (`/translation.js`) | removed, without replacement |

> **Warning:** the methods of `App\Controller\MainController` (`homepage()`, `pageBySlug()`, `sitemap()`, `robots()`,
> `guideline()`, `translationJson()`) are no longer called, without error. Move their code to the handler of the
> application (see [Handler](#handler-of-the-application)).

To keep your own controller, do not import the routes of the bundle: declare the two routes at the end of
`config/routes.yaml`, with the same names (they are the routes `austral_seo.routes.homepage` and
`austral_seo.routes.page` of seo-bundle), the same defaults and requirement, and your controller. It extends
`WebsiteController` (or `Austral\HttpBundle\Controller\HttpController`), and is a service with the arguments
`$router` and `$twig` and the tag `controller.service_arguments`.

```yaml
austral_website_homepage:
    path:       /
    controller: App\Controller\MainController::homepage
    defaults:
        _austral_http_event:  Austral\WebsiteBundle\Event\WebsiteHttpEvent
        _austral_page:        true

austral_website_page:
    path:       /{slug}
    controller: App\Controller\MainController::page
    requirements:
        slug:   '(?!_).+'
    defaults:
        _austral_http_event:  Austral\WebsiteBundle\Event\WebsiteHttpEvent
        _austral_page:        true
```

The route of the pages refused every path with a `_` in 3.1; in 4.0, only a path that starts with `_` is refused. An old
address as `/old_page` is a page of the website: it can be redirected by seo-bundle, and shows the error page of the
website otherwise.

`pageBySlug(Request $request, string $slug)` is renamed `page()`:

```bash
grep -rl 'MainController::pageBySlug' config/ | xargs sed -i 's/MainController::pageBySlug/MainController::page/g'
```

Remove `<script src="/translation.js">` (or `path('austral_website_translation_json')`) from the templates:

```bash
grep -rn "translation.js\|austral_website_translation_json" templates/
```

### Configuration

| 3.1 | 4.0 |
|-----|-----|
| `protocol`, `compression_gzip` | removed (the compression of the responses is given by http-bundle) |
| `form.socialNetworkEnabled` | removed: the sharing fields of a page (social title, description and image) are in the SEO of its URL (seo-bundle); the accounts of the social networks of the site are in website-bundle (see [Social networks](#social-networks-social-network-bundle)) |
| `languages` | removed: `austral_seo.languages` on a single domain, the domains of domain-bundle otherwise |
| `templates.sitemap`, `templates.guideline`, `templates.guidelineElements`, `templates.robots` | removed |
| `templates.default` (`@AustralWebsite/Front/page.html.twig`) | `@AustralWebsite/page/page.html.twig`, empty: give your own |
| — | `handler` (default `Austral\WebsiteBundle\Handler\WebsiteHandler`), `draft_role` (default `ROLE_ADMIN_ACCESS`) |

The removed keys make the container fail to compile: delete them. `templates` keeps its keys (`isChoice`, `path`); the
path is a Twig template name.

Before:

```yaml
austral_website:
  form:
    socialNetworkEnabled:   true
  protocol:                 https
  templates:
    sitemap:  { isChoice: false, path: "Front/sitemap.xml.twig" }
    robots:   { isChoice: false, path: "Front/robots.txt.twig" }
    default:  { isChoice: true, path: "Front/page.html.twig" }
```

After:

```yaml
austral_website:
  handler:    App\Handler\WebsiteHandler
  draft_role: ROLE_ADMIN_ACCESS
  templates:
    default:  { isChoice: true, path: "Front/page.html.twig" }
```

The XML namespace of the configuration is `https://austral.dev/schema/dic/austral_website`.

### Handler of the application

In 3.1, the bundle declared the service `App\Handler\WebsiteHandler` (alias `austral.website.handler`) with setters
and the container. In 4.0, the handler of the application is set in `austral_website.handler`, and its dependencies
come by its constructor.

> **Warning:** without `austral_website.handler: App\Handler\WebsiteHandler`, the default handler of the bundle is
> used: your handler is never called, without error. The Flex recipe sets it.

`Austral\WebsiteBundle\Handler\Interfaces\WebsiteHandlerInterface` is moved:

```bash
grep -rl 'Austral\\WebsiteBundle\\Handler\\Interfaces\\WebsiteHandlerInterface' src/ \
  | xargs sed -i 's/Austral\\WebsiteBundle\\Handler\\Interfaces\\WebsiteHandlerInterface/Austral\\WebsiteBundle\\Handler\\WebsiteHandlerInterface/g'
```

`WebsiteHandler` is no longer abstract, and its methods have return types: change the signatures of your overrides
(PHP fails on an incompatible signature).

| 3.1 | 4.0 |
|-----|-----|
| `abstract protected function init()` | `protected function init(): void` (optional) |
| `protected function pageBefore()`, `pageAfter()` | `protected function pageBefore(): void`, `pageAfter(): void` |
| `protected function page(): WebsiteHandler` | `protected function page(): void` |
| `executeResponse(Response $response): WebsiteHandlerInterface` | `executeResponse(Response $response): void` |
| `setHandlerMethod(string $handlerMethod)`, `setPage()`, `setUrlParameter()` | `setHandlerMethod(?string $handlerMethod): static`, `setPage(): static`, `setUrlParameter(): static` |
| statuses checked by the subscriber | `getStatusAccepted(): array` (list of `PublicationStatus`), see [Drafts](#drafts) |

`pageBefore()`, `initPageEntity<Class>()`, `init()`, `pageAfter()`, `setRedirectUrl()` and `setRedirectStatus()` are
kept, as the default `_handler_method` of the routes.

The helpers of 3.1 are removed:

| 3.1 | 4.0 |
|-----|-----|
| `$this->australGenerateUrl('austral_website_page', $object)` | `Austral\SeoBundle\Routing\UrlGenerator` injected: `$this->urlGenerator->path($object)` (`url()` for an absolute URL); `austral_path(object)` in Twig |
| `$this->downloadFileLinkGenerator($object, 'file')` | `Austral\EntityFileBundle\File\Link\Generator` injected: `$this->fileLinkGenerator->download($object, 'file')` |
| `$this->uploadsFileLinkGenerator($object, 'image', 'original', 'i', 800)` | `$this->fileLinkGenerator->image($object, 'image', 'original', <mode>, 800)` (modes of entity-file-bundle 4) |
| `$this->initHandler()` | `$this->executeHandlerMethod()` (http-bundle) |
| `setContainer()`, `$this->container->get(...)` | the services injected by the constructor |
| `setDomainsManagement()` (http-bundle 3.1), `setConfigVariable()` | the constructor (`DomainsManagement` of domain-bundle, `ConfigVariable`); `getConfigVariable()` |
| `robotsParameters()`, `seoParameters()`, `socialParameters()` (template parameters `robots`, `seo`, `social`) | `<twig:Austral:SeoHead />` of seo-bundle; `SeoMetadata` (`setTitle()`...) to change a value |
| `sitemap()` (template parameter `urls`), `guideline()` | removed (seo-bundle, content-block-bundle) |
| `setMercure()`, `initMercure()` (template parameter `mercure`) | removed |
| `getLibraries()`, `setLibraries()` (template parameter `libraries`), events `COMPONENTS_INIT` / `COMPONENTS_HYDRATE` | `austral_library('keyname')`, `austral_content_block(object, 'master')` of content-block-bundle |

Constructor of the handler of the application, with its own services after the arguments of the parent:

```php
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

When the handler is autowired, `$environment` gets `%kernel.environment%`.

> **Warning:** a method of your handler that is no longer called by the bundle (`sitemap()`, `guideline()`,
> `robotsParameters()`, `seoParameters()`, `socialParameters()`, `initMercure()`, `blockComponentsDispatchEvent()`) is
> kept by PHP without error but never runs. A template that reads `seo`, `robots`, `social`, `libraries`, `mercure` or
> `urls` gets nothing (an error with `strict_variables`).

The handler is a shared service, reset between two requests (`reset()`, `kernel.reset`). A property of your handler
that holds the state of a request must be reset in `reset()` (call `parent::reset()`).

`executeResponse()` is not called when the method of the handler was not executed (a protected URL that the visitor
does not open), and the response of a protected URL stays `Cache-Control: private` even when the handler makes it
public.

### Drafts

In 3.1, a draft page was shown to any fully authenticated user. In 4.0, it is shown only to the users with the role
`austral_website.draft_role` (`ROLE_ADMIN_ACCESS` by default), with `Cache-Control: private` and
`X-Robots-Tag: noindex`; an `unpublished` page is a 404. The rule is `getStatusAccepted()` of the handler.

> **Warning:** the user of the admin must be known by the firewall of the website (same security context, see the
> README of admin-bundle, "Sharing the login with the website"); otherwise the drafts are 404 on the website.

### Entities of the application

The entities of the application come from the Flex recipe (`src/Entity/Austral/WebsiteBundle/`), with PHP attributes.
The skeletons `Skeleton/Entity/` and `Resources/config/squelette/` are removed. The table names do not change.

Before:

```php
/**
 * @ORM\Table(name="austral_website_page")
 * @ORM\Entity(repositoryClass="Austral\WebsiteBundle\Repository\PageRepository")
 * @ORM\HasLifecycleCallbacks
 */
class Page extends BasePage
{
  public function createNewTranslateByLanguage(): PageTranslateInterface
  {
    $translate = new PageTranslate();
    // ...
  }
}
```

After:

```php
#[ORM\Table(name: 'austral_website_page')]
#[ORM\Entity(repositoryClass: PageRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ContentBlockTarget(label: 'pages.names.pagesManage.singular', object: true, link: true, orderBy: 'position')]
class Page extends BasePage
{
  public function getTranslateClassname(): string
  {
    return PageTranslate::class;
  }
}
```

`Page` and `Config` give the class of their translations with `getTranslateClassname()`; `createNewTranslateByLanguage()`
is given by the bundle. `#[ContentBlockTarget]` lets the content blocks choose and link the pages (content-block-bundle).
Delete `Tracking.php` and `TrackingTranslate.php`.

`Page`:

| 3.1 | 4.0 |
|-----|-----|
| `getTreePageParent(string $domainId = 'master', bool $strict = false)`, `addTreePageParent()` (`TreePageParentTrait`) | `getTreePageParent(?string $domainId = null)`: the parent of the page |
| `getChildrenEntities()`, `setChildrenEntities()`, `addChildEntities()` | removed |
| `retreiveHomepagePage(PageInterface $page)` | `getHomepage()` |
| `getRefUrlLastEnabled()` | removed |
| `FilterByDomainTrait` of http-bundle | `FilterByDomainTrait` of domain-bundle (`#[DomainFilter(autoDomainId: true, forAllDomainEnabled: true)]`) |
| `EntityTranslateMasterComponentsTrait` | the blocks belong to `PageTranslate` (`ComponentsInterface` of content-block-bundle) |

A read never creates a translation: `getName()`, `getRefH1()`... return `null` when the page has no translation in its
current language.

The traits `EntitySocialNetworkTrait` and `EntitySocialNetworkTranslateMasterTrait` are removed, with the cropper
`social` and the upload rule `social_image` of website-bundle: the sharing fields of a page (social title, description
and image) are the fields of its URL (seo-bundle). See [Social columns](#social-columns). The accounts of the social
networks of the site are in website-bundle: see [Social networks](#social-networks-social-network-bundle).

### Texts of a page

The name, the H1 and the summary of a page are saved as typed, not as HTML, and their tags are removed. A template that
prints them with `|raw` must no longer do it.

> **Warning:** the tags of the summaries already saved (`<p>`, `<br>`...) are removed by the command below. Move the
> formatted texts to a component of the page first.

Convert the values already saved **once** for the whole project, after a backup of the database (command of entity-bundle):

```bash
php bin/console austral:entity:decode-text --dry-run
php bin/console austral:entity:decode-text
```

### Writing in a language that does not exist

The setters of a page, a variable or a social network that write in the translation (`setName()`, `setImage()`…) throw a
`\LogicException` when the entity has no translation in its current language, or when no language is chosen. Check the
imports and the commands of the project:

```php
$page->setCurrentLanguage('en');
if (null === $page->getTranslateByLanguage('en'))
{
  $page->createNewTranslateByLanguage();
}
$page->setName('Home');
```

### Parent page of the objects (`entityExtends`)

`WebsitePageParentInterface` extends `TreePageInterface` of seo-bundle and requires
`checkTreePageParent(PageInterface $page): bool`.

Before:

```php
class Article extends Entity implements WebsitePageParentInterface
```

After:

```php
use Austral\SeoBundle\Entity\Traits\TreePageParentTrait;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;

class Article extends Entity implements WebsitePageParentInterface, UrlParameterAwareInterface
{
  use TreePageParentTrait;
  use UrlParameterTrait;

  public function checkTreePageParent(PageInterface $page): bool
  {
    return true;
  }
}
```

The parent is no longer set on every object loaded (`postLoad`): it is given to seo-bundle when the URLs of the object
are generated (`TreePageParentEvent`), and found the same way for the object shown on the website (`pageParent`).

> **Warning:** code that reads `getTreePageParent()` on an object loaded outside of the page shown, or
> `getChildrenEntities()` on a page, gets `null` or an error. Load the objects of a page with a query.

### Variables of the website

`Austral\WebsiteBundle\Services\ConfigVariable` is moved to `Austral\WebsiteBundle\Config\ConfigVariable` (public alias
`austral.website.config_variable` kept):

```bash
grep -rl 'Austral\\WebsiteBundle\\Services\\ConfigVariable' src/ \
  | xargs sed -i 's/Austral\\WebsiteBundle\\Services\\ConfigVariable/Austral\\WebsiteBundle\\Config\\ConfigVariable/g'
```

| 3.1 | 4.0 |
|-----|-----|
| `setLanguage()` | removed: the language and the domain are the ones of the current URL context |
| `selectVariableForPopup()` | removed: the variables are given to the wysiwyg editors by the bridge with form-bundle |
| `selectVariableForReplace()` | `getReplacements()` |
| a variable `text`, `type`, `key`, `value` | `key`, `label`, `type` (type of the value), `value`, `object` |
| `addTextVariable($key, $value)`: `nl2br()` | HTML escaped, then `nl2br()` |
| `Services\ConfigReplaceDom` (`austral.website.config_replace_dom`) | `Config\ConfigVariableReplacer` (private) |

`%key%`, `%key_span%`, `%key_nl2br%`, `%dateNow.year%`, `%dateNow.month%` and `%dateNow.day%` are kept, replaced by one
pass on the HTML of the pages of the website. New: `%domain.name%`, and `%key.<part>%` for the types with several
values (`image-text`, `file-text`, `all`).

> **Warning:** `addTextVariable()` now escapes its value: HTML given there is shown as text. Give a text, or use a
> variable of type `function-name` for HTML.

**Texts no longer escaped when they are read.** The text of a variable (`contentText` of `ConfigTranslate` and
`ConfigValueByDomain`) is cleaned when it is written (`#[AustralEntitySanitize('html')]` of entity-bundle, on
`prePersist` / `preUpdate`), so it is no longer escaped when it is read: only its line breaks become `<br />`. The
texts written by 3.1, before this cleaning, or inserted without Doctrine (SQL, DBAL, fixtures) are not cleaned.

> **Warning:** before you go to production, save again every `Config` through the admin or the entity manager (a
> `persist()` and `flush()` of each `ConfigTranslate` and `ConfigValueByDomain` whose text is set), so that its text is
> cleaned.

**Internal links.** The internal link of a variable is resolved when the variables are computed
(`LinkResolverInterface` of seo-bundle): the URL of the object when it is published. The placeholders
`#INTERNAL_LINK_<key>#` are no longer replaced in the whole HTML.

> **Warning:** a template or a text that writes `#INTERNAL_LINK_...#` by itself shows it as it is. Use
> `austral_path(object)`, or a variable of type `internal-link`.

**Tags of the wysiwyg of 3.1.** The tags `[[{"value": "key", ...}]]` and the spans
`<span ... data-tag-value="%key%">...</span>` written by the editor of 3.1 are no longer converted: they are shown as
they are. Their conversion to `%key%` is to be done by austral/upgrade-bundle; until then, find them with:

```sql
SELECT id FROM austral_content_block_component_value WHERE content LIKE '%[[%' OR content LIKE '%data-tag-value%';
```

(adapt the table and column to the storage of your texts: content-block-bundle 4, your own entities).

> **Warning:** a variable is replaced anywhere in the HTML of a page: it must never hold a secret nor a personal data.

### Tracking

The entities `Tracking` and `TrackingTranslate`, their admin (module `config/tracking`), entity manager
(`austral.entity_manager.tracking`), repositories and translations are removed. Their tables are not used any more.
`doctrine:migrations:diff` proposes to drop them once the entities of the application are deleted; or drop them by hand
(back up first, the translations before their master):

```sql
DROP TABLE austral_website_tracking_translate;
DROP TABLE austral_website_tracking;
```

> **Warning:** the codes of tracking stored there are lost. Move them to your templates before.

### Social columns

The traits `EntitySocialNetworkTrait` and `EntitySocialNetworkTranslateMasterTrait` mapped `social_title`,
`social_description` and `social_image` on the entities of the application that used them. Without the traits, the next
`doctrine:migrations:diff` drops these columns.

> **Warning:** the values are lost. The social title, description and image are now the fields of the URL
> (`austral_seo_url_parameter.social_title`, `social_description`, `social_image`): move the values before, or keep
> the columns until they are moved (remove the `DROP COLUMN` from the migration).

### Social networks (social-network-bundle)

social-network-bundle is not ported to 4.0: its social networks are now in website-bundle (configuration of the site),
with the same tables and columns (`austral_social_network`, `austral_social_network_translate`), the same admin route
(`config/social-network`) and the same roles (`ROLE_CONFIG_SOCIAL_NETWORK...`). The migration of the data of 3.1 will
be given later by upgrade-bundle; until then, follow the steps below.

1. Remove the bundle from `composer.json` and from `config/bundles.php`:

   ```diff
   - "austral/social-network-bundle": "^3.1"
   ```

   ```diff
   - Austral\SocialNetworkBundle\AustralSocialNetworkBundle::class => ['all' => true],
   ```

2. Move the entities of the application to `src/Entity/Austral/WebsiteBundle/` and rename the namespaces:

   ```bash
   mkdir -p src/Entity/Austral/WebsiteBundle
   mv src/Entity/Austral/SocialNetworkBundle/SocialNetwork.php \
      src/Entity/Austral/SocialNetworkBundle/SocialNetworkTranslate.php src/Entity/Austral/WebsiteBundle/
   grep -rl 'SocialNetworkBundle' src/ config/ templates/ | xargs -r sed -i \
     -e 's/App\\Entity\\Austral\\SocialNetworkBundle/App\\Entity\\Austral\\WebsiteBundle/g' \
     -e 's/Austral\\SocialNetworkBundle\\/Austral\\WebsiteBundle\\/g'
   ```

   Then check what is left by hand (`grep -rn "SocialNetwork" src/ config/ templates/`): the admin class of 3.1
   (`Austral\SocialNetworkBundle\Admin\SocialNetworkAdmin`) becomes `Austral\WebsiteBundle\Bridge\Admin\SocialNetworkAdmin`,
   not `Austral\WebsiteBundle\Admin\...`.

3. The skeletons of 3.1 use Doctrine annotations: write the entities with attributes, as the skeletons of the Flex
   recipe. The table names do not change.

   ```php
   namespace App\Entity\Austral\WebsiteBundle;

   use Austral\WebsiteBundle\Entity\SocialNetwork as BaseSocialNetwork;
   use Austral\WebsiteBundle\Repository\SocialNetworkRepository;
   use Doctrine\ORM\Mapping as ORM;

   #[ORM\Table(name: 'austral_social_network')]
   #[ORM\Entity(repositoryClass: SocialNetworkRepository::class)]
   #[ORM\HasLifecycleCallbacks]
   class SocialNetwork extends BaseSocialNetwork
   {
     public function getTranslateClassname(): string
     {
       return SocialNetworkTranslate::class;
     }
   }
   ```

   `SocialNetworkTranslate` extends `Austral\WebsiteBundle\Entity\SocialNetworkTranslate`, table
   `austral_social_network_translate`.

4. Replace the parameters of 3.1:

   | 3.1 | 4.0 |
   |-----|-----|
   | `austral.entity.social_network.class`, `austral.entity.social_network_translate.class` | same names, default `App\Entity\Austral\WebsiteBundle\SocialNetwork` and `SocialNetworkTranslate` |
   | `austral.admin.class.social_network.class` | removed: `austral_admin: { modules: { config: { children: { social_network: { class: App\Admin\SocialNetworkAdmin } } } } }` |
   | `austral.admin.modules.social_network_bundle.config.enabled`, `austral.admin.modules.social_network_bundle.config.social_network.enabled` | removed: `austral_admin: { modules: { config: { children: { social_network: { enabled: false } } } } }` |
   | module `config_social/social_network` | module `config/social_network`, child of the module `config` of website-bundle, same route |
   | `austral_entity_file.uploads.social_network_bundle`, `austral_entity_file.cropper.social_network_bundle` | `austral_entity_file.uploads.website_bundle`, `austral_entity_file.cropper.website_bundle` (same rule and cropper `social_network_picto`, same values) |

   > **Warning:** the parameters `austral.admin.class.social_network.class` and
   > `austral.admin.modules.social_network_bundle.*` are ignored without error.

5. In the templates, read the social networks with `austral_social_networks()` (see the README).

The admin keeps the fields of 3.1, but the key (`keyname`) is now shown to the root users only (it was shown to every
user in 3.1). The picto of graphic-items-bundle (`graphicItemIcon`) is in the admin only when graphic-items-bundle is
installed; the column `graphic_item_icon` stays mapped.

The tables do not change: once the entities are moved, `doctrine:migrations:diff` must propose nothing for
`austral_social_network` and `austral_social_network_translate`. If it does, read the SQL before you run it.

> **Warning:** two values of 3.1 are read differently.
>
> - `is_active` `NULL` is read as inactive: the social network is not shown on the website. Store this value
>   explicitly, then activate in the admin the social networks to show:
>
>   ```sql
>   UPDATE austral_social_network SET is_active = 0 WHERE is_active IS NULL;
>   ```
> - `domain_id` `NULL`: such a row belongs to the master domain (the first domain `isMaster` by position), on the
>   website and in the admin (the variant of the master domain of domain-bundle lists it too), as for the pages. With
>   several master domains, attach the rows of the other sites to their site in the admin page "Unattached elements"
>   of domain-bundle (module `domain/unattached`, see its README), which lists the rows without domain on a site with
>   several master domains. Or give them their domain by hand: the id of their domain, or `for-all-domains`
>   (`DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS`) for all the domains; for example:
>
>   ```sql
>   UPDATE austral_social_network SET domain_id = '<id of the domain>' WHERE domain_id IS NULL;
>   ```

#### Social networks in seo-bundle (from an earlier 4.x-dev)

Update website-bundle and seo-bundle together: seo-bundle removes `Seo\SocialProfileProviderInterface`, which the
earlier `SocialNetworks` implemented.

| Earlier 4.x-dev | 4.0 |
|-----------------|-----|
| `SocialNetworks implements SocialProfileProviderInterface` | `SocialNetworks implements SiteVariableProviderInterface` (tag `austral_seo.site_variable_provider`, priority 0): `site.sameAs` and `site.name` |
| alias `Austral\SeoBundle\Seo\SocialProfileProviderInterface` → `SocialNetworks` | removed |

`getSocialProfileUrls()` and `getOrganizationName()` stay public, with the same results.

> **Warning:** a service of the application that injects `Austral\SeoBundle\Seo\SocialProfileProviderInterface`
> fails when the container is compiled. Inject `SocialNetworks` (`austral.website.social_networks`), or
> `Austral\SeoBundle\JsonLd\Variable\SiteVariables` for the values of every provider.

The JSON-LD `Organization` of the homepage is no longer produced by seo-bundle: create it in its module "Structured
data" (see the UPGRADE-4.0 of seo-bundle).

### Error pages

The error pages are rendered by `ErrorPageListener` outside of the environment `dev`: the page `error-<code>`, else
`error`, of the domain or of all the domains, with a published URL that is not protected (a protected page `error-*`
is ignored), else the fallback page `@AustralWebsite/error/error.html.twig` for a 500. The response is private and
`noindex`. The security exceptions (`AccessDeniedException`, `AuthenticationException`, `LazyResponseException`,
`LogoutException`, also wrapped) are left to the firewall. The exception is logged on the channel `austral_website`:
`error` for a 4xx, `critical` for a 5xx or an exception that is not an HTTP one.

> **Warning:** the response of an error page stops `kernel.exception`: the `ErrorListener` of Symfony does not log it.
> Add the channel `austral_website` to your Monolog handlers.

### Services

| 3.1 | 4.0 |
|-----|-----|
| `austral.website.config`, `austral.website.template`, `austral.website.config_variable`, `austral.entity_manager.page`, `austral.entity_manager.config` | unchanged (public aliases) |
| `austral.website.handler` (`App\Handler\WebsiteHandler`) | alias of `austral_website.handler` |
| `austral.website.config_replace_dom` | removed: `Config\ConfigVariableReplacer` (private) |
| `austral.entity_manager.tracking` | removed |
| `austral.website.http.event_subscriber`, `austral.website.redirect.event_subscriber`, `austral.website.config.variable.event_subscriber`, `austral.website.doctrine.listener`, `austral.website.entity_manager.listener`, `austral.website.form.listener`, `austral.website.dashboard.listener`, `austral.website.config_value_by_domain.form_type` | removed |

The event `austral.event.request.redirection` (`WebsiteRedirectEvent`) is removed: use `setRedirectUrl()` of the
handler. The event `austral.event.config.variable.function.<function name>` (`ConfigVariableFunctionEvent`) is kept.

> **Warning:** a listener of `austral.event.request.redirection` is no longer called, without error.

### Repositories and entity managers

| 3.1 | 4.0 |
|-----|-----|
| `PageEntityManager::retreiveByKeyname($key)` | `$pageEntityManager->getRepository()->retrieveByKeyname($key)` |
| `ConfigEntityManager::retreiveByKeyname($key)` | `$configEntityManager->getRepository()->retrieveByKeyname($key)` |
| `PageRepository::retreiveByKeyname()`, `ConfigRepository::retreiveByKeyname()` | `retrieveByKeyname()` |
| `PageEntityManager::retreiveByEntityExtends()`, `createObjectPage()`; `PageRepository::retreiveById()`, `retreiveByEntityExtends()`, `queryBuilderExtends()` | removed (`PageRepository::selectByEntityExtends()` lists the pages with `entityExtends`) |
| `ConfigEntityManager::selectAllByIndexKeyname()`, `selectArrayResultAll()`; `ConfigRepository::selectAllByIndexKeyname()`, `selectArrayResultAll()`, `queryBuilderExtends()` | removed: `ConfigVariable` |

```bash
grep -rlE '(page|config)EntityManager->retreiveByKeyname\(' src/ \
  | xargs sed -i -E 's/(page|config)EntityManager->retreiveByKeyname\(/\1EntityManager->getRepository()->retrieveByKeyname(/g'
```

Check the other calls by hand: `grep -rn "retreive" src/`.

### Administration (admin-bundle 4)

The modules are added by `prepend()`; the parameters of 3.1 are not kept:

| 3.1 | 4.0 |
|-----|-----|
| `austral.admin.modules.website_bundle.page.enabled: false` | `austral_admin: { modules: { page: { enabled: false } } }` |
| `austral.admin.class.page.class`, `austral.admin.class.config.class` | `austral_admin: { modules: { page: { class: App\Admin\PageAdmin } } }` |
| `Admin\PageAdmin`, `Admin\ConfigAdmin` | `Bridge\Admin\PageAdmin`, `Bridge\Admin\ConfigAdmin` |
| module `config/tracking` (`Admin\TrackingAdmin`) | removed |
| `Listener\FormListener` (field "template") | `Bridge\Admin\Listener\TemplateFormListener` |
| `Listener\DashboardListener` | `Bridge\Admin\Listener\DashboardListener` (button "Create a page") |

> **Warning:** the parameters `austral.admin.class.*` and `austral.admin.modules.website_bundle.*` are ignored without
> error: an Admin class of the application set there is no longer used.

The alternative text and the name of the file of the image of a page and of the picto of a social network are in the
modal of the editor of the file (button "Edit" of the upload), added by entity-file-bundle from `#[UploadParameters]`
(`virtualNameField`, `altField`) of `PageTranslate::$image` and `SocialNetwork::$picto`: an Admin class of the
application that extends `PageAdmin` or `SocialNetworkAdmin` and added `imageAlt` / `imageReelname` or `pictoAlt` /
`pictoReelname` can remove them (an input kept by the Admin class stays where it is, it is not duplicated).

The keys and the routes of the modules are kept, so are the roles (`ROLE_PAGES_MANAGE`, `ROLE_PAGES_MANAGE_EDIT`...,
`ROLE_CONFIG_CONFIG`...). The variables are exported in CSV only. The
templates of 3.1 (`@AustralWebsite/Admin/...`, `@AustralWebsite/Front/...`) are removed; an override in
`templates/bundles/AustralWebsiteBundle/` of these templates is no longer used, without error.

The title of the value of a variable is the translation `fieldset.config_value` of the domain `austral` (was
`fieldset.content`): rename it if the application changes this text. `fieldset.content` is now only the one of email-bundle.

### Homepage, sub-pages and keys

- A page that has sub-pages is no longer deleted: `PageEntityManager::delete()` and the `flush()` throw a
  `PageHasChildrenException`, the admin shows a message. Delete its sub-pages first, or the whole branch with
  `PageEntityManager::deletes()`.
- The form of a page refuses a second homepage in a site, and the copy of a homepage is not a homepage. A site that has
  several homepages keeps them: uncheck "Is home page" on the others.
- The form of a variable refuses the key of another variable. Find the keys used twice, only one of them is read:

  ```sql
  SELECT keyname FROM austral_website_config GROUP BY keyname HAVING COUNT(*) > 1;
  ```

## Database

website-bundle keeps its tables and their columns: `austral_website_page`, `austral_website_page_translate`,
`austral_website_config`, `austral_website_config_translate` and `austral_website_config_value_by_domain`. A diff that
drops or renames one of their columns comes from another bundle: check it before you run it.

- **`domain_id`.** The domain of the pages and of the values by domain is mapped by `FilterByDomainTrait` of
  domain-bundle on the column `domain_id` of 3.1 (nullable). The pages with `domain_id` `NULL` belong to the master
  domain. With several master domains, attach the pages of the other sites in the admin page "Unattached elements" of
  domain-bundle (module `domain/unattached`): a page goes with its sub-pages, and a key already used in the site is
  renamed `<key>-2`, `<key>-3`... (see the README, "Pages without site"). Check that the diff does not rename this
  column (a domain-bundle 4 without the fix of the column name maps `domainId`).
- **Variables outside the pages.** The new column `is_exposed` of the variables (false by default) tells whether the API of
  api-bundle gives the value: check "Visible in the API" in the form of the variables the front-end needs.
- **Tracking.** See [Tracking](#tracking).
- **Social columns.** See [Social columns](#social-columns).
- **Social networks.** The tables `austral_social_network` and `austral_social_network_translate` of
  social-network-bundle 3.1 are kept as they are; see [Social networks](#social-networks-social-network-bundle).

Then:

```bash
php bin/console doctrine:schema:update --dump-sql    # read it
php bin/console doctrine:migrations:diff
# read and edit the migration
php bin/console doctrine:migrations:migrate
php bin/console austral:seo:generate
```
