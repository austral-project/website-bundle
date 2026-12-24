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

namespace Austral\WebsiteBundle\Tests\Bridge\Admin;

use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockField;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\WebsiteBundle\Bridge\Admin\HeroBannerFields;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use Austral\WebsiteBundle\Tests\Fixtures\Hero\Project;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The fieldset of the hero banner shared by the form of the pages and the forms of the application: the area of the
 * hero banner of an object, the H1 above the editor of its blocks.
 */
#[CoversClass(HeroBannerFields::class)]
final class HeroBannerFieldsTest extends TestCase
{
  public function testTheAreaOfTheHeroBannerOfAnObject(): void
  {
    $fields = new HeroBannerFields(['Page' => ['top'], 'Project' => ['hero', 'cover']]);

    self::assertSame('hero', $fields->heroArea(new Project()), 'The first area that accepts the container.');
    self::assertSame('top', $fields->heroArea(new Page()));
    self::assertNull(new HeroBannerFields(['Page' => ['top']])->heroArea(new Project()), 'No area: no hero banner.');
  }

  /**
   * A translation has the area of its master.
   */
  public function testTheAreaOfATranslation(): void
  {
    $master = $this->createStub(TranslateMasterInterface::class);
    $translation = $this->createStub(TranslateChildInterface::class);
    $translation->method('getMaster')->willReturn($master);

    self::assertSame('hero', new HeroBannerFields([basename(str_replace('\\', '/', $master::class)) => ['hero']])->heroArea($translation));
  }

  public function testTheFieldsetOfTheHeroBanner(): void
  {
    $mapper = new FormMapper();

    self::assertSame('hero', new HeroBannerFields(['Project' => ['hero']])->configure($mapper, new Project()));

    $fieldset = $mapper->getFieldset('contentBlock_hero');
    self::assertNotNull($fieldset);
    self::assertSame(HeroBannerFields::LABEL, $fieldset->getLabel());
    self::assertSame(['refH1', ContentBlockField::NAME_PREFIX.'hero'], $fieldset->getFieldNames(), 'The H1, then the blocks of the area.');
    $refH1 = $mapper->getField('refH1');
    self::assertInstanceOf(TextField::class, $refH1);
    self::assertSame('fields.refH1.placeholder', $refH1->getOption('placeholder'));
    $editor = $mapper->getField(ContentBlockField::NAME_PREFIX.'hero');
    self::assertInstanceOf(ContentBlockField::class, $editor);
    self::assertSame('hero', $editor->getOption('area'));
  }

  public function testTheLabelOfTheArea(): void
  {
    $mapper = new FormMapper();

    new HeroBannerFields(['Project' => ['hero']])->configure($mapper, new Project(), 'fieldset.cover');

    self::assertSame('fieldset.cover', $mapper->getFieldset('contentBlock_hero')?->getLabel());
  }

  /**
   * Without hero banner nothing is added: the H1 is left to the form.
   */
  public function testWithoutHeroBannerNothingIsAdded(): void
  {
    $mapper = new FormMapper();

    self::assertNull(new HeroBannerFields(['Page' => ['top']])->configure($mapper, new Project()));
    self::assertSame([], $mapper->getFieldsets());
    self::assertNull($mapper->getField('refH1'));
  }

  /**
   * A new field at each call: a field changed by a form does not change the next one.
   */
  public function testEachCallGivesANewField(): void
  {
    $fields = new HeroBannerFields();

    self::assertNotSame($fields->refH1Field(), $fields->refH1Field());
  }
}
