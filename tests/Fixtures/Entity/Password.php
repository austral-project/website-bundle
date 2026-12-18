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

namespace Austral\WebsiteBundle\Tests\Fixtures\Entity;

use Austral\SeoBundle\Entity\Password as BasePassword;
use Doctrine\ORM\Mapping as ORM;

/**
 * Password of the test application, as in the skeleton of seo-bundle.
 *
 * @extends BasePassword<object>
 */
#[ORM\Table(name: 'austral_seo_password')]
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class Password extends BasePassword
{
}
