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
use Austral\HttpBundle\Handler\HttpHandler;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\ToolsBundle\Services\Debug;
use Austral\WebsiteBundle\Config\ConfigVariable;
use Austral\WebsiteBundle\Configuration\WebsiteConfiguration;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Website Handler.
 *
 * The default handler of the website, extended by the handler of the application (App\Handler\WebsiteHandler of the
 * recipe). The request is prepared by Request\WebsiteRequestProcessor: the URL, its object (getPage()) and the
 * template are set, then the method of the route is called (executeHandlerMethod()): page() for the pages
 * (pageBefore(), initPageEntity<short class name of the object>(), init(), pageAfter()), or the method "_handler_method"
 * of the route. A redirection is asked with setRedirectUrl() and setRedirectStatus().
 *
 * Shared service: the state of the request (page, URL, template parameters, redirection) is forgotten by reset()
 * (kernel.reset). The dependencies of the handler of the application come by its constructor.
 *
 * @extends HttpHandler<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class WebsiteHandler extends HttpHandler implements WebsiteHandlerInterface
{
  /**
   * @var EntityInterface<object>|null
   */
  protected ?EntityInterface $page = null;

  /**
   * @var UrlParameterInterface<object>|null
   */
  protected ?UrlParameterInterface $urlParameter = null;

  /**
   * WebsiteHandler constructor
   *
   * @param EventDispatcherInterface           $dispatcher
   * @param TranslatorInterface                $translator
   * @param RouterInterface                    $router
   * @param RequestStack                       $requestStack
   * @param string                             $environment          kernel.environment
   * @param Debug|null                         $debug
   * @param AuthorizationCheckerInterface|null $authorizationChecker null without SecurityBundle: no draft is shown
   * @param WebsiteConfiguration               $websiteConfiguration
   * @param ConfigVariable                     $configVariable
   */
  public function __construct(
    EventDispatcherInterface $dispatcher,
    TranslatorInterface $translator,
    RouterInterface $router,
    RequestStack $requestStack,
    string $environment,
    ?Debug $debug,
    protected ?AuthorizationCheckerInterface $authorizationChecker,
    protected WebsiteConfiguration $websiteConfiguration,
    protected ConfigVariable $configVariable,
  ) {
    parent::__construct($dispatcher, $translator, $router, $requestStack, $environment, $debug);
  }

  /**
   * {@inheritDoc}
   */
  public function setHandlerMethod(?string $handlerMethod): static
  {
    $this->handlerMethod = $handlerMethod;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getHandlerMethod(): ?string
  {
    return $this->handlerMethod;
  }

  /**
   * {@inheritDoc}
   */
  public function getStatusAccepted(): array
  {
    $statuses = [PublicationStatus::Published];
    $draftRole = $this->websiteConfiguration->get('draft_role');
    if (\is_string($draftRole) && '' !== $draftRole && $this->isGranted($draftRole))
    {
      $statuses[] = PublicationStatus::Draft;
    }

    return $statuses;
  }

  /**
   * isGranted
   * Whether the user of the request has an attribute (a role...); always false without SecurityBundle.
   *
   * @param mixed $attribute
   * @param mixed $subject
   *
   * @return bool
   */
  public function isGranted(mixed $attribute, mixed $subject = null): bool
  {
    return true === $this->authorizationChecker?->isGranted($attribute, $subject);
  }

  /**
   * {@inheritDoc}
   */
  public function setPage(?EntityInterface $page): static
  {
    $this->page = $page;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getPage(): ?EntityInterface
  {
    return $this->page;
  }

  /**
   * {@inheritDoc}
   */
  public function setUrlParameter(?UrlParameterInterface $urlParameter): static
  {
    $this->urlParameter = $urlParameter;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getUrlParameter(): ?UrlParameterInterface
  {
    return $this->urlParameter;
  }

  /**
   * getConfigVariable
   * The variables of the website for the request.
   *
   * @return ConfigVariable
   */
  public function getConfigVariable(): ConfigVariable
  {
    return $this->configVariable;
  }

  /**
   * {@inheritDoc}
   */
  public function executeResponse(Response $response): void
  {
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    parent::reset();
    $this->page = null;
    $this->urlParameter = null;
  }

  /**
   * page
   * Handler method of the pages: pageBefore(), initPageEntity<short class name of the object>() when the handler has
   * it, init(), pageAfter().
   *
   * @return void
   */
  protected function page(): void
  {
    $this->pageBefore();
    if (null !== $this->page)
    {
      $method = "initPageEntity{$this->page->getClassname()}";
      if (method_exists($this, $method))
      {
        $this->{$method}();
      }
    }
    $this->init();
    $this->pageAfter();
  }

  /**
   * pageBefore
   * First step of page(), for the handler of the application.
   *
   * @return void
   */
  protected function pageBefore(): void
  {
  }

  /**
   * init
   * Step of page() after initPageEntity<class>(), for the handler of the application.
   *
   * @return void
   */
  protected function init(): void
  {
  }

  /**
   * pageAfter
   * Last step of page(), for the handler of the application.
   *
   * @return void
   */
  protected function pageAfter(): void
  {
  }
}
