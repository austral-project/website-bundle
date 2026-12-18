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

namespace Austral\WebsiteBundle\Error;

use Austral\Contracts\Domain\FilterByDomainInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Routing\UrlResolver;
use Austral\WebsiteBundle\Configuration\WebsiteConfiguration;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Austral\WebsiteBundle\Event\WebsiteHttpEvent;
use Austral\WebsiteBundle\Handler\HandlerLocator;
use Austral\WebsiteBundle\Handler\WebsiteHandlerInterface;
use Austral\WebsiteBundle\Page\PageDomainIds;
use Austral\WebsiteBundle\Page\PageParentResolver;
use Austral\WebsiteBundle\Template\TemplateParameters;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * Austral Error Page Renderer.
 *
 * The HTML of the error pages of the website (used by ErrorPageListener):
 * - the page whose key is "error-<status code>", else "error", of the domain of the request or of all the domains,
 *   with a published URL that is not protected, rendered by the default handler as a page (its template, page() of the handler);
 * - the fallback page @AustralWebsite/error/error.html.twig (no query, no layout of the site; the application can
 *   override it).
 * No state: the handler and the template parameters of the request hold it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ErrorPageRenderer
{
  /**
   * Key of the error page of all the status codes ("error-<status code>" first).
   */
  public const string KEYNAME_ERROR = 'error';

  /**
   * Fallback template.
   */
  public const string TEMPLATE_FALLBACK = '@AustralWebsite/error/error.html.twig';

  /**
   * ErrorPageRenderer constructor
   *
   * @param PageEntityManager           $pageEntityManager
   * @param PageDomainIds               $pageDomainIds
   * @param PageParentResolver          $pageParentResolver
   * @param UrlContextProviderInterface $urlContextProvider
   * @param UrlIndex<object>            $urlIndex
   * @param UrlResolver<object>         $urlResolver
   * @param HandlerLocator              $handlerLocator
   * @param TemplateParameters          $templateParameters
   * @param WebsiteConfiguration        $websiteConfiguration
   * @param Environment                 $twig
   */
  public function __construct(
    private readonly PageEntityManager $pageEntityManager,
    private readonly PageDomainIds $pageDomainIds,
    private readonly PageParentResolver $pageParentResolver,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly UrlIndex $urlIndex,
    private readonly UrlResolver $urlResolver,
    private readonly HandlerLocator $handlerLocator,
    private readonly TemplateParameters $templateParameters,
    private readonly WebsiteConfiguration $websiteConfiguration,
    private readonly Environment $twig,
  ) {
  }

  /**
   * renderErrorPage
   * The HTML of the error page of a status code, null when the site has none.
   *
   * @param WebsiteHttpEvent $httpEvent
   * @param Request          $request
   * @param int              $statusCode
   *
   * @return string|null
   *
   * @throws \LogicException when the website has no default template
   */
  public function renderErrorPage(WebsiteHttpEvent $httpEvent, Request $request, int $statusCode): ?string
  {
    $context = $this->urlContextProvider->getCurrentContext();
    $page = $this->errorPage($context, $statusCode);
    if (null === $page)
    {
      return null;
    }
    $indexedUrl = $this->urlIndex->findByObject($page, $context);
    $urlParameter = null !== $indexedUrl ? $this->urlResolver->resolveUrlParameter($indexedUrl->getPath(), $context) : null;
    if ($page instanceof TranslateMasterInterface)
    {
      $page->setCurrentLanguage($context->language);
    }

    $handler = $this->handlerLocator->get();
    $handler->reset();
    $this->templateParameters->reset();
    $handler->setTemplateParameters($this->templateParameters);
    $handler->setUrlParameter($urlParameter);
    $handler->setPage($page);
    $handler->setHandlerMethod(WebsiteHandlerInterface::METHOD_PAGE);
    if (null !== $urlParameter)
    {
      $this->urlResolver->setRequestUrlParameter($request, $urlParameter);
    }

    $templateName = $this->websiteConfiguration->templateOf($page);
    $this->templateParameters->setName($templateName)
      ->setPath($this->websiteConfiguration->getTemplatePath($templateName))
      ->addParameters('currentPage', $page)
      ->addParameters('pageParent', $this->pageParentResolver->parentOf($page, $context))
      ->addParameters('statusCode', $statusCode);
    $handler->executeHandlerMethod();
    $httpEvent->setHandler($handler);

    $path = $this->templateParameters->getPath();
    if (null === $path)
    {
      throw new \LogicException('The website has no default template (austral_website.templates.default.path).');
    }

    return $this->twig->render($path, $this->templateParameters->__serialize());
  }

  /**
   * renderFallback
   * The HTML of the fallback page.
   *
   * @param Request $request
   * @param int     $statusCode
   *
   * @return string
   */
  public function renderFallback(Request $request, int $statusCode): string
  {
    return $this->twig->render(self::TEMPLATE_FALLBACK, [
      'status_code' => $statusCode,
      'status_text' => Response::$statusTexts[$statusCode] ?? '',
      'language' => $request->getLocale(),
    ]);
  }

  /**
   * errorPage
   * The page "error-<status code>", else "error": the one of the domain of the context first, then the one of all the
   * domains; its URL in the context must be published and not protected (a protected page is skipped: the next one,
   * else no page).
   *
   * @param UrlContext $context
   * @param int        $statusCode
   *
   * @return PageInterface|null
   */
  private function errorPage(UrlContext $context, int $statusCode): ?PageInterface
  {
    $keynames = [self::KEYNAME_ERROR."-{$statusCode}", self::KEYNAME_ERROR];
    $pages = $this->pageEntityManager->getRepository()?->selectByKeynames($keynames, $this->pageDomainIds->of($context->domainId, true)) ?? [];
    foreach ($keynames as $keyname)
    {
      $candidates = array_filter($pages, static fn (PageInterface $page): bool => $page->getKeyname() === $keyname);
      // The page of the domain before the page of all the domains
      usort($candidates, fn (PageInterface $a, PageInterface $b): int => (int) $this->isOfDomain($b, $context) <=> (int) $this->isOfDomain($a, $context));
      foreach ($candidates as $page)
      {
        $indexedUrl = $this->urlIndex->findByObject($page, $context);
        // A protected error page is never shown: it would be served to every visitor without its protection
        if (null !== $indexedUrl && $indexedUrl->isPublished() && !$indexedUrl->isProtected())
        {
          return $page;
        }
      }
    }

    return null;
  }

  /**
   * isOfDomain
   * Whether a page belongs to the domain of the context (a page without domain belongs to the master domain).
   *
   * @param PageInterface $page
   * @param UrlContext    $context
   *
   * @return bool
   */
  private function isOfDomain(PageInterface $page, UrlContext $context): bool
  {
    return $this->pageDomainIds->matches($page instanceof FilterByDomainInterface ? $page->getDomainId() : null, $context->domainId);
  }
}
