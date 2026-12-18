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

namespace Austral\WebsiteBundle\Tests\Listener;

use Austral\Contracts\Enum\PublicationStatus;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Enum\UrlAccess;
use Austral\WebsiteBundle\EventSubscriber\WebsiteHttpEventSubscriber;
use Austral\WebsiteBundle\Listener\ErrorPageListener;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Config;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The error pages of the website in the test application: the page "error-<status code>" then "error", of the domain
 * or of all the domains, the fallback page @AustralWebsite/error/error.html.twig, the logs of the exceptions answered
 * by an error page (the ErrorListener of Symfony is not called any more for them).
 */
#[CoversClass(ErrorPageListener::class)]
final class ErrorPageTest extends WebsiteWebTestCase
{
  /**
   * Prefix of the log of an exception (ErrorPageListener and ErrorListener of Symfony).
   */
  private const string LOG_EXCEPTION = 'Uncaught PHP Exception';

  public function testThePageOfTheStatusCode(): void
  {
    $this->page('Page not found', 'error-404');
    $this->page('Error', 'error');

    $crawler = $this->client->request('GET', '/unknown-page');

    self::assertResponseStatusCodeSame(404, 'The status code of the error is kept.');
    self::assertSame('error-404', $crawler->filter('main[data-page]')->attr('data-page'));
    self::assertSame('404', $crawler->filter('main[data-page]')->attr('data-status-code'));
    $this->assertIsAnErrorPage();
  }

  public function testThePageOfAllTheStatusCodes(): void
  {
    $this->page('Error', 'error');

    $crawler = $this->client->request('GET', '/unknown-page');

    self::assertResponseStatusCodeSame(404);
    self::assertSame('error', $crawler->filter('main[data-page]')->attr('data-page'));
    $this->assertIsAnErrorPage();
  }

  public function testAGoneRedirectionShowsThePage410(): void
  {
    $this->page('Gone', 'error-410');
    $this->redirection('removed', 'removed', RedirectionInterface::STATUS_CODE_GONE);

    $crawler = $this->client->request('GET', '/removed');

    self::assertResponseStatusCodeSame(410);
    self::assertSame('error-410', $crawler->filter('main[data-page]')->attr('data-page'));
  }

  public function testAnErrorPageMustBePublished(): void
  {
    $page = $this->page('Page not found', 'error-404');
    $this->setStatus($page, PublicationStatus::Unpublished);

    $crawler = $this->client->request('GET', '/unknown-page');

    self::assertResponseStatusCodeSame(404);
    self::assertCount(0, $crawler->filter('main[data-page]'), 'No published error page: the 404 of Symfony.');
  }

  /**
   * A protected error page is never shown (its content is reserved): the next error page is.
   */
  public function testAProtectedErrorPageIsIgnored(): void
  {
    $this->protect($this->page('Page not found', 'error-404'));
    $this->page('Error', 'error');

    $crawler = $this->client->request('GET', '/unknown-page');

    self::assertResponseStatusCodeSame(404);
    self::assertSame('error', $crawler->filter('main[data-page]')->attr('data-page'));
    $this->assertIsAnErrorPage();
  }

  public function testAnErrorOfTheApplicationWithAProtectedErrorPageShowsTheFallbackPage(): void
  {
    $this->protect($this->page('Error', 'error'));

    $crawler = $this->client->request('GET', '/_boom');

    self::assertResponseStatusCodeSame(500);
    self::assertCount(0, $crawler->filter('main[data-page]'));
    $this->assertIsTheFallbackPage($crawler, '500');
  }

  public function testANotFoundWithoutErrorPageIsLeftToSymfony(): void
  {
    $crawler = $this->client->request('GET', '/unknown-page');

    self::assertResponseStatusCodeSame(404);
    self::assertCount(0, $crawler->filter('main[data-page]'));
    self::assertResponseNotHasHeader('X-Robots-Tag');
  }

  /**
   * The page of the domain first, then the page of all the domains ("for-all-domains").
   */
  public function testThePageOfTheDomainBeforeThePageOfAllTheDomains(): void
  {
    $domain = $this->domain('localhost', ['isMaster' => true]);
    $this->page('Error of all the domains', 'error', ['domainId' => DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS]);
    $this->page('Not found of all the domains', 'error-404', ['domainId' => DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS]);
    $this->page('Not found of the domain', 'error-404', ['domainId' => $domain->getId()]);

    $crawler = $this->client->request('GET', '/unknown-page');

    self::assertResponseStatusCodeSame(404);
    self::assertSame('Not found of the domain', trim($crawler->filter('h1')->text()));

    $this->redirection('removed', 'removed', RedirectionInterface::STATUS_CODE_GONE, $domain->getId());
    $crawler = $this->client->request('GET', '/removed');

    self::assertResponseStatusCodeSame(410);
    self::assertSame('Error of all the domains', trim($crawler->filter('h1')->text()), 'The page "error" of all the domains.');
  }

