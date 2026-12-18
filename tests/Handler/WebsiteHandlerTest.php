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

namespace Austral\WebsiteBundle\Tests\Handler;

use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\WebsiteBundle\Config\ConfigVariable;
use Austral\WebsiteBundle\Configuration\WebsiteConfiguration;
use Austral\WebsiteBundle\Handler\WebsiteHandler;
use Austral\WebsiteBundle\Handler\WebsiteHandlerInterface;
use Austral\WebsiteBundle\Template\TemplateParameters;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Article;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use Austral\WebsiteBundle\Tests\Fixtures\Handler\TestWebsiteHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The default handler of the website: the statuses it displays (draft for the role austral_website.draft_role), the
 * steps of page(), its state forgotten by reset().
 */
#[CoversClass(WebsiteHandler::class)]
final class WebsiteHandlerTest extends TestCase
{
  protected function setUp(): void
  {
    TestWebsiteHandler::$calls = [];
  }

  public function testTheDraftsAreAcceptedForTheDraftRole(): void
  {
    $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
    $authorizationChecker->expects(self::once())->method('isGranted')->with('ROLE_EDITOR')->willReturn(true);

    $handler = $this->handler(WebsiteHandler::class, ['draft_role' => 'ROLE_EDITOR'], $authorizationChecker);

    self::assertSame([PublicationStatus::Published, PublicationStatus::Draft], $handler->getStatusAccepted());
  }

  public function testOnlyThePublishedUrlsWithoutTheDraftRole(): void
  {
    $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
    $authorizationChecker->method('isGranted')->willReturn(false);

    $handler = $this->handler(WebsiteHandler::class, ['draft_role' => 'ROLE_ADMIN_ACCESS'], $authorizationChecker);

    self::assertSame([PublicationStatus::Published], $handler->getStatusAccepted());
  }

  public function testNobodySeesTheDraftsWhenTheDraftRoleIsNull(): void
  {
    $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
    $authorizationChecker->expects(self::never())->method('isGranted');

    $handler = $this->handler(WebsiteHandler::class, ['draft_role' => null], $authorizationChecker);

    self::assertSame([PublicationStatus::Published], $handler->getStatusAccepted());
  }

  /**
   * Without SecurityBundle (no AuthorizationChecker), nobody is granted the draft role: no draft is accepted.
   */
  public function testWithoutAuthorizationCheckerNoDraftIsAccepted(): void
  {
    $handler = $this->handler(WebsiteHandler::class, ['draft_role' => 'ROLE_ADMIN_ACCESS'], false);

    self::assertSame([PublicationStatus::Published], $handler->getStatusAccepted());
    self::assertFalse($handler->isGranted('ROLE_ADMIN_ACCESS'));
  }

  public function testTheStepsOfAPage(): void
  {
    $handler = $this->handler(TestWebsiteHandler::class);
    $handler->setPage(new Page());
    $handler->setHandlerMethod(WebsiteHandlerInterface::METHOD_PAGE);

    $handler->executeHandlerMethod();

    self::assertSame(['pageBefore', 'initPageEntityPage', 'init', 'pageAfter'], TestWebsiteHandler::$calls);
  }

  /**
   * initPageEntity<short class name of the object>(), only when the handler has it.
   */
  public function testTheMethodOfTheClassOfTheObject(): void
  {
    $handler = $this->handler(TestWebsiteHandler::class);
    $handler->setPage(new Article('My article'));
    $handler->setHandlerMethod(WebsiteHandlerInterface::METHOD_PAGE);
    $handler->executeHandlerMethod();
    self::assertSame(['pageBefore', 'initPageEntityArticle', 'init', 'pageAfter'], TestWebsiteHandler::$calls);

    TestWebsiteHandler::$calls = [];
    $handler->setPage(null);
    $handler->executeHandlerMethod();
    self::assertSame(['pageBefore', 'init', 'pageAfter'], TestWebsiteHandler::$calls);
  }

  public function testTheStateIsForgottenByReset(): void
  {
    $handler = $this->handler(WebsiteHandler::class);
    $handler->setPage(new Page());
    $handler->setUrlParameter($this->createStub(UrlParameterInterface::class));
    $handler->setTemplateParameters(new TemplateParameters());
    $handler->setHandlerMethod(WebsiteHandlerInterface::METHOD_PAGE);
    $handler->setRedirectUrl('/elsewhere');
    $handler->setRedirectStatus(302);

    $handler->reset();

    self::assertNull($handler->getPage());
    self::assertNull($handler->getUrlParameter());
    self::assertNull($handler->getTemplateParameters());
    self::assertNull($handler->getHandlerMethod());
    self::assertNull($handler->getRedirectUrl());
    self::assertSame(301, $handler->getRedirectStatus());
  }

  /**
   * handler
   *
   * @template H of WebsiteHandler
   *
   * @param class-string<H>                          $class
   * @param array<string, mixed>                     $config               configuration austral_website
   * @param AuthorizationCheckerInterface|false|null $authorizationChecker false: no AuthorizationChecker (without
   *                                                                       SecurityBundle), null: a stub
   *
   * @return H
   */
  private function handler(string $class, array $config = [], AuthorizationCheckerInterface|false|null $authorizationChecker = null): WebsiteHandler
  {
    return new $class(
      new EventDispatcher(),
      $this->createStub(TranslatorInterface::class),
      $this->createStub(RouterInterface::class),
      new RequestStack(),
      'test',
      null,
      false === $authorizationChecker ? null : ($authorizationChecker ?? $this->createStub(AuthorizationCheckerInterface::class)),
      new WebsiteConfiguration($config + ['draft_role' => 'ROLE_ADMIN_ACCESS', 'templates' => []]),
      $this->createStub(ConfigVariable::class),
    );
  }
}
