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

namespace Austral\WebsiteBundle\Tests\Bridge\GraphicItems;

use Austral\GraphicItemsBundle\Bridge\Form\GraphicItemField;
use Austral\GraphicItemsBundle\Bridge\List\GraphicItemColumn;
use Austral\WebsiteBundle\Bridge\GraphicItems\GraphicItemPicto;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The picto of graphic-items-bundle of a social network in the admin: the field of graphic-items-bundle in the form,
 * its column in the list (graphic-items-bundle in require-dev).
 */
#[CoversClass(GraphicItemPicto::class)]
final class GraphicItemPictoTest extends TestCase
{
  public function testTheFieldAndTheColumnOfGraphicItems(): void
  {
    $picto = new GraphicItemPicto();

    self::assertInstanceOf(GraphicItemField::class, $picto->field('graphicItemIcon', ['label' => 'fields.graphicItemIcon.entitled']));
    self::assertInstanceOf(GraphicItemColumn::class, $picto->column('graphicItemIcon', ['label' => false]));
  }
}
