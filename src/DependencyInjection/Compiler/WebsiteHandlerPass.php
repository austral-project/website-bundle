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

namespace Austral\WebsiteBundle\DependencyInjection\Compiler;

use Austral\WebsiteBundle\DependencyInjection\AustralWebsiteExtension;
use Austral\WebsiteBundle\Handler\HandlerLocator;
use Austral\WebsiteBundle\Handler\WebsiteHandlerInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Austral Website Handler Pass.
 *
 * The service locator of the handlers of the website (HandlerLocator): every service tagged austral_website.handler
 * (the services implementing WebsiteHandlerInterface are tagged by autoconfiguration), by the attribute "alias" of
 * its tag and by its id, and the default handler (austral_website.handler, public alias austral.website.handler).
 * The argument $environment (kernel.environment) of http-bundle, that autowiring cannot guess, is given to the
 * autowired handlers. Every handler of the locator (the default one included) is tagged kernel.reset (method reset())
 * when it is not yet: the state of a request is never kept for the next one.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class WebsiteHandlerPass implements CompilerPassInterface
{
  /**
   * Public alias of the default handler.
   */
  public const string DEFAULT_HANDLER_ALIAS = 'austral.website.handler';

  /**
   * Attribute of the tag austral_website.handler giving the name of the handler (route default "_handler").
   */
  public const string TAG_ATTRIBUTE_ALIAS = 'alias';

  /**
   * Tag of the services reset between two requests.
   */
  public const string TAG_KERNEL_RESET = 'kernel.reset';

  /**
   * {@inheritDoc}
   *
   * @throws InvalidArgumentException when the default handler is not a service
   */
  public function process(ContainerBuilder $container): void
  {
    if (!$container->hasDefinition(HandlerLocator::class) || !$container->hasParameter(AustralWebsiteExtension::PARAMETER_HANDLER))
    {
      return;
    }
    $defaultHandler = $container->getParameter(AustralWebsiteExtension::PARAMETER_HANDLER);
    if (!\is_string($defaultHandler) || !$container->has($defaultHandler))
    {
      throw new InvalidArgumentException(\sprintf('The default handler "%s" of the website (austral_website.handler) is not a service.', \is_scalar($defaultHandler) ? (string) $defaultHandler : get_debug_type($defaultHandler)));
    }

    $handlers = [];
    foreach ($container->findTaggedServiceIds(WebsiteHandlerInterface::TAG) as $id => $tags)
    {
      $definition = $container->getDefinition($id);
      if ($definition->isAbstract())
      {
        continue;
      }
      $this->bindEnvironment($container, $definition);
      $this->tagReset($definition);
      foreach ($tags as $attributes)
      {
        if (\is_string($attributes[self::TAG_ATTRIBUTE_ALIAS] ?? null) && '' !== $attributes[self::TAG_ATTRIBUTE_ALIAS])
        {
          $handlers[$attributes[self::TAG_ATTRIBUTE_ALIAS]] = new Reference($id);
        }
      }
      $handlers[$id] = new Reference($id);
    }
    $handlers[$defaultHandler] ??= new Reference($defaultHandler);
    $this->tagReset($container->findDefinition($defaultHandler));

    $container->getDefinition(HandlerLocator::class)
      ->setArgument('$handlers', ServiceLocatorTagPass::register($container, $handlers))
      ->setArgument('$defaultHandler', $defaultHandler);
    $container->setAlias(self::DEFAULT_HANDLER_ALIAS, $defaultHandler)->setPublic(true);
  }

  /**
   * tagReset
   * Tags a handler kernel.reset (method reset() of WebsiteHandlerInterface) when it is not yet.
   *
   * @param Definition $definition
   *
   * @return void
   */
  private function tagReset(Definition $definition): void
  {
    if (!$definition->hasTag(self::TAG_KERNEL_RESET))
    {
      $definition->addTag(self::TAG_KERNEL_RESET, ['method' => 'reset']);
    }
  }

  /**
   * bindEnvironment
   * Gives kernel.environment to the argument $environment of an autowired handler that has no value for it.
   *
   * @param ContainerBuilder $container
   * @param Definition       $definition
   *
   * @return void
   */
  private function bindEnvironment(ContainerBuilder $container, Definition $definition): void
  {
    $class = $definition->getClass();
    if (!$definition->isAutowired() || null === $class || \array_key_exists('$environment', $definition->getArguments()))
    {
      return;
    }
    $constructor = $container->getReflectionClass($class, false)?->getConstructor();
    foreach ($constructor?->getParameters() ?? [] as $position => $parameter)
    {
      if ('environment' === $parameter->getName() && !\array_key_exists($position, $definition->getArguments()))
      {
        $definition->setArgument('$environment', '%kernel.environment%');

        return;
      }
    }
  }
}
