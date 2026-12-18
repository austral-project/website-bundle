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

use Austral\WebsiteBundle\Handler\HandlerLocator;
use Austral\WebsiteBundle\Handler\WebsiteHandlerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * The handler of a request: by its name (route default "_handler"), the default handler otherwise.
 */
#[CoversClass(HandlerLocator::class)]
final class HandlerLocatorTest extends TestCase
{
  public function testTheHandlerOfAName(): void
  {
    [$locator, $default, $shop] = $this->locator();

    self::assertSame($shop, $locator->get('shop'));
    self::assertTrue($locator->has('shop'));
    self::assertSame($default, $locator->get('default'));
  }

  public function testTheDefaultHandler(): void
  {
    [$locator, $default] = $this->locator();

    self::assertSame($default, $locator->get());
    self::assertSame($default, $locator->get(null));
    self::assertSame($default, $locator->get(''));
    self::assertSame($default, $locator->get('unknown'), 'An unknown name: the default handler (as 3.1).');
    self::assertFalse($locator->has('unknown'));
  }

  public function testAServiceThatIsNotAHandlerIsRefused(): void
  {
    [$locator] = $this->locator();

    $this->expectException(\LogicException::class);
    $locator->get('not-a-handler');
  }

  /**
   * locator
   *
   * @return array{HandlerLocator, WebsiteHandlerInterface, WebsiteHandlerInterface}
   */
  private function locator(): array
  {
    $default = $this->createStub(WebsiteHandlerInterface::class);
    $shop = $this->createStub(WebsiteHandlerInterface::class);
    $handlers = new ServiceLocator([
      'default' => static fn (): WebsiteHandlerInterface => $default,
      'shop' => static fn (): WebsiteHandlerInterface => $shop,
      'not-a-handler' => static fn (): object => new \stdClass(),
    ]);

    return [new HandlerLocator($handlers, 'default'), $default, $shop];
  }
}
