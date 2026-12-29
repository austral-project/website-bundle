# Changelog

All notable changes to this bundle are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). All Austral bundles share the same major and minor version.

## [Unreleased]

Complete rewrite of the bundle for Austral 4: every class of 3.1 is removed or replaced, without compatibility layer.
domain-bundle and seo-bundle are required; the sitemap, robots.txt, the redirections, the SEO and the protection of the
pages are served by seo-bundle. See [UPGRADE-4.0](UPGRADE-4.0.md).

### Added

- `ConfigInterface::getIsExposed()` / `setIsExposed()` (column `is_exposed`, false by default) and the key `exposed` of `ConfigVariable::getAllVariables()`: whether the value of a variable can be given outside the pages, read by the API of api-bundle, which adds the field to the form. `ConfigVariable::addTextVariable()` has a third argument `$exposed` (false by default); the name of the domain is always exposed. Needs a migration
- `PageAdmin::configureQuickFormMapper()`: the name and the H1 of the page in the quick edit opened from the website (component `<twig:Austral:QuickEdit/>` of admin-bundle)
- `PageRepository::selectChildrenIds()`, `PageEntityManager::selectRemainingChildrenIds()`, `ConfigRepository::selectKeynamesLike()` and the constants `PageInterface::KEYNAME_MAX_LENGTH` and `ConfigInterface::KEYNAME_MAX_LENGTH`
- `Config\ConfigKeynames`: the key of a variable is unique; the form of a variable refuses the key of another one (the key saved, typed or made from the name), and the copy of a variable gets a free key (`<key>-2`, `<key>-3`...)
- Option `auto` of an area of `austral_website.page_areas` (content-block-bundle `austral_content_block.areas`): the recipe adds the hero banner to each page (`hero: { containers: ['hero-banner'], max: 1, auto: hero-banner }`); it cannot be removed or moved, only disabled.
- Hero banner of the pages: an area of `austral_website.page_areas` that accepts the container `hero-banner` enables its template (`@AustralWebsite/content-block/hero-banner/hero-banner.html.twig`), its data provider (`Hero\HeroBannerProvider`: H1, summary and image of the page), the style axis `media_position` and the command `austral:website:hero-banner`, which creates the container when it does not exist (`Hero\HeroBanner`)
- Admin, form of a page: the summary and the image have their own fieldset "Presentation in the lists"; the H1 is above the blocks of the hero banner, with the name without hero banner
- Hero banner of the entities of the application: `Entity\Interfaces\HeroBannerInterface` (`getRefH1OrDefault()`, `getSummary()`, `getImage()`, `getImageAlt()`), extended by `PageInterface` and `PageTranslateInterface`, read by `Hero\HeroBannerProvider` on the owner of the blocks or on its master (image: field `image` of the master). Every area of `austral_content_block.areas` that accepts the container `hero-banner`, whatever its owner, enables the container, and `Hero\HeroBanner` gives it a restriction `<Owner>:all` by owner and by area. Parameter `austral_website.hero_areas`: the areas by short classname of their owner (the pages first)
- Admin: `Bridge\Admin\HeroBannerFields`, the fieldset of the hero banner (`contentBlock_<area>`, label `fieldset.heroBanner` by default: `refH1`, then the editor of the blocks of the area) of the first area of an object that accepts the container, shared by `PageAdmin` (argument `$heroBannerFields`) and the admins of the application
- Configuration `austral_website.page_areas`: areas of content blocks of the pages besides the content (e.g. a hero banner), each one with its editor in a fieldset before the content (`label`, `containers` accepted, `max`), declared by the bundle in `austral_content_block.areas` for the class of the pages. Parameter `austral_website.page_areas`; `PageAdmin` gets the argument `$pageAreas`. Requires content-block-bundle 4.0 with the limits of the areas.
- Admin, sort of the pages: the position of a page is managed by Gedmo Sortable by parent; `PageSortListener` puts back the positions numbered by the action `sort` of admin-bundle and gives the page moved only the position of its next or previous sister (or the end), Gedmo moves the others
- Admin: the list of the pages is rendered in the layout `list` of list-bundle (nested `div`, the children under their page, no header), as in 3.1, instead of a table
- Admin: the list of the pages is a sortable tree, as in 3.1: the column `sort` (`ListConfigurator::SORT_COLUMN`) shows the picto of the page (`Austral:Picto`, a class `austral-picto-<name>` of 3.1 read as `austral-picto/<name>`) and, when the user can sort, the handle of the row (not for a homepage), the name takes the rest of the row (`col--fill`), the section `default` has the title "List of the pages" (`pages.list.page.list`). With the rights to sort and to edit, the lists of the tree are one sortable group (`PageAdmin::SORT_GROUP`, one page by move, `data-sortable-form-values` with the parent of the list, confirmation `pages.list.page.move.*`): a page is sorted among its sisters or dropped in the sub-pages of another page; with the right to sort only, among its sisters. The homepage has no handle and is fixed in its list (`data-sortable-fixed`)
- `Bridge\Admin\Listener\PageSortListener` (listener of `austral.admin.object.sort`): the page moved (field `item`) gets the parent of the list where it was dropped (field `parent`) before the flush of the action `sort`, seo-bundle makes its URLs again; refused (400) for a page or a parent outside the module, a parent of another domain, no parent out of the pages of all the domains, a homepage, a page under itself or one of its sub-pages, a new order that is not the sub-pages of the parent; denied (403) without the right to edit the pages
- `PageAdmin::domainId()` and `PageAdmin::isInBranchOf()` are public and static; `PageAdmin` gets the translator (argument `$translator`)
- `WebsiteHttpEventSubscriber` sets the security context `website` of http-bundle (`HttpRequest::setSecurityContext()`) on `austral.event.http.request.initialise` (a `WebsiteHttpEvent` only): the requests of the website get the Content Security Policy and the security headers of `austral_http.content_security_policy.website` and `austral_http.security_headers.website`, merged with `default`
- `Bridge\Admin\PageLinkSelectorProvider` (tag `austral_content_block.link_selector_provider`, priority 10): the pages in the selector of the internal links of content-block-bundle, one group by site, as a tree, with their URL and a search on their name. `PageRepository::selectForLinks()`.
- `Request\WebsiteRequestProcessor`: the request of the website is prepared outside of the event subscriber, on the
  main request only, before `kernel.controller`: redirection of the domain (`DomainRedirectResolver` of domain-bundle),
  URL of the path (`UrlResolver` of seo-bundle), redirections of seo-bundle (destination checked again, 410 shown by
  the error page `error-410`), `onePage`, statuses, object of the URL with its translation
  (`UrlResolver::resolveObject()`), `UrlResolver::REQUEST_ATTRIBUTE` set for the protection and the SEO, handler,
  template, then the method of the handler. The handler is not executed for a protected URL that the visitor does not
  open.
