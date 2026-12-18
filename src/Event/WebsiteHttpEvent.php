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

namespace Austral\WebsiteBundle\Event;

use Austral\HttpBundle\Event\HttpEvent;

/**
 * Austral Website Http Event.
 *
 * HTTP event of the routes of the website (route attribute _austral_http_event): the HttpListener of http-bundle
 * dispatches it with the names below (the initialisation and the end of the request keep the names of http-bundle).
 *
 * @extends HttpEvent<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class WebsiteHttpEvent extends HttpEvent
{
  /**
   * Event of kernel.request (priority 30 of http-bundle) for the requests of the website.
   */
  public const string EVENT_AUSTRAL_HTTP_REQUEST_INITIALISE = 'austral.event.http.website.request.initialise';

  /**
   * Event of kernel.request (after the router and the firewall) for the requests of the website.
   */
  public const string EVENT_AUSTRAL_HTTP_REQUEST = 'austral.event.http.website.request';

  /**
   * Event of kernel.controller for the requests of the website.
   */
  public const string EVENT_AUSTRAL_HTTP_CONTROLLER = 'austral.event.http.website.controller';

  /**
   * Event of kernel.response (priority -2048 of http-bundle) for the requests of the website.
   */
  public const string EVENT_AUSTRAL_HTTP_RESPONSE = 'austral.event.http.website.response';

  /**
   * Event of kernel.exception (priority 2048 of http-bundle) for the requests of the website.
   */
  public const string EVENT_AUSTRAL_HTTP_EXCEPTION = 'austral.event.http.website.exception';
}
