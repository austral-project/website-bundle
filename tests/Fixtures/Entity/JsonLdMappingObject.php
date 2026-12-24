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

use Austral\SeoBundle\Entity\JsonLdMappingObject as BaseJsonLdMappingObject;
use Austral\SeoBundle\Repository\JsonLdMappingObjectRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * JsonLdMappingObject of the test application, as in the skeleton of seo-bundle.
 */
#[ORM\Table(name: 'austral_seo_json_ld_mapping_object')]
#[ORM\Index(name: 'austral_seo_json_ld_mapping_object_object_id', columns: ['object_id'])]
#[ORM\UniqueConstraint(name: 'austral_seo_json_ld_mapping_object_mapping', columns: ['mapping_id', 'object_id'])]
#[ORM\Entity(repositoryClass: JsonLdMappingObjectRepository::class)]
class JsonLdMappingObject extends BaseJsonLdMappingObject
{
}