- Routes of the application with `_austral_page: true`: the page of their `slug` is resolved (`/{slug}/step`), and
  `_handler_method` gives the method of the handler.
- Configuration `austral_website.handler` (service id of the default handler, public alias `austral.website.handler`)
  and `austral_website.draft_role` (default `ROLE_ADMIN_ACCESS`).
- Several handlers: every service implementing `WebsiteHandlerInterface` is tagged `austral_website.handler` and
  `kernel.reset` (autoconfiguration), and is chosen by the route default `_handler` (attribute `alias` of the tag or
  service id) through `Handler\HandlerLocator`. `$environment` is given to the autowired handlers.
- `WebsiteHandler::getStatusAccepted()`, `isGranted()`, `getConfigVariable()` and `reset()`.
- Error pages (`Error\ErrorPageRenderer`, `Listener\ErrorPageListener`): the page `error-<status code>`, else `error`,
  of the domain or of all the domains, with a published URL that is not protected; the fallback page
  `@AustralWebsite/error/error.html.twig` (standalone, inline CSS with the CSP nonce, English and French,
  overridable) for a 500 without page and any error page that cannot be rendered; the response is private and
  `noindex`; the exception is logged on the channel `austral_website` (`error` for a 4xx, `critical` for a 5xx or a
  non-HTTP exception); the security exceptions, also wrapped, are left to the firewall.
- `Config\ConfigType` (enum of the types of the variables), `Config\ConfigVariableReplacer` (final pass on the HTML of
  the pages) and the variable `%domain.name%`.
- `Listener\TreePageParentListener`: the parent of an object of the application given to seo-bundle
  (`TreePageParentEvent`) from the pages listing its class in `entityExtends`; `Page\PageParentResolver` gives the
  `pageParent` of the object shown.
- `Listener\PageDuplicateListener`: the copy of a page into another domain gets the homepage of this domain as
  parent, and its key stays unique in its domain (`-2`, `-3`...); a copy into every domain (`for-all-domains`) gets a
  key free in every site.
