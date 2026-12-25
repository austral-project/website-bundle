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

namespace Austral\WebsiteBundle\Tests\Request;

use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Enum\UrlAccess;
use Austral\WebsiteBundle\DependencyInjection\Compiler\WebsiteHandlerPass;
use Austral\WebsiteBundle\EventSubscriber\WebsiteHttpEventSubscriber;
use Austral\WebsiteBundle\Handler\WebsiteHandlerInterface;
use Austral\WebsiteBundle\Request\WebsiteRequestProcessor;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Article;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Password;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\PasswordList;
use Austral\WebsiteBundle\Tests\Fixtures\Handler\TestWebsiteHandler;
use Austral\WebsiteBundle\Tests\Fixtures\RequestProbe;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteKernel;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RouterInterface;

/**
 * The requests of the website in the test application: the host (DomainRedirectResolver of domain-bundle), the URL of
 * the path (seo-bundle), its redirections, its protection, the statuses of the URLs, the object, its parent page, the
 * template and the handler.
 */
#[CoversClass(WebsiteRequestProcessor::class)]
#[CoversClass(WebsiteHttpEventSubscriber::class)]
final class WebsiteRequestTest extends WebsiteWebTestCase
{
  public function testTheHomepage(): void
  {
    $this->page('Home', 'homepage', ['isHomepage' => true]);

    $crawler = $this->client->request('GET', '/');

    self::assertResponseIsSuccessful();
    $main = $this->main($crawler);
    self::assertSame('homepage', $main->attr('data-page'));
    self::assertSame('default', $main->attr('data-template'));
    self::assertSame('Home', trim($crawler->filter('h1')->text()));
  }

  public function testAPageByItsPath(): void
  {
    $page = $this->page('About us', 'about');
    $path = $this->urlOf($page)->getPath();

    $crawler = $this->client->request('GET', '/'.$path);

    self::assertResponseIsSuccessful();
    self::assertSame('about', $this->main($crawler)->attr('data-page'));
  }

  /**
   * The route of the pages takes the paths with "_", as the old addresses of a site.
   */
  public function testAPathWithAnUnderscore(): void
  {
    $this->redirection('old_page/sub_page', '/about');

    $this->client->request('GET', '/old_page/sub_page');

    self::assertResponseRedirects('/about', 301);
  }

