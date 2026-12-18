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

namespace Austral\WebsiteBundle\Controller;

use Austral\HttpBundle\Controller\HttpController;
use Symfony\Component\HttpFoundation\Response;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

/**
 * Austral Website Controller.
 *
 * Renders the template of the page prepared by the request processor and the handler (HttpListener gives the template
 * parameters to the controller on kernel.controller). Routes austral_website_homepage and austral_website_page, and
 * the routes of the application with _austral_http_event.
 *
 * @extends HttpController<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class WebsiteController extends HttpController
{
  /**
   * homepage
   * The homepage (path "/").
   *
   * @return Response
   *
   * @throws LoaderError
   * @throws RuntimeError
   * @throws SyntaxError
   */
  public function homepage(): Response
  {
    return $this->renderPage();
  }

  /**
   * page
   * A page of the website (path "/{slug}").
   *
   * @return Response
   *
   * @throws LoaderError
   * @throws RuntimeError
   * @throws SyntaxError
   */
  public function page(): Response
  {
    return $this->renderPage();
  }

  /**
   * renderPage
   * The template of the request with its variables; the redirection asked by the handler.
   *
   * @return Response
   *
   * @throws LoaderError
   * @throws RuntimeError
   * @throws SyntaxError
   * @throws \LogicException when the request was not prepared by the website (no template)
   */
  protected function renderPage(): Response
  {
    $handler = $this->handlerManager;
    if (null !== $handler && null !== ($redirectUrl = $handler->getRedirectUrl()))
    {
      return $this->redirect($redirectUrl, $handler->getRedirectStatus());
    }
    $path = $this->templateParameters?->getPath();
    if (null === $this->templateParameters || null === $path)
    {
      throw new \LogicException('The request has no template: its route needs the default "_austral_http_event" of the website.');
    }

    return $this->render($path, $this->templateParameters->__serialize());
  }
}
