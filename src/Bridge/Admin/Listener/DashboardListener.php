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

use Austral\AdminBundle\Dashboard\Action;
use Austral\AdminBundle\Event\DashboardEvent;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;

/**
 * Austral Dashboard Listener.
 *
 * Action "page" of the dashboard: the button "Create a page" of 3.1, for the users who can create a page. On a site
 * with several domains, the button opens the choice of the domain of the module of the pages.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DashboardListener
{
  /**
   * Key of the action of the dashboard.
   */
  public const string ACTION = 'page';

  /**
   * Key of the module of the pages.
   */
  public const string MODULE_PAGE = 'page';

  /**
   * DashboardListener constructor
   *
   * @param ModuleRegistry    $moduleRegistry
   * @param ModuleAccess      $moduleAccess
   * @param AdminUrlGenerator $adminUrls
   */
  public function __construct(
    private readonly ModuleRegistry $moduleRegistry,
    private readonly ModuleAccess $moduleAccess,
    private readonly AdminUrlGenerator $adminUrls,
  ) {
  }

  /**
   * dashboard
   * Listener of austral.admin.dashboard.
   *
   * @param DashboardEvent $event
   *
   * @return void
   */
  public function dashboard(DashboardEvent $event): void
  {
    $definition = $this->moduleRegistry->findByKey(self::MODULE_PAGE);
    if (null === $definition || !$this->moduleAccess->isGranted($definition, ModuleAction::CREATE))
    {
      return;
    }
    $url = $definition->hasVariants() ? $this->adminUrls->definition($definition) : $this->adminUrls->definition($definition, ModuleAction::CREATE);
    $event->addAction(new Action(self::ACTION, 'dashboard.actions.createPage.entitled', $url, $definition->getPicto(), [], 10));
  }
}
