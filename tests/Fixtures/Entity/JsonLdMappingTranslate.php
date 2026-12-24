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

use Austral\SeoBundle\Entity\JsonLdMappingTranslate as BaseJsonLdMappingTranslate;
use Austral\SeoBundle\Repository\JsonLdMappingTranslateRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * JsonLdMappingTranslate of the test application, as in the skeleton of seo-bundle.
 */
#[ORM\Table(name: 'austral_seo_json_ld_mapping_translate')]
#[ORM\Entity(repositoryClass: JsonLdMappingTranslateRepository::class)]
#[ORM\HasLifecycleCallbacks]
class JsonLdMappingTranslate extends BaseJsonLdMappingTranslate
{
}
