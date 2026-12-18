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

namespace Austral\WebsiteBundle\Tests\Fixtures\ContentBlock;

use Austral\ContentBlockBundle\Entity\EditorComponentType as BaseEditorComponentType;
use Austral\ContentBlockBundle\Repository\EditorComponentTypeRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * EditorComponentType entity of the tests (copy of the skeleton).
 *
 * @extends BaseEditorComponentType<object>
 */
#[ORM\Table(name: 'austral_content_block_editor_component_type')]
#[ORM\Entity(repositoryClass: EditorComponentTypeRepository::class)]
#[ORM\HasLifecycleCallbacks]
class EditorComponentType extends BaseEditorComponentType
{
}