  public function testAnErrorOfTheApplicationWithoutErrorPageShowsTheFallbackPage(): void
  {
    $crawler = $this->client->request('GET', '/_boom');

    self::assertResponseStatusCodeSame(500);
    $this->assertIsTheFallbackPage($crawler, '500');
    $this->assertIsAnErrorPage();
  }

  /**
   * An error of the application answered by the website is logged once, as critical, with its class.
   */
  public function testAnErrorOfTheApplicationIsLoggedAsCritical(): void
  {
    $this->client->request('GET', '/_boom');

    self::assertResponseStatusCodeSame(500);
    $records = $this->exceptionRecords();
    self::assertCount(1, $records, 'Logged once: by the website, not again by Symfony.');
    self::assertSame('critical', $records[0]['level']);
    self::assertSame(\RuntimeException::class, $records[0]['context']['class'] ?? null);
  }

  /**
   * A 404 served by an error page is logged once, as an error (as the ErrorListener of Symfony).
   */
  public function testANotFoundServedByAnErrorPageIsLoggedAsError(): void
  {
    $this->page('Page not found', 'error-404');

    $this->client->request('GET', '/unknown-page');

    self::assertResponseStatusCodeSame(404);
    $records = $this->exceptionRecords();
    self::assertCount(1, $records, 'Logged once: by the website, not again by Symfony.');
    self::assertSame('error', $records[0]['level']);
    self::assertSame([], $this->logger()->messages('critical', self::LOG_EXCEPTION));
  }

  public function testAnErrorOfTheApplicationShowsThePageError(): void
  {
    $this->page('Error', 'error');

    $crawler = $this->client->request('GET', '/_boom');

    self::assertResponseStatusCodeSame(500);
    self::assertSame('error', $crawler->filter('main[data-page]')->attr('data-page'));
  }

  /**
   * An error page that cannot be rendered (its template fails): the fallback page with the status code of the error,
   * and the failure in the logs.
   */
  public function testAnErrorPageThatCannotBeRenderedShowsTheFallbackPage(): void
  {
    $this->page('Page not found', 'error-404', ['template' => 'broken']);

    $crawler = $this->client->request('GET', '/unknown-page');

    self::assertResponseStatusCodeSame(404);
    self::assertCount(0, $crawler->filter('main[data-page]'));
    $this->assertIsTheFallbackPage($crawler, '404');
    $this->assertIsAnErrorPage();
    self::assertCount(1, $this->logger()->messages('error', 'The error page {status_code} of the website cannot be rendered'));
  }

  public function testTheVariablesOfTheWebsiteAreReplacedInTheErrorPages(): void
  {
    $this->page('Error', 'error');
    $config = new Config();
    $config->setCurrentLanguage(self::LANGUAGE);
    $config->setKeyname('site')->setName('Site')->setType('text');
    $config->setContentText('Austral');
    $this->doctrine()->persist($config);
    $this->doctrine()->flush();

    $crawler = $this->client->request('GET', '/unknown-page');

    self::assertResponseStatusCodeSame(404);
    self::assertSame('Austral', trim($crawler->filter('[data-variable="site"]')->text()));
  }

  /**
   * protect
   * Protects the URL of a page (seo-bundle).
   *
   * @param object $page
   *
   * @return void
   */
  private function protect(object $page): void
  {
    $url = $this->urlOf($page);
    $url->setAccess(UrlAccess::Protected);
    $this->doctrine()->flush();
    $this->doctrine()->clear();
  }

  /**
   * exceptionRecords
   * The logs of the exceptions (ErrorPageListener or ErrorListener of Symfony), whatever their level.
   *
   * @return list<array{level: string, message: string, context: array<mixed>}>
   */
  private function exceptionRecords(): array
  {
    return array_values(array_filter($this->logger()->records, static fn (array $record): bool => str_starts_with($record['message'], self::LOG_EXCEPTION)));
  }

  /**
   * assertIsAnErrorPage
   * An error page rendered by the website: private and not indexed.
   *
   * @return void
   */
  private function assertIsAnErrorPage(): void
  {
    self::assertResponseHeaderSame('X-Robots-Tag', WebsiteHttpEventSubscriber::ROBOTS_NOINDEX);
    self::assertStringContainsString('private', (string) $this->client->getResponse()->headers->get('Cache-Control'));
  }

  /**
   * assertIsTheFallbackPage
   * The fallback page of the bundle: standalone, not indexed, with the status code and the inline CSS with the nonce of
   * the Content Security Policy.
   *
   * @param Crawler $crawler
   * @param string  $statusCode
   *
   * @return void
   */
  private function assertIsTheFallbackPage(Crawler $crawler, string $statusCode): void
  {
    self::assertStringContainsString($statusCode, $crawler->filter('main')->text());
    self::assertSame('noindex, nofollow', $crawler->filter('meta[name="robots"]')->attr('content'));
    self::assertCount(1, $crawler->filter('style[nonce]'));
  }
}
