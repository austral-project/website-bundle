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

namespace Austral\WebsiteBundle\Listener;

use Austral\HttpBundle\Event\Interfaces\HttpEventInterface;
use Austral\WebsiteBundle\Error\ErrorPageRenderer;
use Austral\WebsiteBundle\Event\WebsiteHttpEvent;
use Austral\WebsiteBundle\EventSubscriber\WebsiteHttpEventSubscriber;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\LazyResponseException;
use Symfony\Component\Security\Core\Exception\LogoutException;

/**
 * Austral Error Page Listener.
 *
 * Listener of austral.event.http.website.exception (kernel.exception of a main request of the website), outside of the
 * environment "dev":
 * - the page whose key is "error-<status code>", else "error", of the domain of the request or of all the domains,
 *   with a published URL that is not protected, is rendered as a page (ErrorPageRenderer);
 * - without such a page, a 500 (and any error page that cannot be rendered) shows the fallback page
 *
 *   @AustralWebsite/error/error.html.twig;
 * - the response keeps the status code and the headers of the exception, is private and not indexed
 *   (X-Robots-Tag: noindex);
 * - an exception of the security (AccessDeniedException, AuthenticationException, LazyResponseException,
 *   LogoutException of symfony/security-core), the exception itself or one of its previous exceptions, is left to the
 *   firewall (login page, response of the firewall), as its ExceptionListener walks the chain; a failure of the
 *   rendering is logged.
 * A 404 without error page is left to Symfony.
 *
 * The response given stops the event kernel.exception (http-bundle dispatches it at the priority 2048): the
 * ErrorListener of Symfony does not log the exception any more, so it is logged here first as it would (critical for an
 * exception that is not an HTTP one or a status code 500 and more, error for the others), without data of the request.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ErrorPageListener
{
  /**
   * Exceptions of the security left to the firewall.
   *
   * @var list<class-string<\Throwable>>
   */
  private const array SECURITY_EXCEPTIONS = [
    AccessDeniedException::class,
    AuthenticationException::class,
    LazyResponseException::class,
    LogoutException::class,
  ];

  /**
   * ErrorPageListener constructor
   *
   * @param ErrorPageRenderer    $errorPageRenderer
   * @param string               $environment       kernel.environment
   * @param LoggerInterface|null $logger
   */
  public function __construct(
    private readonly ErrorPageRenderer $errorPageRenderer,
    private readonly string $environment,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * onException
   *
   * @param HttpEventInterface<object> $httpEvent
   *
   * @return void
   */
  public function onException(HttpEventInterface $httpEvent): void
  {
    $kernelEvent = $httpEvent->getKernelEvent();
    if ('dev' === $this->environment || !$httpEvent instanceof WebsiteHttpEvent || !$kernelEvent instanceof ExceptionEvent || !$kernelEvent->isMainRequest())
    {
      return;
    }
    $exception = $kernelEvent->getThrowable();
    if ($this->isSecurityException($exception))
    {
      return;
    }
    $statusCode = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : Response::HTTP_INTERNAL_SERVER_ERROR;
    $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
    $request = $kernelEvent->getRequest();

    $content = null;
    $failed = false;
    try
    {
      $content = $this->errorPageRenderer->renderErrorPage($httpEvent, $request, $statusCode);
    }
    catch (\Throwable $throwable)
    {
      $failed = true;
      $this->logger?->error('The error page {status_code} of the website cannot be rendered: {message}', [
        'status_code' => $statusCode,
        'message' => $throwable->getMessage(),
        'exception' => $throwable,
      ]);
    }
    if (null === $content && ($failed || $statusCode >= Response::HTTP_INTERNAL_SERVER_ERROR))
    {
      $content = $this->renderFallback($request, $statusCode);
    }
    if (null === $content)
    {
      return;
    }

    $this->logException($exception);
    $response = new Response($content, $statusCode, $headers);
    $response->setPrivate();
    $response->headers->set('X-Robots-Tag', WebsiteHttpEventSubscriber::ROBOTS_NOINDEX);
    $kernelEvent->setResponse($response);
  }

  /**
   * isSecurityException
   * Whether the exception or one of its previous exceptions is an exception of the security (SECURITY_EXCEPTIONS).
   *
   * @param \Throwable $exception
   *
   * @return bool
   */
  private function isSecurityException(\Throwable $exception): bool
  {
    for ($current = $exception; null !== $current; $current = $current->getPrevious())
    {
      foreach (self::SECURITY_EXCEPTIONS as $securityException)
      {
        if ($current instanceof $securityException)
        {
          return true;
        }
      }
    }

    return false;
  }

  /**
   * logException
   * Logs the exception answered by an error page, as the ErrorListener of Symfony would (it is not called any more):
   * critical for an exception that is not an HTTP one or a status code 500 and more, error for the others (4xx).
   *
   * @param \Throwable $exception
   *
   * @return void
   */
  private function logException(\Throwable $exception): void
  {
    $level = !$exception instanceof HttpExceptionInterface || $exception->getStatusCode() >= Response::HTTP_INTERNAL_SERVER_ERROR ? LogLevel::CRITICAL : LogLevel::ERROR;
    $this->logger?->log($level, 'Uncaught PHP Exception {class}: "{message}" at {file} line {line}', [
      'class' => $exception::class,
      'message' => $exception->getMessage(),
      'file' => $exception->getFile(),
      'line' => $exception->getLine(),
      'exception' => $exception,
    ]);
  }

  /**
   * renderFallback
   * The HTML of the fallback page, null when it cannot be rendered (logged).
   *
   * @param Request $request
   * @param int     $statusCode
   *
   * @return string|null
   */
  private function renderFallback(Request $request, int $statusCode): ?string
  {
    try
    {
      return $this->errorPageRenderer->renderFallback($request, $statusCode);
    }
    catch (\Throwable $throwable)
    {
      $this->logger?->error('The fallback error page of the website cannot be rendered: {message}', [
        'message' => $throwable->getMessage(),
        'exception' => $throwable,
      ]);

      return null;
    }
  }
}
