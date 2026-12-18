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

namespace Austral\WebsiteBundle\Repository;

use Austral\EntityBundle\Repository\EntityRepository;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigValueByDomainInterface;

/**
 * Austral Config Value By Domain Repository.
 *
 * @extends EntityRepository<ConfigValueByDomainInterface>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ConfigValueByDomainRepository extends EntityRepository
{
}
