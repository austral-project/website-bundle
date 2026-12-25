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

namespace Austral\WebsiteBundle\Bridge\Admin\Listener;

use Austral\AdminBundle\Module\ModuleResolver;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Page\ListUrlStore;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\WebsiteBundle\Exception\PageHasChildrenException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Page Has Children Listener.
 *
 * A page that has sub-pages is not deleted (PageDeleteListener throws a PageHasChildrenException): on a page of the
 * admin, the error becomes a translated message and the user goes back to the list of the module, instead of an error
 * page. An asynchronous request gets the message in JSON (409), as the actions of admin-bundle answer it in JSON.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PageHasChildrenListener
{
  /**
   * PageHasChildrenListener constructor
   *
   * @param ModuleResolver      $moduleResolver
   * @param ListUrlStore        $listUrls
   * @param TranslatorInterface $translator
   */
  public function __construct(
    private readonly ModuleResolver $moduleResolver,
    private readonly ListUrlStore $listUrls,
    private readonly TranslatorInterface $translator,
  ) {
  }

  /**
   * onException
   *
   * @param ExceptionEvent $event
   *
   * @return void
   */
  public function onException(ExceptionEvent $event): void
  {
    $request = $event->getRequest();
    $exception = $event->getThrowable();
    while (null !== $exception && !$exception instanceof PageHasChildrenException)
    {
      $exception = $exception->getPrevious();
    }
    if (null === $exception || !$request->attributes->has(AdminRouteLoader::ATTRIBUTE_MODULE))
    {
      return;
    }
    $message = $exception->trans($this->translator);
    if ($request->isXmlHttpRequest() || 'json' === $request->getPreferredFormat())
    {
      $event->setResponse(new JsonResponse(['status' => 'refused', 'message' => $message], Response::HTTP_CONFLICT));

      return;
    }
    FormPage::flash($request, 'error', $message);
    $event->setResponse(new RedirectResponse($this->listUrls->back($this->moduleResolver->resolve($request), $request)));
  }
}
