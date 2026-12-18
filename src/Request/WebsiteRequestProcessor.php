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

namespace Austral\WebsiteBundle\Request;

use Austral\Contracts\Entity\EntityInterface;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\DomainBundle\Services\DomainRedirectResolver;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\SeoBundle\Configuration\SeoConfiguration;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Listener\ProtectionListener;
use Austral\SeoBundle\Protection\ProtectionChecker;
use Austral\SeoBundle\Routing\UrlResolver;
use Austral\SeoBundle\Validator\UrlDestinationRules;
use Austral\WebsiteBundle\Configuration\WebsiteConfiguration;
use Austral\WebsiteBundle\Handler\HandlerLocator;
use Austral\WebsiteBundle\Handler\WebsiteHandlerInterface;
use Austral\WebsiteBundle\Page\PageParentResolver;
use Austral\WebsiteBundle\Template\TemplateParameters;
use Doctrine\ORM\NonUniqueResultException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\GoneHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Austral Website Request Processor.
 *
 * Prepares a main request of the website (route with the default _austral_http_event of WebsiteHttpEvent), on
 * kernel.request after the router and the firewall, before kernel.controller:
 *
 * 1. the host: DomainRedirectResolver of domain-bundle (301 to the master domain or to the redirection of the domain,
 *    404 for an unknown host on a site with several domains);
 * 2. a page of the website (route default _austral_page, path in the attribute "slug", empty for the homepage):
 *    - the URL of the path in the current context (UrlResolver::resolve() of seo-bundle), or its active redirection
 *      (Location "/<destination>" or the absolute URL, its status code; 410: the error page error-410); a
 *      destination that is not a valid internal path nor an absolute URL of an allowed host
 *      (seo.redirection.allowed_domains, UrlDestinationRules) is a 404;
 *    - without URL: the homepage on a domain with a single page (onePage), a 404 otherwise;
 *    - a status the handler does not accept (getStatusAccepted(): published, and draft with the role
 *      austral_website.draft_role) is a 404; a draft shown is private and not indexed (isDraft());
 *    - the object of the URL (UrlResolver::resolveObject(), its translation of the language of the URL), a 404 without
 *      object; the URL is kept in the request for seo-bundle (UrlResolver::setRequestUrlParameter(): protection,
 *      SEO of the page) before kernel.controller;
 *    - the handler of the route (_handler, the default handler otherwise), the template of the object
 *      (getTemplate(), austral_website.templates.<template>.path, the default template otherwise), the parent page
 *      (PageParentResolver) and the method of the route (_handler_method, "page" by default);
 *    - a protected URL is marked at once (ProtectionListener::PROTECTED_ATTRIBUTE of seo-bundle, opened or not): its
 *      response is private; a protected URL that the visitor does not open (ProtectionChecker of seo-bundle) stops
 *      here: the method of the handler is not called, the ProtectionListener of seo-bundle answers on
 *      kernel.controller (form of the password or access denied);
 * 3. another route of the website: the handler, the template named as the method of the route, and its method.
 * Then the method of the handler is called (the request is marked: isHandlerExecuted()); a redirection asked by the
 * handler ends the request. The handler is reset first (a shared service: nothing is kept from a previous request).
 *
 * No state: the request, the handler and the template parameters hold it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class WebsiteRequestProcessor
{
  /**
   * Route attribute of the pages of the website.
   */
  public const string ATTRIBUTE_PAGE = '_austral_page';

  /**
   * Route attribute of the handler (name of its tag or service id).
   */
  public const string ATTRIBUTE_HANDLER = '_handler';

  /**
   * Route attribute of the method of the handler.
   */
  public const string ATTRIBUTE_HANDLER_METHOD = '_handler_method';

  /**
   * Route attribute of the path of the page.
   */
  public const string ATTRIBUTE_SLUG = 'slug';

  /**
   * Request attribute set when the page shown is a draft.
   */
  public const string ATTRIBUTE_DRAFT = '_austral_website_draft';

  /**
   * Request attribute set when the method of the handler has been executed.
   */
  public const string ATTRIBUTE_HANDLER_EXECUTED = '_austral_website_handler_executed';

  /**
   * WebsiteRequestProcessor constructor
   *
   * @param DomainRedirectResolver<object> $domainRedirectResolver
   * @param DomainsManagement<object>      $domainsManagement
   * @param UrlResolver<object>            $urlResolver
   * @param UrlContextProviderInterface    $urlContextProvider
   * @param UrlIndex<object>               $urlIndex
   * @param ProtectionChecker<object>      $protectionChecker
   * @param SeoConfiguration               $seoConfiguration
   * @param HandlerLocator                 $handlerLocator
   * @param TemplateParameters             $templateParameters
   * @param WebsiteConfiguration           $websiteConfiguration
   * @param PageParentResolver             $pageParentResolver
   */
  public function __construct(
    private readonly DomainRedirectResolver $domainRedirectResolver,
    private readonly DomainsManagement $domainsManagement,
    private readonly UrlResolver $urlResolver,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly UrlIndex $urlIndex,
    private readonly ProtectionChecker $protectionChecker,
    private readonly SeoConfiguration $seoConfiguration,
    private readonly HandlerLocator $handlerLocator,
    private readonly TemplateParameters $templateParameters,
    private readonly WebsiteConfiguration $websiteConfiguration,
    private readonly PageParentResolver $pageParentResolver,
  ) {
  }

  /**
   * process
   * Prepares the request: a response when the request ends here (redirection), null when the controller renders the
   * page; the handler of the request is given to $onHandler as soon as it is chosen.
   *
   * @param Request                                 $request
   * @param \Closure(WebsiteHandlerInterface): void $onHandler
   *
   * @return Response|null
   *
   * @throws NotFoundHttpException    when the host, the path, the status or the object is not found
   * @throws GoneHttpException        for a redirection 410
   * @throws NonUniqueResultException
   */
  public function process(Request $request, \Closure $onHandler): ?Response
  {
    $domainRedirect = $this->domainRedirectResolver->resolve($request);
    if (null !== $domainRedirect)
    {
      $domainRedirectUrl = $domainRedirect->url;
      if ($domainRedirect->isNotFound() || null === $domainRedirectUrl)
      {
        throw new NotFoundHttpException(\sprintf('The host "%s" is not a domain of the website.', $request->getHost()));
      }

      return new RedirectResponse($domainRedirectUrl, $domainRedirect->statusCode);
    }

    $handlerName = $request->attributes->get(self::ATTRIBUTE_HANDLER);
    $handler = $this->handlerLocator->get(\is_string($handlerName) ? $handlerName : null);
    // A shared service: nothing is kept from a previous request (worker, sub-request before this one)
    $handler->reset();
    $handler->setTemplateParameters($this->templateParameters);
    $onHandler($handler);

    $handlerMethod = $request->attributes->get(self::ATTRIBUTE_HANDLER_METHOD);
    $handlerMethod = \is_string($handlerMethod) && '' !== $handlerMethod ? $handlerMethod : null;

    if ($request->attributes->getBoolean(self::ATTRIBUTE_PAGE))
    {
      $response = $this->preparePage($request, $handler);
      if (null !== $response)
      {
        return $response;
      }
      $handlerMethod ??= WebsiteHandlerInterface::METHOD_PAGE;
      $urlParameter = $handler->getUrlParameter();
      if (null !== $urlParameter && !$this->isOpened($request, $urlParameter))
      {
        // The ProtectionListener of seo-bundle answers on kernel.controller (form of the password or access denied):
        // the handler is not executed for a visitor who does not open the URL
        $handler->setHandlerMethod($handlerMethod);

        return null;
      }
    }
    else
    {
      $this->templateParameters->setName($handlerMethod ?? 'default')
        ->setPath($this->websiteConfiguration->getTemplatePath($handlerMethod));
    }

    $handler->setHandlerMethod($handlerMethod);
    $handler->executeHandlerMethod();
    $request->attributes->set(self::ATTRIBUTE_HANDLER_EXECUTED, true);

    if (null !== ($redirectUrl = $handler->getRedirectUrl()))
    {
      return new RedirectResponse($redirectUrl, $handler->getRedirectStatus());
    }

    return null;
  }

  /**
   * isDraft
   * Whether the page of the request is a draft (shown to the users with the role austral_website.draft_role).
   *
   * @param Request $request
   *
   * @return bool
   */
  public function isDraft(Request $request): bool
  {
    return true === $request->attributes->get(self::ATTRIBUTE_DRAFT);
  }

  /**
   * isHandlerExecuted
   * Whether the method of the handler has been executed for the request (not for a protected URL that the visitor does
   * not open, nor when the request stopped before: redirection, 404).
   *
   * @param Request $request
   *
   * @return bool
   */
  public function isHandlerExecuted(Request $request): bool
  {
    return true === $request->attributes->get(self::ATTRIBUTE_HANDLER_EXECUTED);
  }

  /**
   * isProtected
   * Whether the URL of the request is protected (ProtectionListener::PROTECTED_ATTRIBUTE of seo-bundle), opened by the
   * visitor or not.
   *
   * @param Request $request
   *
   * @return bool
   */
  public function isProtected(Request $request): bool
  {
    return true === $request->attributes->get(ProtectionListener::PROTECTED_ATTRIBUTE);
  }

  /**
   * preparePage
   * The URL of the path, its object, the template; a response for a redirection of seo-bundle.
   *
   * @param Request                 $request
   * @param WebsiteHandlerInterface $handler
   *
   * @return Response|null
   *
   * @throws NotFoundHttpException
   * @throws GoneHttpException
   * @throws NonUniqueResultException
   */
  private function preparePage(Request $request, WebsiteHandlerInterface $handler): ?Response
  {
    $slug = $request->attributes->get(self::ATTRIBUTE_SLUG);
    $path = \is_scalar($slug) ? (string) $slug : '';

    $resolved = $this->urlResolver->resolve($path);
    if ($resolved instanceof RedirectionInterface)
    {
      return $this->redirection($resolved);
    }
    if (null === $resolved && '' !== trim($path, '/') && true === $this->domainsManagement->getCurrentDomain()?->getOnePage())
    {
      // A site with a single page: every path shows the homepage
      $resolved = $this->urlResolver->resolveUrlParameter('');
    }
    if (!$resolved instanceof UrlParameterInterface)
    {
      throw new NotFoundHttpException(\sprintf('No page for the path "%s".', $path));
    }

    $status = $resolved->getStatus();
    if (!\in_array($status, $handler->getStatusAccepted(), true))
    {
      throw new NotFoundHttpException(\sprintf('The page "%s" is not published.', $path));
    }
    if (PublicationStatus::Draft === $status)
    {
      $request->attributes->set(self::ATTRIBUTE_DRAFT, true);
    }

    $object = $this->urlResolver->resolveObject($resolved);
    if (!$object instanceof EntityInterface)
    {
      throw new NotFoundHttpException(\sprintf('The object of the page "%s" does not exist.', $path));
    }
    $this->urlResolver->setRequestUrlParameter($request, $resolved);
    $handler->setUrlParameter($resolved);
    $handler->setPage($object);

    $templateName = $this->websiteConfiguration->templateOf($object);
    $this->templateParameters->setName($templateName)
      ->setPath($this->websiteConfiguration->getTemplatePath($templateName))
      ->addParameters('currentPage', $object)
      ->addParameters('pageParent', $this->pageParentResolver->parentOf($object, $this->urlContextProvider->getCurrentContext()));

    return null;
  }

  /**
   * isOpened
   * Whether the visitor opens the URL of the request: a public URL, or a protected URL he opens (ProtectionChecker of
   * seo-bundle, effective access of the index, the URL itself when the index does not have it, as ProtectionListener).
   * A protected URL marks the request (ProtectionListener::PROTECTED_ATTRIBUTE), opened or not.
   *
   * @param Request                       $request
   * @param UrlParameterInterface<object> $urlParameter
   *
   * @return bool
   */
  private function isOpened(Request $request, UrlParameterInterface $urlParameter): bool
  {
    $indexedUrl = $this->urlIndex->findById($urlParameter->getId(), $urlParameter->getContext());
    if (null === $indexedUrl)
    {
      if (!$urlParameter->getAccess()->isProtected())
      {
        return true;
      }
      $passwordListIds = [];
      foreach ($urlParameter->getPasswordLists() as $passwordList)
      {
        $passwordListIds[] = $passwordList->getId();
      }
      $indexedUrl = new IndexedUrl(
        $urlParameter->getId(),
        (string) $urlParameter->getObjectClass(),
        (string) $urlParameter->getObjectId(),
        $urlParameter->getContext(),
        $urlParameter->getPath(),
        $urlParameter->getName(),
        $urlParameter->getStatus(),
        $urlParameter->getAccess(),
        $passwordListIds,
      );
    }
    if (!$indexedUrl->isProtected())
    {
      return true;
    }
    $request->attributes->set(ProtectionListener::PROTECTED_ATTRIBUTE, true);

    return $this->protectionChecker->isGranted($indexedUrl);
  }

  /**
   * redirection
   * The response of an active redirection of seo-bundle: its absolute URL, or "/" followed by its internal
   * destination (stored without its first "/"); a redirection 410 shows the error page (GoneHttpException). The
   * destination is checked again before it is served (UrlDestinationRules of seo-bundle): an internal path, or an
   * absolute URL whose host is in seo.redirection.allowed_domains; a 404 otherwise.
   *
   * @param RedirectionInterface<object> $redirection
   *
   * @return Response
   *
   * @throws GoneHttpException
   * @throws NotFoundHttpException when the destination is not valid
   */
  private function redirection(RedirectionInterface $redirection): Response
  {
    if (RedirectionInterface::STATUS_CODE_GONE === $redirection->getStatusCode())
    {
      throw new GoneHttpException(\sprintf('The page "%s" is gone.', (string) $redirection->getUrlSource()));
    }
    // No destination: refused by seo-bundle when it was written (setUrlDestination()), never the homepage
    if (null === $redirection->getUrlDestination())
    {
      throw new NotFoundHttpException(\sprintf('The redirection of the page "%s" has no destination.', (string) $redirection->getUrlSource()));
    }
    $destination = $redirection->getUrlDestination();
    if (UrlDestinationRules::hasScheme($destination))
    {
      $host = UrlDestinationRules::externalHost($destination);
      $url = null !== $host && \in_array($host, $this->allowedDomains(), true) ? $destination : null;
    }
    else
    {
      $url = '/'.ltrim($destination, '/');
      $url = UrlDestinationRules::isInternalPath($url) ? $url : null;
    }
    if (null === $url)
    {
      throw new NotFoundHttpException(\sprintf('The destination of the redirection of the page "%s" is not valid.', (string) $redirection->getUrlSource()));
    }

    return new RedirectResponse($url, $redirection->getStatusCode());
  }

  /**
   * allowedDomains
   * The hosts allowed as destination of a redirection (seo.redirection.allowed_domains), in lower case.
   *
   * @return list<string>
   */
  private function allowedDomains(): array
  {
    $allowedDomains = $this->seoConfiguration->get('redirection.allowed_domains', []);
    $hosts = [];
    foreach (\is_array($allowedDomains) ? $allowedDomains : [] as $domain)
    {
      if (\is_string($domain) && '' !== $domain)
      {
        $hosts[] = strtolower($domain);
      }
    }

    return $hosts;
  }
}