  /**
   * A path that starts with "_" is never a page: the paths of Symfony (profiler, toolbar, fragments, preview of the
   * errors) are left to their routes, wherever the routes of the website are imported.
   */
  #[DataProvider('reservedPaths')]
  public function testAPathStartingWithAnUnderscoreIsNotAPage(string $path): void
  {
    $router = static::getContainer()->get('router');
    self::assertInstanceOf(RouterInterface::class, $router);

    $this->expectException(ResourceNotFoundException::class);

    $router->match($path);
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function reservedPaths(): iterable
  {
    foreach (['/_profiler', '/_profiler/latest', '/_wdt/a1b2c3', '/_fragment', '/_error/404', '/_austral/unknown'] as $path)
    {
      yield $path => [$path];
    }
  }

  /**
   * The steps of the handler for a page: pageBefore(), initPageEntity<short class name>(), init(), pageAfter().
   */
  public function testTheHandlerHandlesThePage(): void
  {
    $page = $this->page('About us', 'about');

    $crawler = $this->client->request('GET', '/'.$this->urlOf($page)->getPath());

    self::assertResponseIsSuccessful();
    self::assertSame(['pageBefore', 'initPageEntityPage', 'init', 'pageAfter'], TestWebsiteHandler::$calls);
    self::assertSame('default', $this->main($crawler)->attr('data-handler'));
    self::assertSame(1, TestWebsiteHandler::$responses, 'executeResponse() once the method of the handler was executed.');
    self::assertFalse(RequestProbe::$protectedOnRequest, 'A public URL is not marked protected.');
  }

  public function testTheTemplateOfThePage(): void
  {
    $landing = $this->page('Landing', 'landing', ['template' => 'landing']);
    $unknown = $this->page('Unknown template', 'unknown-template', ['template' => 'missing']);

    $crawler = $this->client->request('GET', '/'.$this->urlOf($landing)->getPath());
    self::assertResponseIsSuccessful();
    self::assertSame('landing', $this->main($crawler)->attr('data-template'));

    $crawler = $this->client->request('GET', '/'.$this->urlOf($unknown)->getPath());
    self::assertResponseIsSuccessful('A template that is not configured: the template "default".');
    self::assertSame('unknown-template', $this->main($crawler)->attr('data-page'));
  }

  public function testTheParentOfThePageIsGivenToTheTemplate(): void
  {
    $parent = $this->page('Services', 'services');
    $child = $this->page('Design', 'design', ['parent' => $parent]);
    $path = $this->urlOf($child)->getPath();

    $crawler = $this->client->request('GET', '/'.$path);

    self::assertResponseIsSuccessful();
    self::assertSame('design', $this->main($crawler)->attr('data-page'));
    self::assertSame('services', $this->main($crawler)->attr('data-parent'));
    self::assertStringStartsWith($this->urlOf($parent)->getPath().'/', $path);
  }

  /**
   * A route of the application with _austral_page (a step of a page): the page of its "slug" is resolved, the method
   * of the route is called instead of page().
   */
  public function testASubRouteOfAPageResolvesThePage(): void
  {
    $page = $this->page('Quiz', 'quiz');
    $path = $this->urlOf($page)->getPath();

    $crawler = $this->client->request('GET', '/'.$path.'/etape');

    self::assertResponseIsSuccessful();
    self::assertSame('quiz', $this->main($crawler)->attr('data-page'));
    self::assertSame('step', $this->main($crawler)->attr('data-handler'));
    self::assertSame(['step'], TestWebsiteHandler::$calls);
    self::assertSame($path, RequestProbe::$urlPath, 'The URL of the page is kept in the request for seo-bundle.');
  }

  public function testASubRouteOfAnUnknownPageIsNotFound(): void
  {
    $this->client->request('GET', '/unknown/etape');

    self::assertResponseStatusCodeSame(404);
    self::assertSame([], TestWebsiteHandler::$calls);
  }

  public function testTheUrlOfThePageIsInTheRequestBeforeTheController(): void
  {
    $page = $this->page('About us', 'about');
    $path = $this->urlOf($page)->getPath();

    $this->client->request('GET', '/'.$path);

    self::assertResponseIsSuccessful();
    self::assertTrue(RequestProbe::$called);
    self::assertSame($path, RequestProbe::$urlPath, 'UrlResolver::REQUEST_ATTRIBUTE is set before kernel.controller.');
  }

  /**
   * The destination of an internal redirection is stored without its first "/": the Location is "/<destination>",
   * never "//<destination>" (a URL of another host).
   */
  public function testAnInternalRedirectionOfSeo(): void
  {
    $this->redirection('old-page', 'new-page');
    $this->redirection('older-page', '/new-page', RedirectionInterface::STATUS_CODE_FOUND);

    $this->client->request('GET', '/old-page');
    self::assertResponseStatusCodeSame(301);
    self::assertSame('/new-page', $this->client->getResponse()->headers->get('Location'));

    $this->client->request('GET', '/older-page');
    self::assertResponseStatusCodeSame(302);
    self::assertSame('/new-page', $this->client->getResponse()->headers->get('Location'));
    self::assertSame([], TestWebsiteHandler::$calls, 'A redirection ends the request before the handler.');
  }

  /**
   * An absolute destination is served when its host is in austral_seo.redirection.allowed_domains.
   */
  public function testAnAbsoluteRedirectionOfSeo(): void
  {
    $this->redirection('partner', 'https://'.WebsiteKernel::ALLOWED_REDIRECTION_HOST.'/page');

    $this->client->request('GET', '/partner');

    self::assertResponseStatusCodeSame(301);
    self::assertSame('https://'.WebsiteKernel::ALLOWED_REDIRECTION_HOST.'/page', $this->client->getResponse()->headers->get('Location'));
  }

  /**
   * The destinations that are not allowed (stored before the validator, or by a script) are a 404, never an open
   * redirection.
   *
   * @return iterable<string, array{string}>
   */
  public static function destinationsNotAllowed(): iterable
  {
    yield 'host not allowed' => ['https://www.attacker.test/page'];
    yield 'suffix of an allowed host' => ['https://'.WebsiteKernel::ALLOWED_REDIRECTION_HOST.'.attacker.test/page'];
    yield 'user info' => ['https://'.WebsiteKernel::ALLOWED_REDIRECTION_HOST.'@www.attacker.test/page'];
    yield 'scheme javascript' => ['javascript:alert(1)'];
  }

  #[DataProvider('destinationsNotAllowed')]
  public function testARedirectionToADestinationNotAllowedIsNotFound(string $destination): void
  {
    $this->redirection('partner', $destination);

    $this->client->request('GET', '/partner');

    self::assertResponseStatusCodeSame(404);
    self::assertResponseNotHasHeader('Location');
    self::assertSame([], TestWebsiteHandler::$calls);
  }

  /**
   * An internal destination written "//host" is refused by seo-bundle (no destination stored): a 404, never a
   * redirection to another host, nor to the homepage.
   */
  public function testAnInternalDestinationNeverGoesToAnotherHost(): void
  {
    $this->redirection('old-page', '//www.attacker.test/page');

    $this->client->request('GET', '/old-page');

    self::assertResponseStatusCodeSame(404);
    self::assertResponseNotHasHeader('Location');
  }

  public function testAGoneRedirectionOfSeo(): void
  {
    $this->redirection('removed', 'removed', RedirectionInterface::STATUS_CODE_GONE);

    $this->client->request('GET', '/removed');

    self::assertResponseStatusCodeSame(410);
  }

  public function testAnUnknownPathIsNotFound(): void
  {
    $this->page('Home', 'homepage', ['isHomepage' => true]);

    $this->client->request('GET', '/unknown-page');

    self::assertResponseStatusCodeSame(404);
    self::assertSame([], TestWebsiteHandler::$calls);
    self::assertSame(0, TestWebsiteHandler::$responses, 'executeResponse() is not called when the method of the handler was not executed.');
  }

  public function testEveryPathOfASiteWithASinglePageShowsTheHomepage(): void
  {
    $this->domain('localhost', ['isMaster' => true, 'onePage' => true]);
    $this->page('Home', 'homepage', ['isHomepage' => true]);

    $crawler = $this->client->request('GET', '/any/path');

    self::assertResponseIsSuccessful();
    self::assertSame('homepage', $this->main($crawler)->attr('data-page'));
  }

  public function testAnUnknownPathOfASiteWithSeveralPagesIsNotFound(): void
  {
    $this->domain('localhost', ['isMaster' => true]);
    $this->page('Home', 'homepage', ['isHomepage' => true]);

    $this->client->request('GET', '/any-path');

    self::assertResponseStatusCodeSame(404);
  }

  public function testADraftIsNotFoundForAVisitor(): void
  {
    $page = $this->page('Draft', 'draft');
    $path = $this->urlOf($page)->getPath();
    $this->setStatus($page, PublicationStatus::Draft);

    $this->client->request('GET', '/'.$path);

    self::assertResponseStatusCodeSame(404);
  }

  /**
   * The users with the role austral_website.draft_role (ROLE_ADMIN_ACCESS by default) see the drafts: private and not
   * indexed.
   */
  public function testADraftIsShownToTheEditorsPrivateAndNotIndexed(): void
  {
    $page = $this->page('Draft', 'draft');
    $path = $this->urlOf($page)->getPath();
    $this->setStatus($page, PublicationStatus::Draft);
    $this->loginEditor();

    $crawler = $this->client->request('GET', '/'.$path);

    self::assertResponseIsSuccessful();
    self::assertSame('draft', $this->main($crawler)->attr('data-page'));
    self::assertResponseHeaderSame('X-Robots-Tag', WebsiteHttpEventSubscriber::ROBOTS_NOINDEX);
    self::assertStringContainsString('private', (string) $this->client->getResponse()->headers->get('Cache-Control'));
  }

  public function testAPublishedPageIsIndexedForTheEditors(): void
  {
    $page = $this->page('About us', 'about');
    $this->loginEditor();

    $this->client->request('GET', '/'.$this->urlOf($page)->getPath());

    self::assertResponseIsSuccessful();
    self::assertResponseNotHasHeader('X-Robots-Tag');
  }

  public function testAnUnpublishedPageIsNotFoundEvenForTheEditors(): void
  {
    $page = $this->page('Unpublished', 'unpublished');
    $path = $this->urlOf($page)->getPath();
    $this->setStatus($page, PublicationStatus::Unpublished);
    $this->loginEditor();

    $this->client->request('GET', '/'.$path);

    self::assertResponseStatusCodeSame(404);
  }

  public function testAnUnknownHostIsRedirectedToTheMasterDomain(): void
  {
    $this->domain('localhost', ['isMaster' => true]);

    $this->client->request('GET', 'http://unknown.test/about');

    self::assertResponseStatusCodeSame(301);
    self::assertSame('https://localhost/about', $this->client->getResponse()->headers->get('Location'));
    self::assertSame([], TestWebsiteHandler::$calls);
  }

  public function testAnUnknownHostOfSeveralDomainsWithoutMasterIsNotFound(): void
  {
    $this->domain('first.test');
    $this->domain('second.test');

    $this->client->request('GET', 'http://unknown.test/about');

    self::assertResponseStatusCodeSame(404);
  }

  public function testADomainWithARedirectUrl(): void
  {
    $this->domain('localhost', ['isMaster' => true]);
    $this->domain('old.test', ['redirectUrl' => 'https://new.test/', 'redirectWithUri' => true]);
    $this->domain('former.test', ['redirectUrl' => 'https://new.test']);

    $this->client->request('GET', 'http://old.test/about');
    self::assertResponseStatusCodeSame(301);
    self::assertSame('https://new.test/about', $this->client->getResponse()->headers->get('Location'));

    $this->client->request('GET', 'http://former.test/about');
    self::assertResponseStatusCodeSame(301);
    self::assertSame('https://new.test', $this->client->getResponse()->headers->get('Location'));
  }

  /**
   * A route of the website that is not a page, with "_handler": the handler of this name (attribute "alias" of its
   * tag, or its service id) and the template named as the method of the route.
   */
  public function testTheHandlerOfTheRoute(): void
  {
    foreach (['/_shop', '/_shop-by-id'] as $path)
    {
      $crawler = $this->client->request('GET', $path);

      self::assertResponseIsSuccessful();
      $main = $crawler->filter('main[data-listing]');
      self::assertCount(1, $main, $path);
      self::assertSame('shop', $main->attr('data-handler'), $path);
      self::assertSame('listing', $main->attr('data-template'), $path);
    }
    self::assertSame([], TestWebsiteHandler::$calls, 'The default handler is not called.');
  }

  /**
   * The parent page of an object of the application is not in memory: it is the page whose entityExtends lists its
   * class, given by TreePageParentEvent of seo-bundle (TreePageParentListener).
   */
  public function testAnObjectOfTheApplicationUnderAPage(): void
  {
    $this->page('News', 'news', ['entityExtends' => Article::class]);
    $article = new Article('My article');
    $this->doctrine()->persist($article);
    $this->doctrine()->flush();
    $path = $this->urlOf($article)->getPath();

    $crawler = $this->client->request('GET', '/'.$path);

    self::assertResponseIsSuccessful();
    self::assertSame(['pageBefore', 'initPageEntityArticle', 'init', 'pageAfter'], TestWebsiteHandler::$calls);
    self::assertSame('news', $this->main($crawler)->attr('data-parent'));
    self::assertSame('My article', trim($crawler->filter('h1')->text()));
  }

  public function testAnObjectOfTheApplicationWithoutPageHasNoParent(): void
  {
    $this->page('News', 'news', ['entityExtends' => 'App\Entity\Event']);
    $article = new Article('My article');
    $this->doctrine()->persist($article);
    $this->doctrine()->flush();
    $path = $this->urlOf($article)->getPath();

    $crawler = $this->client->request('GET', '/'.$path);

    self::assertResponseIsSuccessful();
    self::assertSame('', $this->main($crawler)->attr('data-parent'));
  }

  /**
   * A protected URL with a password list: the handler is not called, seo-bundle answers with the form of the
   * password (403, private).
   */
  public function testAProtectedUrlWithPasswordShowsTheFormOfSeo(): void
  {
    $page = $this->page('Members', 'members');
    $path = $this->protect($page, true);

    $crawler = $this->client->request('GET', '/'.$path);

    self::assertResponseStatusCodeSame(403);
    self::assertCount(1, $crawler->filter('input[name="password"]'));
    self::assertCount(0, $crawler->filter('main[data-page]'), 'The page is not rendered.');
    self::assertSame([], TestWebsiteHandler::$calls, 'The handler is not called for a visitor who does not open the URL.');
    self::assertSame(0, TestWebsiteHandler::$responses, 'Nor executeResponse().');
    self::assertTrue(RequestProbe::$protectedOnRequest, 'The website marks the protected URL on kernel.request.');
    self::assertStringContainsString('private', (string) $this->client->getResponse()->headers->get('Cache-Control'));
  }

  /**
   * A protected URL without password list (role of the protection only): the handler is not called, the firewall
   * answers (here its login page; a 401 or a 403 with another configuration of the firewall).
   */
  public function testAProtectedUrlWithoutPasswordIsLeftToTheFirewall(): void
  {
    $page = $this->page('Staff', 'staff');
    $path = $this->protect($page, false);

    $this->client->request('GET', '/'.$path);

    self::assertResponseRedirects();
    self::assertStringEndsWith(WebsiteKernel::LOGIN_PATH, (string) $this->client->getResponse()->headers->get('Location'));
    self::assertSame([], TestWebsiteHandler::$calls);
    self::assertSame(0, TestWebsiteHandler::$responses);
    self::assertTrue(RequestProbe::$protectedOnRequest);
  }

  /**
   * A protected URL opened by the visitor (role of the protection): the page is rendered by the handler and stays
   * private, even when executeResponse() of the handler makes the response public.
   */
  public function testAnOpenedProtectedUrlStaysPrivate(): void
  {
    $page = $this->page('Staff', 'staff');
    $path = $this->protect($page, false);
    $this->loginMember();
    TestWebsiteHandler::$publicResponse = true;

    $crawler = $this->client->request('GET', '/'.$path);

    self::assertResponseIsSuccessful();
    self::assertSame('staff', $this->main($crawler)->attr('data-page'));
    self::assertSame(['pageBefore', 'initPageEntityPage', 'init', 'pageAfter'], TestWebsiteHandler::$calls);
    self::assertSame(1, TestWebsiteHandler::$responses);
    self::assertTrue(RequestProbe::$protectedOnRequest);
    $cacheControl = (string) $this->client->getResponse()->headers->get('Cache-Control');
    self::assertStringContainsString('private', $cacheControl);
    self::assertStringNotContainsString('public', $cacheControl);
  }

  public function testARedirectionAskedByTheHandler(): void
  {
    $page = $this->page('Redirect', TestWebsiteHandler::KEYNAME_REDIRECT);

    $this->client->request('GET', '/'.$this->urlOf($page)->getPath());

    self::assertResponseStatusCodeSame(302);
    self::assertSame('/elsewhere', $this->client->getResponse()->headers->get('Location'));
  }

  /**
   * The handler is a shared service: its state is forgotten between two requests (kernel.reset, given to the handlers
   * of the application by the autoconfiguration).
   */
  public function testTheHandlersAreResetBetweenTwoRequests(): void
  {
    $first = $this->page('First', 'first');
    $second = $this->page('Second', 'second');
    $firstPath = $this->urlOf($first)->getPath();
    $secondPath = $this->urlOf($second)->getPath();

    $crawler = $this->client->request('GET', '/'.$firstPath);
    self::assertSame('', $this->main($crawler)->attr('data-previous-page'));

    $crawler = $this->client->request('GET', '/'.$secondPath);
    self::assertResponseIsSuccessful();
    self::assertSame('second', $this->main($crawler)->attr('data-page'));
    self::assertSame('', $this->main($crawler)->attr('data-previous-page'), 'The page of the previous request is forgotten.');
  }

  /**
   * The handler is reset at the start of each request by the website itself (a shared service: a state left by a
   * previous request, a sub-request or a worker without kernel.reset is never used).
   */
  public function testTheHandlerIsResetAtTheStartOfEachRequest(): void
  {
    $page = $this->page('About us', 'about');
    $path = $this->urlOf($page)->getPath();
    // No request yet: the services of the kernel are not reset before this one
    $handler = static::getContainer()->get(WebsiteHandlerPass::DEFAULT_HANDLER_ALIAS);
    self::assertInstanceOf(WebsiteHandlerInterface::class, $handler);
    $handler->setRedirectUrl('/stale');

    $crawler = $this->client->request('GET', '/'.$path);

    self::assertResponseIsSuccessful('The redirection left in the handler is forgotten.');
    self::assertSame('about', $this->main($crawler)->attr('data-page'));
  }

  /**
   * protect
   * Protects the URL of a page (seo-bundle): with a password list, or for the role of the protection only.
   *
   * @param Page $page
   * @param bool $withPassword
   *
   * @return string The path of the URL
   */
  private function protect(Page $page, bool $withPassword): string
  {
    $url = $this->urlOf($page);
    $url->setAccess(UrlAccess::Protected);
    if ($withPassword)
    {
      $passwordList = new PasswordList();
      $passwordList->setName('Members');
      $password = new Password();
      $password->setLabel('Member')->setPlainPassword('secret');
      $passwordList->addPassword($password);
      $this->doctrine()->persist($passwordList);
      $url->addPasswordList($passwordList);
    }
    $this->doctrine()->flush();
    $path = $url->getPath();
    $this->doctrine()->clear();

    return (string) $path;
  }

  /**
   * main
   * The element of the page rendered by the template of the test application.
   *
   * @param Crawler $crawler
   *
   * @return Crawler
   */
  private function main(Crawler $crawler): Crawler
  {
    $main = $crawler->filter('main[data-page]');
    self::assertCount(1, $main, 'The template of the pages of the test application.');

    return $main;
  }
}
