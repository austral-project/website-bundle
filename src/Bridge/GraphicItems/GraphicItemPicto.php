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

namespace Austral\WebsiteBundle\Bridge\GraphicItems;

use Austral\FormBundle\Field\Field;
use Austral\GraphicItemsBundle\Bridge\Form\GraphicItemField;
use Austral\GraphicItemsBundle\Bridge\List\GraphicItemColumn;
use Austral\ListBundle\Column\Column;

/**
 * Austral Graphic Item Picto.
 *
 * The picto of graphic-items-bundle of a social network in the admin (SocialNetwork::graphicItemIcon, its keyname
 * "<library>/<name>"): the selector of pictos in the form and the picto in the list. A service loaded with admin-bundle
 * and graphic-items-bundle, given to SocialNetworkAdmin when it exists (without graphic-items-bundle the column stays
 * mapped, but the admin shows no selector).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class GraphicItemPicto
{
  /**
   * field
   * The field of the picto.
   *
   * @param string               $name    property of the object of the form
   * @param array<string, mixed> $options options of form-bundle
   *
   * @return Field
   */
  public function field(string $name, array $options = []): Field
  {
    return GraphicItemField::create($name, $options);
  }

  /**
   * column
   * The column of the picto in a list.
   *
   * @param string               $name    property of the objects of the list
   * @param array<string, mixed> $options options of list-bundle
   *
   * @return Column
   */
  public function column(string $name, array $options = []): Column
  {
    return new GraphicItemColumn($name, $options);
  }
}
