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

namespace Austral\WebsiteBundle\Tests\Fixtures\Handler;

use Austral\WebsiteBundle\Handler\WebsiteHandler;

/**
 * Second handler of the test application, chosen by a route with "_handler: shop" (attribute "alias" of its tag).
 */
class ShopHandler extends WebsiteHandler
{
  /**
   * Name of the handler (attribute "alias" of its tag austral_website.handler).
   */
  public const string ALIAS = 'shop';

  /**
   * listing
   * Handler method of the route /_shop (_handler_method).
   *
   * @return void
   */
  protected function listing(): void
  {
    $this->templateParameters?->addParameters('handler', self::ALIAS);
  }
}
