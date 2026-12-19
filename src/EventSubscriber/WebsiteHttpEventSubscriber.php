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

namespace Austral\WebsiteBundle\EventSubscriber;

use Austral\HttpBundle\Event\Interfaces\HttpEventInterface;
use Austral\HttpBundle\EventSubscriber\HttpEventSubscriber;
use Austral\ToolsBundle\Configuration\ConfigurationInterface;
use Austral\ToolsBundle\Services\Debug;
use Austral\WebsiteBundle\Event\WebsiteHttpEvent;
use Austral\WebsiteBundle\Handler\WebsiteHandlerInterface;
use Austral\WebsiteBundle\Request\WebsiteRequestProcessor;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Austral Website Http Event Subscriber.
 *
 * The HTTP events of the main requests of the website (WebsiteHttpEvent, dispatched by the HttpListener of
 * http-bundle; never for a sub-request):
 * - austral.event.http.request.initialise (a WebsiteHttpEvent only): security headers of the context "website"
 *   (content_security_policy.website and security_headers.website of http-bundle, merged with default);
 * - austral.event.http.website.request: the request is prepared by WebsiteRequestProcessor (host, URL, object,
 *   handler, template); a redirection ends it;
 * - austral.event.http.website.response (priority -2048 in http-bundle, after the ProtectionListener of seo-bundle):
 *   the redirection asked by the handler after the controller, the hook executeResponse() of the handler (only when
 *   its method has been executed: not for a protected URL that the visitor does not open), then a draft page is
 *   private and not indexed (Cache-Control: private, X-Robots-Tag: noindex) and a protected URL is private again
 *   (Cache-Control: private, whatever executeResponse() did).
 * The variables of the website are replaced in the response by ConfigVariableResponseListener, the error pages are
 * rendered by ErrorPageListener.
 *
 * @extends HttpEventSubscriber<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class WebsiteHttpEventSubscriber extends HttpEventSubscriber
{
  /**
   * Priority of the listeners (as in 3.1).
   */
  public const int PRIORITY = 1024;

  /**
   * Value of the header X-Robots-Tag of a draft page and of an error page.
   */
  public const string ROBOTS_NOINDEX = 'noindex';

  /**
   * WebsiteHttpEventSubscriber constructor
   *
   * @param ConfigurationInterface  $configuration           The configuration of the website
   * @param Debug                   $debug
   * @param WebsiteRequestProcessor $websiteRequestProcessor
   */
  public function __construct(
    ConfigurationInterface $configuration,
    Debug $debug,
    private readonly WebsiteRequestProcessor $websiteRequestProcessor,
  ) {
    parent::__construct($configuration, $debug);
  }

  /**
   * {@inheritDoc}
   */
  public static function getSubscribedEvents(): array
  {
    return [
      // Dispatched by the HttpListener of http-bundle under the name of the interface, for every HTTP event
      HttpEventInterface::EVENT_AUSTRAL_HTTP_REQUEST_INITIALISE => ['onRequestInitialise', self::PRIORITY],
      WebsiteHttpEvent::EVENT_AUSTRAL_HTTP_REQUEST => ['onRequest', self::PRIORITY],
      WebsiteHttpEvent::EVENT_AUSTRAL_HTTP_RESPONSE => ['onResponse', self::PRIORITY],
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function onRequestInitialise(HttpEventInterface $httpEvent): void
  {
    if (!$httpEvent instanceof WebsiteHttpEvent)
    {
      return;
    }
    $httpEvent->getHttpRequest()?->setSecurityContext('website');
  }

  /**
   * {@inheritDoc}
   *
   * @throws \Exception
   */
  public function onRequest(HttpEventInterface $httpEvent): void
  {
    $kernelEvent = $httpEvent->getKernelEvent();
    if (!$httpEvent instanceof WebsiteHttpEvent || !$kernelEvent instanceof RequestEvent || !$kernelEvent->isMainRequest())
    {
      return;
    }
    $this->debug->stopWatchStart('austral.website.request', 'austral.website.event.subscriber');
    try
    {
      $response = $this->websiteRequestProcessor->process($kernelEvent->getRequest(), static function (WebsiteHandlerInterface $handler) use ($httpEvent): void {
        $httpEvent->setHandler($handler);
      });
      if (null !== $response)
      {
        $kernelEvent->setResponse($response);
      }
    }
    finally
    {
      $this->debug->stopWatchStop('austral.website.request');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function onController(HttpEventInterface $httpEvent): void
  {
  }

  /**
   * {@inheritDoc}
   */
  public function onResponse(HttpEventInterface $httpEvent): void
  {
    $kernelEvent = $httpEvent->getKernelEvent();
    if (!$httpEvent instanceof WebsiteHttpEvent || !$kernelEvent instanceof ResponseEvent || !$kernelEvent->isMainRequest())
    {
      return;
    }
    $handler = $httpEvent->getHandler();
    if ($handler instanceof WebsiteHandlerInterface && null !== ($redirectUrl = $handler->getRedirectUrl()) && !$kernelEvent->getResponse() instanceof RedirectResponse)
    {
      $kernelEvent->setResponse(new RedirectResponse($redirectUrl, $handler->getRedirectStatus()));
    }
    $request = $kernelEvent->getRequest();
    $response = $kernelEvent->getResponse();
    if ($handler instanceof WebsiteHandlerInterface && $this->websiteRequestProcessor->isHandlerExecuted($request))
    {
      $handler->executeResponse($response);
    }
    if ($this->websiteRequestProcessor->isDraft($request))
    {
      $response->setPrivate();
      $response->headers->set('X-Robots-Tag', self::ROBOTS_NOINDEX);
    }
    if ($this->websiteRequestProcessor->isProtected($request))
    {
      $response->setPrivate();
    }
  }

  /**
   * {@inheritDoc}
   */
  public function onException(HttpEventInterface $httpEvent): void
  {
  }
}