- `Page\PageKeynames`: `unique(keyname, ?domainIds, &reserved, excludedIds)`, a key free in the domains given (the key
  itself, else `<key>-2`, `<key>-3`...; `null`: whatever the domain), shared by `PageDuplicateListener` and
  `PageDomainReassignListener`.
- `Listener\PageDomainReassignListener`: the pages in the page "Unattached elements" of domain-bundle (events
  `austral.domain.unattached`, `austral.domain.reassign` and `austral.domain.reassign.apply`). A page and its
  sub-pages stay in the same site: only the roots of the branches are listed, and the sub-pages not attached to a
  domain go with their page. The reassignment is refused, and nothing is changed, when a page is under a page of
  another site or under a page not attached to a domain that is not chosen, when an attached sub-page is in another
  site, when a homepage goes to every domain, or when a second homepage would go to the domain. Then, only without
  refusal, a key already used in the domain chosen (in every site for `for-all-domains`) is renamed `<key>-2`,
  `<key>-3`... and the user is told.
- Bridge with admin-bundle 4 (`src/Bridge/Admin/`, loaded only when admin-bundle is enabled): modules `page` and
  `config/config` with the FormMapper of form-bundle, button "Create a page" of the dashboard
  (`Bridge\Admin\Listener\DashboardListener`), choice of the template of the objects using `EntityTemplateTrait`
  (`TemplateFormListener`), variables of the website in the `WysiwygField` that accept them
  (`WysiwygVariablesListener`).
- Repositories: `PageRepository::retrieveHomepage(?array $domainIds, array $excludedIds = [])`,
  `selectKeynamesLike(string $keyname, ?array $domainIds, array $excludedIds = [])` (the pages of `$excludedIds` are
  not read), `selectByKeynames()`;
  `ConfigRepository::selectAllWithValues()`, `selectVariablesDefinition()`.
- Translations of the bundle (English and French), template `@AustralWebsite/page/page.html.twig` (empty default
  template).
- **BREAKING** The social networks of social-network-bundle 3.1, which is not ported to 4.0, are in website-bundle: a
  project using social-network-bundle removes it and moves its entities (see UPGRADE-4.0). Entities `SocialNetwork`
  and `SocialNetworkTranslate` (mapped superclasses, same tables `austral_social_network` and
  `austral_social_network_translate` and same columns as 3.1), their interfaces, `SocialNetworkRepository::selectActive()`,
  `SocialNetworkEntityManager` (`austral.entity_manager.social_network`), the upload rule and the cropper
  `social_network_picto`, and the skeletons `App\Entity\Austral\WebsiteBundle\SocialNetwork` and
  `SocialNetworkTranslate` of the Flex recipe.
- `SocialNetwork\SocialNetworks` (public alias `austral.website.social_networks`): the active social networks of the
  domain of a URL context and of all the domains, with their `http(s)` URL in the language of the context; an unknown
  domain gives none. It is a `SiteVariableProviderInterface` of seo-bundle (tag `austral_seo.site_variable_provider`,
  priority 0): `site.sameAs` (the URLs, read by `twitter:site` and the `sameAs` of the JSON-LD `Organization`) and
  `site.name` (the name of the domain of the site).
- Twig function `austral_social_networks()` (`Twig\WebsiteExtension`, `Twig\WebsiteRuntime`), returning
  `SocialNetwork\SocialNetworkView` objects (name, key, URL, pictos; URL of the uploaded picto generated on demand by
  `getPictoUrl()`).
- Admin module `config/social_network` (route `config/social-network` and roles `ROLE_CONFIG_SOCIAL_NETWORK...` of 3.1),
  `Bridge\Admin\SocialNetworkAdmin`: the key is reserved to the root users (shown to every user in 3.1); the picto of
  graphic-items-bundle only when it is installed (`Bridge\GraphicItems\GraphicItemPicto`; graphic-items-bundle is
  suggested).
- Pages and social networks in the trash of trash-bundle (suggested) when they implement `TrashableInterface`, as in the
  recipe: a page goes to the trash and is restored with its sub-pages. `Bridge\Admin\Listener\PageBranchDeleteListener`:
  "delete all" deletes the sub-pages itself only when the deletion is not replaced (they were deleted permanently, or the
  action failed, with trash-bundle), and the homepage of a site that has sub-pages is refused in the admin
- Tests of the bundle.

### Changed

