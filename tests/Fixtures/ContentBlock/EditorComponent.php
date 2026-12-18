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

use Austral\ContentBlockBundle\Entity\EditorComponent as BaseEditorComponent;
use Austral\ContentBlockBundle\Repository\EditorComponentRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * EditorComponent entity of the tests (copy of the skeleton).
 *
 * @extends BaseEditorComponent<object>
 */
#[ORM\Table(name: 'austral_content_block_editor_component')]
#[ORM\Entity(repositoryClass: EditorComponentRepository::class)]
#[ORM\HasLifecycleCallbacks]
class EditorComponent extends BaseEditorComponent
{
}
