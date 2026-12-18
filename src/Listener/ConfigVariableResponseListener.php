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
use Austral\WebsiteBundle\Config\ConfigVariableReplacer;
use Austral\WebsiteBundle\Event\WebsiteHttpEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Austral Config Variable Response Listener.
 *
 * Listener of austral.event.http.website.response (after WebsiteHttpEventSubscriber): the variables of the website are
 * replaced in the HTML response of the main request of a page of the website, error pages included
 * (ConfigVariableReplacer). The admin and the other routes are never changed.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ConfigVariableResponseListener
{
  /**
   * ConfigVariableResponseListener constructor
   *
   * @param ConfigVariableReplacer $configVariableReplacer
   */
  public function __construct(private readonly ConfigVariableReplacer $configVariableReplacer)
  {
  }

  /**
   * onResponse
   *
   * @param HttpEventInterface<object> $httpEvent
   *
   * @return void
   *
   * @throws \Exception
   */
  public function onResponse(HttpEventInterface $httpEvent): void
  {
    $kernelEvent = $httpEvent->getKernelEvent();
    if ($httpEvent instanceof WebsiteHttpEvent && $kernelEvent instanceof ResponseEvent && $kernelEvent->isMainRequest())
    {
      $this->configVariableReplacer->replaceResponse($kernelEvent->getResponse());
    }
  }
}
