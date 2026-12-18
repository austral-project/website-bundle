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

namespace Austral\WebsiteBundle\Tests\Fixtures\Handler;

use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\Handler\WebsiteHandler;
use Symfony\Component\HttpFoundation\Response;

/**
 * Handler of the test application (austral_website.handler), registered with autoconfiguration: it records the steps
 * called and keeps a state of the request (forgotten by reset(), tag kernel.reset given by the autoconfiguration).
 */
class TestWebsiteHandler extends WebsiteHandler
{
  /**
   * Key of the page whose handler asks a redirection.
   */
  public const string KEYNAME_REDIRECT = 'redirect-me';

  /**
   * Steps called, in order, since the last clear (static: the handler is a service of the container).
   *
   * @var list<string>
   */
  public static array $calls = [];

  /**
   * Number of calls of executeResponse() since the last clear.
   *
   * @var int
   */
  public static int $responses = 0;

  /**
   * Whether executeResponse() makes the response public (a handler that caches its pages).
   *
   * @var bool
   */
  public static bool $publicResponse = false;

  /**
   * State of the request: the id of the last page handled.
   *
   * @var string|null
   */
  protected ?string $lastPageId = null;

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    parent::reset();
    $this->lastPageId = null;
  }

  /**
   * {@inheritDoc}
   */
  public function executeResponse(Response $response): void
  {
    ++self::$responses;
    if (self::$publicResponse)
    {
      $response->setPublic();
      $response->setMaxAge(3600);
    }
  }

  /**
   * {@inheritDoc}
   */
  protected function pageBefore(): void
  {
    self::$calls[] = 'pageBefore';
    $this->templateParameters?->addParameters('handler', 'default');
    $this->templateParameters?->addParameters('previousPageId', $this->lastPageId ?? '');
    $this->lastPageId = $this->page?->getId();
  }

  /**
   * initPageEntityPage
   * Called by page() for an object of the class Page.
   *
   * @return void
   */
  protected function initPageEntityPage(): void
  {
    self::$calls[] = 'initPageEntityPage';
  }

  /**
   * initPageEntityArticle
   * Called by page() for an object of the class Article.
   *
   * @return void
   */
  protected function initPageEntityArticle(): void
  {
    self::$calls[] = 'initPageEntityArticle';
  }

  /**
   * {@inheritDoc}
   */
  protected function init(): void
  {
    self::$calls[] = 'init';
  }

  /**
   * {@inheritDoc}
   */
  protected function pageAfter(): void
  {
    self::$calls[] = 'pageAfter';
    if ($this->page instanceof PageInterface && self::KEYNAME_REDIRECT === $this->page->getKeyname())
    {
      $this->setRedirectUrl('/elsewhere');
      $this->setRedirectStatus(302);
    }
  }

  /**
   * step
   * Handler method of the route of the application /{slug}/etape (_handler_method).
   *
   * @return void
   */
  protected function step(): void
  {
    self::$calls[] = 'step';
    $this->templateParameters?->addParameters('handler', 'step');
  }

  /**
   * boom
   * Handler method of the route /_boom: an error of the application.
   *
   * @return void
   *
   * @throws \RuntimeException
   */
  protected function boom(): void
  {
    throw new \RuntimeException('Boom.');
  }
}