- Navigation of the admin: the position of the module configuration is 220 (500 before), with the settings of the site
- **BREAKING** A page that has sub-pages is not deleted: `Exception\PageHasChildrenException`, thrown by `PageEntityManager::delete()` before any change and by the `flush()` of a page removed from Doctrine (`Listener\PageDeleteListener`); the admin shows a translated message and goes back to the list (`Bridge\Admin\Listener\PageHasChildrenListener`, 409 in JSON for an asynchronous request). `PageEntityManager::deletes()` deletes a whole branch, its pages given in any order
- **BREAKING** One homepage by site: the form of a page refuses a second one, and the copy of a homepage is a page under the homepage of its domain
- **BREAKING** The requirement of the route `austral_website_page` is `(?!_).+`: only a path that starts with `_` is refused, no longer every path with a `_` (an old address `/old_page` can be redirected, and shows the error page of the website)
- **BREAKING** `ConfigAdmin` gets the argument `$configKeynames`
- **BREAKING** Variables with values by domain: a value left empty for a language domain is the one of its site
- **BREAKING** `%domain.name%` is the host of the request without domain in the database (it was `master`)
- `symfony/polyfill-intl-messageformatter` is required: the list of the pages of the admin failed (error 500) without the `intl` extension of PHP
- Dashboard: "Create a page" is an action of the admin (`DashboardEvent::addAction()`, keyname `page`); it is shown again (the button of the block `website` was not rendered); the constants `DashboardListener::BLOCK` and `TEMPLATE` are replaced by `ACTION`.
- **BREAKING** The setters of `Page`, `Config` and `SocialNetwork` that write in the translation (`setName()`, `setImage()`, `setContentText()`, `setUrl()`…) throw a `\LogicException` when the entity has translations but none in its current language, or when no language is chosen (a command, a worker): the value was lost without any error. Choose the language with `setCurrentLanguage()`, or add the translation with `createNewTranslateByLanguage()`. Requires entity-translate-bundle with `EntityTranslateMasterTrait::getTranslateForWrite()`
- Admin: the fieldset `devConfig` of the forms of the pages and the social networks is added by `FormMapper::addDevFieldset()` of form-bundle: always at the top of the form. Requires form-bundle with `FormMapper::addDevFieldset()`
- **BREAKING** The name, the H1 and the summary of a page are plain texts (rule `text` of entity-bundle): `L'été & co` is saved as typed, and no longer as `L&#039;été &amp; co`; the summary no longer keeps HTML tags. Convert the values already saved, see [UPGRADE-4.0](UPGRADE-4.0.md)
- **BREAKING** Admin: the alternative text and the name of the file of the image of a page (`imageAlt`, `imageReelname`) and of the picto of a social network (`pictoAlt`, `pictoReelname`) are in the modal of the editor of the file, added by entity-file-bundle (`altField` and `virtualNameField` of `#[UploadParameters]` of `PageTranslate::$image` and `SocialNetwork::$picto`) and shown in the modal of the upload field of design-bundle; `PageAdmin` and `SocialNetworkAdmin` no longer add these inputs next to the upload. Requires entity-file-bundle with `UploadParameters::$altField`
- Admin: `isHomepage` of a page and `withDomain` of a configuration are `SwitcherField`s of form-bundle instead of `ChoiceField`s with `direction` `vertical` (removed from form-bundle): same choices, colors and rendering
- Admin module `config/config`: CSV export only (XLSX needs `phpoffice/phpspreadsheet`, which the application does not require).
- A redirection without destination (refused by seo-bundle when written) is a 404, never a redirection to the homepage.
- **BREAKING** Requires PHP 8.4, Symfony 7.4, Doctrine ORM 3, and the Austral bundles content-block, contracts,
  domain, entity, entity-file, entity-translate, http, seo and tools 4.x.
- **BREAKING** Every PHP file is in strict mode (`declare(strict_types=1)`).
- **BREAKING** Modern structure of the bundle: `src/`, `config/`, `templates/`, `translations/`. The routes are in
  `@AustralWebsiteBundle/config/routes.yaml`. The XML namespace of the configuration is
  `https://austral.dev/schema/dic/austral_website`.
- **BREAKING** Services are defined explicitly (no autowiring, no autoconfiguration). The service ids are the class
  names and are private; the public aliases are `austral.website.config`, `austral.website.config_variable`,
  `austral.website.template`, `austral.website.handler`, `austral.entity_manager.page` and
  `austral.entity_manager.config`.
- **BREAKING** The routes `austral_website_homepage` and `austral_website_page` call the controller of the bundle
  (`WebsiteController::homepage()` and `page()`), no longer `App\Controller\MainController` (`pageBySlug()`).
