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

use Austral\HttpBundle\Event\HttpEvent;
use Austral\WebsiteBundle\Error\ErrorPageRenderer;
use Austral\WebsiteBundle\Event\WebsiteHttpEvent;
use Austral\WebsiteBundle\EventSubscriber\WebsiteHttpEventSubscriber;
use Austral\WebsiteBundle\Listener\ErrorPageListener;
use Austral\WebsiteBundle\Tests\Fixtures\MemoryLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\InsufficientAuthenticationException;
use Symfony\Component\Security\Core\Exception\LazyResponseException;
use Symfony\Component\Security\Core\Exception\LogoutException;

/**
 * ErrorPageListener: the cases where the error is left to Symfony without rendering anything (the environment "dev",
 * an exception of the security left to the firewall, even wrapped in another one, a sub-request, a request that is not a
 * request of the website), the response of an error page (status code and headers of the exception, private, not
 * indexed), the fallback page, the failures of the rendering and the logs.
 */
#[CoversClass(ErrorPageListener::class)]
final class ErrorPageListenerTest extends TestCase
{
  /**
   * Prefix of the log of the exception answered by an error page.
   */
  private const string LOG_EXCEPTION = 'Uncaught PHP Exception';

  /**
   * Logger of the listener.
   *
   * @var MemoryLogger
   */
  private MemoryLogger $logger;

  protected function setUp(): void
  {
    $this->logger = new MemoryLogger();
  }

  public function testNothingIsDoneInTheEnvironmentDev(): void
  {
    $event = $this->exceptionEvent(new \RuntimeException('Boom.'));

    $this->listener('dev', $this->rendererNeverCalled())->onException($this->websiteEvent($event));

    self::assertNull($event->getResponse());
    self::assertSame([], $this->logger->records);
  }

  /**
   * The exceptions of the security are left to the firewall (login page, access denied).
   *
   * @return iterable<string, array{\Throwable}>
   */
  public static function securityExceptions(): iterable
  {
    yield 'access denied' => [new AccessDeniedException()];
    yield 'authentication' => [new AuthenticationException()];
    yield 'insufficient authentication' => [new InsufficientAuthenticationException()];
    yield 'lazy response' => [new LazyResponseException(new Response('', 302))];
    yield 'logout' => [new LogoutException()];
    yield 'access denied wrapped' => [new \RuntimeException('Wrapped.', 0, new AccessDeniedException())];
    yield 'authentication wrapped twice' => [new \LogicException('Outer.', 0, new \RuntimeException('Inner.', 0, new AuthenticationException()))];
  }

  #[DataProvider('securityExceptions')]
  public function testTheExceptionsOfTheSecurityAreLeftToTheFirewall(\Throwable $exception): void
  {
    $event = $this->exceptionEvent($exception);

    $this->listener('prod', $this->rendererNeverCalled())->onException($this->websiteEvent($event));

    self::assertNull($event->getResponse());
    self::assertSame([], $this->logger->records);
  }

  public function testASubRequestIsIgnored(): void
  {
    $event = $this->exceptionEvent(new NotFoundHttpException(), HttpKernelInterface::SUB_REQUEST);

    $this->listener('prod', $this->rendererNeverCalled())->onException($this->websiteEvent($event));

    self::assertNull($event->getResponse());
  }

  public function testAnotherHttpEventIsIgnored(): void
  {
    $event = $this->exceptionEvent(new NotFoundHttpException());
    $httpEvent = new class extends HttpEvent {
    };
    $httpEvent->setKernelEvent($event);

    $this->listener('prod', $this->rendererNeverCalled())->onException($httpEvent);

    self::assertNull($event->getResponse());
  }

  /**
   * The environments where the error pages are looked for.
   *
   * @return iterable<string, array{string}>
   */
  public static function renderedEnvironments(): iterable
  {
    yield 'prod' => ['prod'];
    yield 'test' => ['test'];
  }

  /**
   * Outside of the environment "dev", the error page is looked for; a 404 without error page is left to Symfony (and
   * logged by Symfony, not here).
   */
  #[DataProvider('renderedEnvironments')]
  public function testANotFoundWithoutErrorPageIsLeftToSymfony(string $environment): void
  {
    $renderer = $this->createMock(ErrorPageRenderer::class);
    $renderer->expects(self::once())->method('renderErrorPage')->with(self::isInstanceOf(WebsiteHttpEvent::class), self::isInstanceOf(Request::class), 404)->willReturn(null);
    $renderer->expects(self::never())->method('renderFallback');
    $event = $this->exceptionEvent(new NotFoundHttpException());

    $this->listener($environment, $renderer)->onException($this->websiteEvent($event));

    self::assertNull($event->getResponse());
    self::assertSame([], $this->logger->records);
  }

  /**
   * The error page keeps the status code and the headers of the exception, is private and not indexed; the exception
   * is logged (error for a status code under 500), as the ErrorListener of Symfony would.
   */
  public function testTheResponseOfAnErrorPage(): void
  {
    $renderer = $this->createMock(ErrorPageRenderer::class);
    $renderer->expects(self::once())->method('renderErrorPage')->willReturn('<main>Not found</main>');
    $renderer->expects(self::never())->method('renderFallback');
    $event = $this->exceptionEvent(new NotFoundHttpException('No page.', null, 0, ['X-Error' => 'page']));

    $this->listener('prod', $renderer)->onException($this->websiteEvent($event));

    $response = $event->getResponse();
    self::assertNotNull($response);
    self::assertSame(404, $response->getStatusCode());
    self::assertSame('<main>Not found</main>', $response->getContent());
    self::assertSame('page', $response->headers->get('X-Error'));
    self::assertSame(WebsiteHttpEventSubscriber::ROBOTS_NOINDEX, $response->headers->get('X-Robots-Tag'));
    self::assertTrue($response->headers->hasCacheControlDirective('private'));
    self::assertCount(1, $this->logger->messages('error', self::LOG_EXCEPTION));
    self::assertSame(NotFoundHttpException::class, $this->logger->records[0]['context']['class'] ?? null);
    self::assertSame([], $this->logger->messages('critical'));
  }

