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

namespace Austral\WebsiteBundle\Bridge\Admin;

use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockField;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Mapper\FormMapper;

/**
 * Austral Hero Banner Fields.
 *
 * The fields of the hero banner in the forms of the admin, shared by the form of the pages (PageAdmin) and by the
 * forms of the modules of the application whose objects have a hero banner (HeroBannerInterface, an area that accepts
 * the container "hero-banner" in austral_content_block.areas): the fieldset of the area of the hero banner, named
 * "contentBlock_<area>", with the H1 (refH1) above the editor of its blocks.
 *
 * The area of the hero banner of an object is the first of its areas that accept the container
 * (austral_website.hero_areas, in the order of their declaration): with several of them, the H1 is in the first one
 * only, the other ones are left to the form as any area.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class HeroBannerFields
{
  /**
   * Label of the fieldset of the hero banner, when the area has none.
   */
  public const string LABEL = 'fieldset.heroBanner';

  /**
   * Prefix of the name of the fieldset of an area.
   */
  public const string FIELDSET_PREFIX = 'contentBlock_';

  /**
   * HeroBannerFields constructor
   *
   * @param array<string, list<string>> $heroAreas areas that accept the container "hero-banner", by short classname of
   *                                               their owner (austral_website.hero_areas)
   */
  public function __construct(private readonly array $heroAreas = [])
  {
  }

  /**
   * heroArea
   * The area of the hero banner of an object: the first area that accepts the container "hero-banner" for its short
   * classname, or for the one of its master when it is a translation.
   *
   * @param object $object
   *
   * @return string|null null when the object has no hero banner
   */
  public function heroArea(object $object): ?string
  {
    $owners = [$this->shortName($object)];
    if ($object instanceof TranslateChildInterface)
    {
      $owners[] = $this->shortName($object->getMaster());
    }
    foreach ($owners as $owner)
    {
      $area = $this->heroAreas[$owner][0] ?? null;
      if (null !== $area)
      {
        return $area;
      }
    }

    return null;
  }

  /**
   * refH1Field
   * The H1 of the object, its name by default.
   *
   * @return TextField
   */
  public function refH1Field(): TextField
  {
    return TextField::create('refH1', ['placeholder' => 'fields.refH1.placeholder']);
  }

  /**
   * addFieldset
   * Adds the fieldset of an area of the hero banner: the H1, then the editor of the blocks of the area.
   *
   * @param FormMapper  $mapper
   * @param string      $area
   * @param string|null $label  translation key, LABEL by default
   *
   * @return Fieldset
   */
  public function addFieldset(FormMapper $mapper, string $area, ?string $label = null): Fieldset
  {
    return $mapper->addFieldset(self::FIELDSET_PREFIX.$area, $label ?? self::LABEL)
      ->add($this->refH1Field())
      ->add(ContentBlockField::create($area));
  }

  /**
   * configure
   * Adds the fieldset of the hero banner of the object of a form, when the object has one (heroArea()); without hero
   * banner nothing is added, and the H1 is left to the form.
   *
   * @param FormMapper  $mapper
   * @param object      $object the object of the form
   * @param string|null $label  translation key, LABEL by default
   *
   * @return string|null the area of the hero banner, null when the object has none
   */
  public function configure(FormMapper $mapper, object $object, ?string $label = null): ?string
  {
    $area = $this->heroArea($object);
    if (null !== $area)
    {
      $this->addFieldset($mapper, $area, $label);
    }

    return $area;
  }

  /**
   * shortName
   * The short classname of an object, the key of its areas in austral_content_block.areas.
   *
   * @param object $object
   *
   * @return string
   */
  private function shortName(object $object): string
  {
    return basename(str_replace('\\', '/', $object::class));
  }
}