- **BREAKING** The handler of the application is set in `austral_website.handler` (no longer the service
  `App\Handler\WebsiteHandler` declared by the bundle); `WebsiteHandler` is not abstract (`init()` is optional); its
  dependencies come by its constructor (no container, no setters); its methods return `void` or `static`.
  `Handler\Interfaces\WebsiteHandlerInterface` is moved to `Handler\WebsiteHandlerInterface`.
- **BREAKING** Draft pages are shown only to the users with the role `austral_website.draft_role` (any fully
  authenticated user in 3.1), with `Cache-Control: private` and `X-Robots-Tag: noindex`; the statuses come from
  `getStatusAccepted()` of the handler.
- **BREAKING** `executeResponse()` of the handler is not called when the method of the handler was not executed (a
  protected URL that the visitor does not open); the response of a protected URL stays private.
- **BREAKING** `WebsitePageParentInterface` extends `TreePageInterface` of seo-bundle and requires
  `checkTreePageParent(PageInterface $page): bool`.
- **BREAKING** `Services\ConfigVariable` is moved to `Config\ConfigVariable`: variables computed at their first use
  (never when the service is created), language and domain read from the URL context, `getReplacements()`; a variable
  is `key`, `label`, `type`, `value`, `object`. `addTextVariable()` escapes the text.
- **BREAKING** The variables of the website are replaced by one pass on the HTML of the pages of the website, only when
  the content has `%`: `%key%`, `%key_nl2br%`, `%key_span%`, `%dateNow.year|month|day%`. The texts of the variables
  are no longer escaped when they are read (they are cleaned when they are written); the name of the domain and the
  added texts are escaped. The internal link of a variable is resolved by `LinkResolverInterface`.
- **BREAKING** `Page`, `PageTranslate`, `Config`, `ConfigTranslate` and `ConfigValueByDomain` are mapped superclasses
  with PHP attributes; the entities of the application come from the Flex recipe and give the class of their
  translations (`getTranslateClassname()`). The domain trait is the one of domain-bundle.
- **BREAKING** `Page::getTreePageParent(?string $domainId = null)` returns the parent of the page.
- **BREAKING** Repositories: `retreiveByKeyname()` is renamed `retrieveByKeyname()`.
- **BREAKING** The admin bridge is written for admin-bundle 4: the modules are added by `prepend()`; the parameters
  `austral.admin.class.*` and `austral.admin.modules.website_bundle.*` are not kept.
- The pages without domain (`domain_id` `NULL`, saved by 3.1) belong to the master domain.
- The copy of a page into every domain (`for-all-domains`) compares its key to the pages of every site: it was compared
  to the pages of every domain only, and could take the key of a page of a site.
- The services that keep a state are reset between two requests (`kernel.reset`).

### Fixed

- Admin, "delete all" (option `truncate`) of the pages: a page and its sub-pages in two batches gave an error 500
- Admin: the key made for a page (`<name>-<id>`) fits in its column, the name is shortened; so does the key of a copy (`PageKeynames`)
- Admin: a homepage that is no longer one does not become its own parent
- Copy of a variable and "Create the translation": the values by domain are copied, with their own images and files (`Listener\ConfigDuplicateListener`)
- Admin: text of the field `type` of a variable, help of the internal link
- **BREAKING** Admin: the title of the value of a variable is the translation `fieldset.config_value` (was `fieldset.content`): it replaced the title "Content" of the form of an email (email-bundle)
- The closure given to `PageRepository::retrieveByKeyname()` and `ConfigRepository::retrieveByKeyname()` is called
  directly, as in entity-bundle: a `static` closure is no longer ignored, and `$this` is the object that writes it.
- No query and no change of an entity when an object is read: the `postLoad` that looked for the parent page of every
  object loaded is removed.
- The variables cost no query on a page without `%`, and one query otherwise.
- The copy of a page into another domain looks for its parent in this domain (the domain `master` was written in the
  code).
- The destination of a redirection of seo-bundle is checked before it is sent (open redirection).
- An error page is never indexed nor kept by a shared cache; a failure of its rendering is logged.

### Removed

- The template `admin/dashboard/dashboard.html.twig` (block `website` of the dashboard).
- **BREAKING** `Tracking`, `TrackingTranslate`, their interfaces, repositories, entity manager
  (`austral.entity_manager.tracking`), admin (module `config/tracking`) and skeletons. The tables
  `austral_website_tracking` and `austral_website_tracking_translate` are left to the project (see UPGRADE-4.0).
