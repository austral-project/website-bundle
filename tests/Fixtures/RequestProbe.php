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

use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Listener\ProtectionListener;
use Austral\SeoBundle\Routing\UrlResolver;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Listener of kernel.request (last) and kernel.controller of the test application: what the website leaves in the
 * request at the end of kernel.request (the mark of a protected URL, ProtectionListener::PROTECTED_ATTRIBUTE) and
 * what seo-bundle finds in it when the controller is chosen (the URL of the page, UrlResolver::REQUEST_ATTRIBUTE).
 */
final class RequestProbe
{
  /**
   * Path of the URL found in the request on kernel.controller, null when there was none.
   *
   * @var string|null
   */
  public static ?string $urlPath = null;

  /**
   * Whether kernel.controller was dispatched for the main request.
   *
   * @var bool
   */
  public static bool $called = false;

  /**
   * Whether the request was marked protected at the end of kernel.request.
   *
   * @var bool
   */
  public static bool $protectedOnRequest = false;

  /**
   * clear
   *
   * @return void
   */
  public static function clear(): void
  {
    self::$urlPath = null;
    self::$called = false;
    self::$protectedOnRequest = false;
  }

  /**
   * onRequest
   *
   * @param RequestEvent $event
   *
   * @return void
   */
  public function onRequest(RequestEvent $event): void
  {
    if ($event->isMainRequest())
    {
      self::$protectedOnRequest = true === $event->getRequest()->attributes->get(ProtectionListener::PROTECTED_ATTRIBUTE);
    }
  }

  /**
   * onController
   *
   * @param ControllerEvent $event
   *
   * @return void
   */
  public function onController(ControllerEvent $event): void
  {
    if (!$event->isMainRequest())
    {
      return;
    }
    self::$called = true;
    $urlParameter = $event->getRequest()->attributes->get(UrlResolver::REQUEST_ATTRIBUTE);
    self::$urlPath = $urlParameter instanceof UrlParameterInterface ? $urlParameter->getPath() : null;
  }
}
