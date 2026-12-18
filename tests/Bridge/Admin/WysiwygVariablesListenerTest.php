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

use Austral\FormBundle\Event\FieldBuildEvent;
use Austral\FormBundle\Field\Field;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Field\WysiwygField;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\WebsiteBundle\Bridge\Admin\Listener\WysiwygVariablesListener;
use Austral\WebsiteBundle\EntityManager\ConfigEntityManager;
use Austral\WebsiteBundle\Repository\ConfigRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\Rule\InvocationOrder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * The variables of the website given to the editors of the admin: a WysiwygField that accepts the variables of the
 * bundles gets the key, the name and the group (type) of each variable, read in one light query.
 *
 * Needs the proposal form-bundle-wysiwyg-variables (option "variables" of WysiwygField, acceptsVariables(),
 * setVariables(), VARIABLE_KEY_PATTERN).
 */
#[CoversClass(WysiwygVariablesListener::class)]
final class WysiwygVariablesListenerTest extends TestCase
{
  /**
   * The keys, names and types of the variables, as ConfigRepository::selectVariablesDefinition() reads them.
   */
  private const array DEFINITIONS = [
    ['keyname' => 'phone', 'name' => 'Phone', 'type' => 'text'],
    ['keyname' => 'partner', 'name' => 'Partner', 'type' => 'image-text'],
    ['keyname' => 'old', 'name' => 'Old', 'type' => 'tracking'],
  ];

  public function testTheVariablesAreGivenToAWysiwygFieldThatAcceptsThem(): void
  {
    $field = WysiwygField::create('content');

    $this->listener()->buildField($this->event($field));

    self::assertSame([
      ['key' => 'phone', 'label' => 'Phone', 'group' => 'text'],
      ['key' => 'partner.text', 'label' => 'Partner - Text', 'group' => 'image-text'],
      ['key' => 'partner.image', 'label' => 'Partner - Image', 'group' => 'image-text'],
    ], $field->getOptions()['wysiwyg_options']['variables'], 'An unknown type is ignored.');
  }

  public function testAFieldWithoutVariablesIsLeftAsItIs(): void
  {
    $field = WysiwygField::create('content', ['wysiwyg_options' => ['variables' => false]]);

    $this->listener(self::never())->buildField($this->event($field));

    self::assertFalse($field->getOptions()['wysiwyg_options']['variables']);
  }

  public function testAFieldWithItsOwnVariablesIsLeftAsItIs(): void
  {
    $own = [['key' => 'email', 'label' => 'Email', 'group' => null]];
    $field = WysiwygField::create('content', ['wysiwyg_options' => ['variables' => $own]]);

    $this->listener(self::never())->buildField($this->event($field));

    self::assertSame($own, $field->getOptions()['wysiwyg_options']['variables']);
  }

  public function testAnotherFieldIsIgnored(): void
  {
    $this->listener(self::never())->buildField($this->event(TextField::create('title')));

    $this->addToAssertionCount(1);
  }

  /**
   * The variables are read once for all the fields of the request, and again after reset() (kernel.reset).
   */
  public function testTheVariablesAreReadOnceUntilTheReset(): void
  {
    $listener = $this->listener(self::exactly(2));

    foreach (['content', 'summary', 'footer'] as $name)
    {
      $field = WysiwygField::create($name);
      $listener->buildField($this->event($field));
      self::assertCount(3, $field->getOptions()['wysiwyg_options']['variables']);
    }
    $listener->reset();
    $listener->buildField($this->event(WysiwygField::create('after')));
  }

  public function testWithoutVariableTheFieldIsLeftAsItIs(): void
  {
    $repository = $this->createStub(ConfigRepository::class);
    $repository->method('selectVariablesDefinition')->willReturn([]);
    $configEntityManager = $this->createStub(ConfigEntityManager::class);
    $configEntityManager->method('getRepository')->willReturn($repository);
    $field = WysiwygField::create('content');

    new WysiwygVariablesListener($configEntityManager)->buildField($this->event($field));

    self::assertTrue($field->acceptsVariables());
  }

  /**
   * listener
   *
   * @param InvocationOrder|null $readCount
   *
   * @return WysiwygVariablesListener
   */
  private function listener(?InvocationOrder $readCount = null): WysiwygVariablesListener
  {
    $repository = $this->createMock(ConfigRepository::class);
    $repository->expects($readCount ?? self::once())->method('selectVariablesDefinition')->willReturn(self::DEFINITIONS);
    $configEntityManager = $this->createStub(ConfigEntityManager::class);
    $configEntityManager->method('getRepository')->willReturn($repository);

    return new WysiwygVariablesListener($configEntityManager);
  }

  /**
   * event
   *
   * @param Field $field
   *
   * @return FieldBuildEvent
   */
  private function event(Field $field): FieldBuildEvent
  {
    return new FieldBuildEvent(new FormMapper(), $field, $this->createStub(FormBuilderInterface::class));
  }
}
