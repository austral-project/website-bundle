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

use Austral\SeoBundle\Entity\UrlParameter as BaseUrlParameter;
use Austral\SeoBundle\Repository\UrlParameterRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * URL of the test application, as in the skeleton of seo-bundle.
 *
 * @extends BaseUrlParameter<object>
 */
#[ORM\Table(name: 'austral_seo_url_parameter')]
#[ORM\Entity(repositoryClass: UrlParameterRepository::class)]
#[ORM\HasLifecycleCallbacks]
class UrlParameter extends BaseUrlParameter
{
}
