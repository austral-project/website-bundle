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

namespace Austral\WebsiteBundle\Template;

use Austral\HttpBundle\Template\HttpTemplateParametersParameters;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Website Template Parameters.
 *
 * Template and variables of the page of the current request: the request processor sets the template (name and path
 * of austral_website.templates) and the variables currentPage and pageParent, the handler adds its own, and
 * WebsiteController renders them. Shared service, reset between two requests (kernel.reset).
 *
 * @extends HttpTemplateParametersParameters<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TemplateParameters extends HttpTemplateParametersParameters implements ResetInterface
{
  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->parameters = [];
    $this->path = null;
    $this->name = 'default';
  }
}
