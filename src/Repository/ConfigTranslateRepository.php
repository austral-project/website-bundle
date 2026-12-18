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
use Austral\WebsiteBundle\Entity\Interfaces\ConfigTranslateInterface;

/**
 * Austral Config Translate Repository.
 *
 * @extends EntityRepository<ConfigTranslateInterface>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ConfigTranslateRepository extends EntityRepository
{
}
