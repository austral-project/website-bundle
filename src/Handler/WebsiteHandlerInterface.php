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

namespace Austral\WebsiteBundle\Handler;

use Austral\Contracts\Entity\EntityInterface;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\HttpBundle\Handler\Interfaces\HttpHandlerInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Austral Website Handler Interface.
 *
 * The handler of the requests of the website. A service of the application implementing this interface is a handler
 * (autoconfiguration: tag austral_website.handler, kernel.reset): the default one is austral_website.handler, a route
 * chooses another one with its default "_handler" (the attribute "alias" of its tag, or its service id).
 *
 * @extends HttpHandlerInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface WebsiteHandlerInterface extends HttpHandlerInterface
{
  /**
   * Tag of the handlers.
   */
  public const string TAG = 'austral_website.handler';

  /**
   * Handler method of the pages of the website (route attribute "_austral_page" without "_handler_method").
   */
  public const string METHOD_PAGE = 'page';

  /**
   * setHandlerMethod
   * The method of the handler called for the request (executeHandlerMethod()).
   *
   * @param string|null $handlerMethod
   *
   * @return $this
   */
  public function setHandlerMethod(?string $handlerMethod): static;

  /**
   * getHandlerMethod
   *
   * @return string|null
   */
  public function getHandlerMethod(): ?string;

  /**
   * getStatusAccepted
   * The statuses of the URLs the handler displays: published, and draft for the users with the role
   * austral_website.draft_role. The other URLs are not found (404).
   *
   * @return list<PublicationStatus>
   */
  public function getStatusAccepted(): array;

  /**
   * setPage
   * The object of the URL of the request (a page, an object of the application...).
   *
   * @param EntityInterface<object>|null $page
   *
   * @return $this
   */
  public function setPage(?EntityInterface $page): static;

  /**
   * getPage
   *
   * @return EntityInterface<object>|null
   */
  public function getPage(): ?EntityInterface;

  /**
   * setUrlParameter
   * The URL of the request.
   *
   * @param UrlParameterInterface<object>|null $urlParameter
   *
   * @return $this
   */
  public function setUrlParameter(?UrlParameterInterface $urlParameter): static;

  /**
   * getUrlParameter
   *
   * @return UrlParameterInterface<object>|null
   */
  public function getUrlParameter(): ?UrlParameterInterface;

  /**
   * executeResponse
   * Called with the response of the main request of the handler, before the variables of the website are replaced.
   *
   * @param Response $response
   *
   * @return void
   */
  public function executeResponse(Response $response): void;
}