- **BREAKING** The route `austral_website_translation_json` (`/translation.js`) and `translationJson()`.
- **BREAKING** The routes `austral_website_sitemap`, `front_robots` and `austral_website_guideline`, the handler
  methods `sitemap()`, `robotsParameters()`, `seoParameters()`, `socialParameters()` and `guideline()`, and the
  template parameters `urls`, `robots`, `seo` and `social` (seo-bundle and content-block-bundle).
- **BREAKING** The helpers of the handler `australGenerateUrl()`, `downloadFileLinkGenerator()`,
  `uploadsFileLinkGenerator()`, `initHandler()`, `setConfigVariable()`, `setContainer()` and the
  `setDomainsManagement()` of http-bundle 3.1.
- **BREAKING** Mercure in the handler (`setMercure()`, `initMercure()`, template parameter `mercure`).
- **BREAKING** The libraries of the handler (`getLibraries()`, `setLibraries()`, template parameter `libraries`) and
  the dispatch of the events of the components of content-block-bundle.
- **BREAKING** `Entity\Traits\EntitySocialNetworkTrait`, `EntitySocialNetworkTranslateMasterTrait`, the cropper
  `social` and the upload rule `social_image`.
- **BREAKING** `Page::$childrenEntities`, `getChildrenEntities()`, `setChildrenEntities()`, `addChildEntities()`,
  `retreiveHomepagePage()`, `getRefUrlLastEnabled()` and `addTreePageParent()`.
- **BREAKING** The configuration `protocol`, `compression_gzip`, `form.socialNetworkEnabled`, `languages` and the
  default templates `sitemap`, `guideline`, `guidelineElements` and `robots`.
- **BREAKING** `Services\ConfigReplaceDom` (`austral.website.config_replace_dom`): the tags `[[...]]`, the attributes
  `data-tag-value` and the placeholders `#INTERNAL_LINK_...#` of the whole HTML are no longer replaced;
  `ConfigVariable::setLanguage()`, `selectVariableForPopup()` and `selectVariableForReplace()`.
- **BREAKING** `Event\WebsiteRedirectEvent` (`austral.event.request.redirection`),
  `EventSubscriber\WebsiteRedirectSubscriber`, `HttpWebsiteEventSubscriber` (replaced by
  `WebsiteHttpEventSubscriber`), `ConfigVariableFunctionEventSubscriber`.
- **BREAKING** `Listener\DoctrineListener`, `EntityManagerListener`, `FormListener`, `DashboardListener` of 3.1 and
  `Form\Type\ValueByDomainFormType`.
- **BREAKING** `PageEntityManager::retreiveByKeyname()`, `createObjectPage()`, `retreiveByEntityExtends()`,
  `ConfigEntityManager::retreiveByKeyname()`, `selectAllByIndexKeyname()`, `selectArrayResultAll()`;
  `PageRepository::retreiveById()`, `retreiveByEntityExtends()`, `queryBuilderExtends()`,
  `ConfigRepository::selectAllByIndexKeyname()`, `selectArrayResultAll()`, `queryBuilderExtends()`.
- **BREAKING** The templates of 3.1 (`Resources/views/`) and the skeletons (`Skeleton/`, `Resources/config/squelette/`):
  the entities and the configuration of the application come from the Flex recipe.

## [3.1.1] - 2022-12-16

- Fix deprecated functions for security compatibility from symfony 5.4
- Fix domainCurrentId if null
- Remove deprecated in compiler doctrine
- Add redirect with uri and local attribute
- Fix declaration in Page Entity
- Fix tree page for page to generate UrlParameter
- Not used replace dom service if is redirect response
- Add object in config variable

## [3.1.0] - 2022-09-17

- Updated bundles version to 3.1 for use the new Entities Interfaces
- Multi domain
- Updated ModuleListener for filter admin list
- Remove Domain Entity
- Removed entity-seo-bundle
- Adding new bundle seo-bundle

## [3.0.0] - 2021-02-10

- Created new repository and new branch in to Github
- Changed the project License to the MIT
- Writing and publish documentation
- Add to Packagist Service for installation with composer

## 2.x and 1.x

These versions were not open source and have no public documentation.

[Unreleased]: https://github.com/austral-project/website-bundle/compare/v3.1.3...4.x
[3.1.1]: https://github.com/austral-project/website-bundle/compare/v3.1.0...v3.1.1
[3.1.0]: https://github.com/austral-project/website-bundle/compare/v3.0.0...v3.1.0
[3.0.0]: https://github.com/austral-project/website-bundle/releases/tag/v3.0.0
