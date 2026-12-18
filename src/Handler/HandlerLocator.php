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

use Psr\Container\ContainerInterface;

/**
 * Austral Website Handler Locator.
 *
 * The handlers of the website (tag austral_website.handler), by the attribute "alias" of their tag and by their service
 * id, created only when they are asked (service locator built by WebsiteHandlerPass). The default handler is the
 * service austral_website.handler.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class HandlerLocator
{
  /**
   * HandlerLocator constructor
   *
   * @param ContainerInterface $handlers       The handlers by name and by service id
   * @param string             $defaultHandler Service id of the default handler
   */
  public function __construct(
    private readonly ContainerInterface $handlers,
    private readonly string $defaultHandler,
  ) {
  }

  /**
   * get
   * The handler of a name (route default "_handler"), the default handler when the name is null or unknown (as 3.1).
   *
   * @param string|null $name
   *
   * @return WebsiteHandlerInterface
   *
   * @throws \LogicException when the handler does not implement WebsiteHandlerInterface
   */
  public function get(?string $name = null): WebsiteHandlerInterface
  {
    $id = null !== $name && '' !== $name && $this->handlers->has($name) ? $name : $this->defaultHandler;
    $handler = $this->handlers->get($id);
    if (!$handler instanceof WebsiteHandlerInterface)
    {
      throw new \LogicException(\sprintf('The handler "%s" of the website must implement %s.', $id, WebsiteHandlerInterface::class));
    }

    return $handler;
  }

  /**
   * has
   *
   * @param string $name
   *
   * @return bool
   */
  public function has(string $name): bool
  {
    return $this->handlers->has($name);
  }
}
