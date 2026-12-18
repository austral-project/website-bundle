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

namespace Austral\WebsiteBundle;

use Austral\WebsiteBundle\DependencyInjection\Compiler\DoctrineResolveTargetEntityPass;
use Austral\WebsiteBundle\DependencyInjection\Compiler\WebsiteHandlerPass;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Austral Website Bundle.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralWebsiteBundle extends Bundle
{
  /**
   * {@inheritDoc}
   */
  public function build(ContainerBuilder $container): void
  {
    parent::build($container);
    $container->addCompilerPass(new DoctrineResolveTargetEntityPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 1000);
    // After the autoconfiguration (ResolveInstanceofConditionalsPass, priority 100), before the autowiring
    $container->addCompilerPass(new WebsiteHandlerPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 0);
  }

  /**
   * {@inheritDoc}
   */
  public function getPath(): string
  {
    // Modern structure: config/, templates/ and translations/ are at the root of the bundle
    return \dirname(__DIR__);
  }
}