  /**
   * An error of the application (not an HTTP exception) without error page: the fallback page with a 500, the
   * exception logged as critical.
   */
  public function testAnErrorOfTheApplicationWithoutErrorPageShowsTheFallbackPage(): void
  {
    $renderer = $this->createMock(ErrorPageRenderer::class);
    $renderer->expects(self::once())->method('renderErrorPage')->willReturn(null);
    $renderer->expects(self::once())->method('renderFallback')->with(self::isInstanceOf(Request::class), 500)->willReturn('<main>500</main>');
    $event = $this->exceptionEvent(new \RuntimeException('Boom.'));

    $this->listener('prod', $renderer)->onException($this->websiteEvent($event));

    $response = $event->getResponse();
    self::assertNotNull($response);
    self::assertSame(500, $response->getStatusCode());
    self::assertSame('<main>500</main>', $response->getContent());
    self::assertSame(WebsiteHttpEventSubscriber::ROBOTS_NOINDEX, $response->headers->get('X-Robots-Tag'));
    self::assertCount(1, $this->logger->messages('critical', self::LOG_EXCEPTION));
    self::assertSame(\RuntimeException::class, $this->logger->records[0]['context']['class'] ?? null);
  }

  /**
   * An error page that cannot be rendered: the failure is logged, the fallback page is shown with the status code of
   * the exception.
   */
  public function testAnErrorPageThatCannotBeRenderedShowsTheFallbackPage(): void
  {
    $renderer = $this->createMock(ErrorPageRenderer::class);
    $renderer->expects(self::once())->method('renderErrorPage')->willThrowException(new \LogicException('Broken template.'));
    $renderer->expects(self::once())->method('renderFallback')->with(self::isInstanceOf(Request::class), 404)->willReturn('<main>404</main>');
    $event = $this->exceptionEvent(new NotFoundHttpException());

    $this->listener('prod', $renderer)->onException($this->websiteEvent($event));

    $response = $event->getResponse();
    self::assertNotNull($response);
    self::assertSame(404, $response->getStatusCode());
    self::assertSame('<main>404</main>', $response->getContent());
    self::assertCount(1, $this->logger->messages('error', 'The error page {status_code} of the website cannot be rendered'));
    self::assertCount(1, $this->logger->messages('error', self::LOG_EXCEPTION));
  }

  /**
   * When the fallback page cannot be rendered either, the error is left to Symfony (which logs the exception): only
   * the failures are logged here.
   */
  public function testAFallbackPageThatCannotBeRenderedLeavesTheErrorToSymfony(): void
  {
    $renderer = $this->createMock(ErrorPageRenderer::class);
    $renderer->expects(self::once())->method('renderErrorPage')->willReturn(null);
    $renderer->expects(self::once())->method('renderFallback')->willThrowException(new \RuntimeException('Twig is down.'));
    $event = $this->exceptionEvent(new \RuntimeException('Boom.'));

    $this->listener('prod', $renderer)->onException($this->websiteEvent($event));

    self::assertNull($event->getResponse());
    self::assertCount(1, $this->logger->messages('error', 'The fallback error page of the website cannot be rendered'));
    self::assertSame([], $this->logger->messages('critical', self::LOG_EXCEPTION));
  }

  /**
   * The logger is optional.
   */
  public function testWithoutLogger(): void
  {
    $renderer = $this->createMock(ErrorPageRenderer::class);
    $renderer->expects(self::once())->method('renderErrorPage')->willThrowException(new \LogicException('Broken template.'));
    $renderer->expects(self::once())->method('renderFallback')->willReturn('<main>500</main>');
    $event = $this->exceptionEvent(new \RuntimeException('Boom.'));

    new ErrorPageListener($renderer, 'prod')->onException($this->websiteEvent($event));

    self::assertSame(500, $event->getResponse()?->getStatusCode());
  }

  /**
   * listener
   *
   * @param string            $environment
   * @param ErrorPageRenderer $renderer
   *
   * @return ErrorPageListener
   */
  private function listener(string $environment, ErrorPageRenderer $renderer): ErrorPageListener
  {
    return new ErrorPageListener($renderer, $environment, $this->logger);
  }

  /**
   * rendererNeverCalled
   * A renderer that must not render anything.
   *
   * @return ErrorPageRenderer
   */
  private function rendererNeverCalled(): ErrorPageRenderer
  {
    $renderer = $this->createMock(ErrorPageRenderer::class);
    $renderer->expects(self::never())->method('renderErrorPage');
    $renderer->expects(self::never())->method('renderFallback');

    return $renderer;
  }

  /**
   * exceptionEvent
   *
   * @param \Throwable $throwable
   * @param int        $requestType
   *
   * @return ExceptionEvent
   */
  private function exceptionEvent(\Throwable $throwable, int $requestType = HttpKernelInterface::MAIN_REQUEST): ExceptionEvent
  {
    return new ExceptionEvent($this->createStub(HttpKernelInterface::class), Request::create('/unknown'), $requestType, $throwable);
  }

  /**
   * websiteEvent
   *
   * @param ExceptionEvent $event
   *
   * @return WebsiteHttpEvent
   */
  private function websiteEvent(ExceptionEvent $event): WebsiteHttpEvent
  {
    $httpEvent = new WebsiteHttpEvent();
    $httpEvent->setKernelEvent($event);

    return $httpEvent;
  }
}
