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

namespace Austral\WebsiteBundle\Tests\Hero;

use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityFileBundle\File\Link\Generator;
use Austral\WebsiteBundle\Entity\Interfaces\HeroBannerInterface;
use Austral\WebsiteBundle\Hero\HeroBanner;
use Austral\WebsiteBundle\Hero\HeroBannerProvider;
use Austral\WebsiteBundle\Tests\Fixtures\ContentBlock\EditorComponent;
use Austral\WebsiteBundle\Tests\Fixtures\ContentBlock\EditorComponentType;
use Austral\WebsiteBundle\Tests\Fixtures\Hero\Project;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\ClassMetadata;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The container "hero-banner" of an entity of the application that is not a page (HeroBannerInterface): what the
 * banner reads from its owner, and the restrictions of the container for every owner of an area that accepts it.
 */
#[CoversClass(HeroBanner::class)]
#[CoversClass(HeroBannerProvider::class)]
final class HeroBannerOwnersTest extends TestCase
{
  public function testTheBannerReadsAnEntityOfTheApplication(): void
  {
    $project = new Project('Bridge of the river');
    $project->setSummary('A bridge.')->setImage('bridge.jpg', 'The bridge');

    $data = $this->provider()->provide($this->block(HeroBanner::MEDIA_PAGE_IMAGE), new RenderContext('web', owner: $project));

    self::assertSame('Bridge of the river', $data['title'], 'The name without H1.');
    self::assertSame('A bridge.', $data['summary']);
    self::assertSame(['alt' => 'The bridge', 'desktop' => '/image/desktop.jpg', 'tablet' => '/image/tablet.jpg', 'mobile' => '/image/mobile.jpg'], $data['image']);

    $project->setRefH1('The bridge');
    $data = $this->provider()->provide(new Block(id: 'hero', type: 'component', keyname: HeroBanner::KEYNAME, variant: HeroBanner::MEDIA_NONE, values: ['custom_text' => true]), new RenderContext('web', owner: $project));
    self::assertSame(['title' => 'The bridge', 'summary' => null, 'image' => null], $data, 'Its own text and no media.');
  }

  public function testWithoutImageTheBannerHasNoMedia(): void
  {
    $data = $this->provider()->provide($this->block(HeroBanner::MEDIA_PAGE_IMAGE), new RenderContext('web', owner: new Project('Bridge')));

    self::assertNull($data['image']);
  }

  /**
   * The owner of the blocks is a translation that does not implement HeroBannerInterface: its master is read. The
   * master is not a FileInterface here: no image.
   */
  public function testTheMasterOfATranslationIsRead(): void
  {
    $master = $this->createStubForIntersectionOfInterfaces([TranslateMasterInterface::class, HeroBannerInterface::class]);
    $master->method('getRefH1OrDefault')->willReturn('Master');
    $master->method('getSummary')->willReturn('Summary of the master');
    $master->method('getImage')->willReturn('master.jpg');
    $translation = $this->createStub(TranslateChildInterface::class);
    $translation->method('getMaster')->willReturn($master);

    self::assertSame(
      ['title' => 'Master', 'summary' => 'Summary of the master', 'image' => null],
      $this->provider()->provide($this->block(HeroBanner::MEDIA_PAGE_IMAGE), new RenderContext('web', owner: $translation))
    );
  }

  public function testAnOwnerWithoutHeroBannerGivesNothing(): void
  {
    $translation = $this->createStub(TranslateChildInterface::class);
    $translation->method('getMaster')->willReturn($this->createStub(TranslateMasterInterface::class));

    self::assertSame(
      ['title' => null, 'summary' => null, 'image' => null],
      $this->provider()->provide($this->block(HeroBanner::MEDIA_PAGE_IMAGE), new RenderContext('web', owner: $translation))
    );
  }

  /**
   * A restriction "<owner>:all" by owner and by area that accepts the container (austral_website.hero_areas): the pages
   * and an entity of the application declared in austral_content_block.areas.
   */
  public function testTheContainerIsOfferedInTheAreasOfEveryOwner(): void
  {
    $component = $this->createContainer(['Page' => ['hero'], 'Project' => ['hero', 'header']]);

    self::assertSame([
      ['value' => 'Page:all', 'condition' => 'include', 'area' => 'hero', 'container' => 'all'],
      ['value' => 'Project:all', 'condition' => 'include', 'area' => 'hero', 'container' => 'all'],
      ['value' => 'Project:all', 'condition' => 'include', 'area' => 'header', 'container' => 'all'],
    ], $component->getRestrictions());
  }

  public function testAnOwnerOtherThanThePagesAlone(): void
  {
    $component = $this->createContainer(['Project' => ['hero']]);

    self::assertSame([['value' => 'Project:all', 'condition' => 'include', 'area' => 'hero', 'container' => 'all']], $component->getRestrictions());
  }

  /**
   * createContainer
   * The container written by HeroBanner::create(), without database.
   *
   * @param array<string, list<string>> $areas
   *
   * @return EditorComponentInterface
   */
  private function createContainer(array $areas): EditorComponentInterface
  {
    $repository = $this->createStub(EntityRepository::class);
    $repository->method('findOneBy')->willReturn(null);
    $persisted = [];
    $entityManager = $this->createStub(EntityManagerInterface::class);
    $entityManager->method('getRepository')->willReturn($repository);
    $entityManager->method('getClassMetadata')->willReturnCallback(static fn (string $class): ClassMetadata => new ClassMetadata(match ($class)
    {
      EditorComponentInterface::class => EditorComponent::class,
      EditorComponentTypeInterface::class => EditorComponentType::class,
      default => $class,
    }));
    $entityManager->method('persist')->willReturnCallback(static function (object $object) use (&$persisted): void {
      $persisted[] = $object;
    });
    $translator = $this->createStub(TranslatorInterface::class);
    $translator->method('trans')->willReturnArgument(0);

    self::assertTrue(new HeroBanner($entityManager, $translator, $areas)->create());
    self::assertCount(1, $persisted);
    self::assertInstanceOf(EditorComponentInterface::class, $persisted[0]);

    return $persisted[0];
  }

  /**
   * provider
   *
   * @return HeroBannerProvider
   */
  private function provider(): HeroBannerProvider
  {
    $generator = $this->createStub(Generator::class);
    $generator->method('image')->willReturnCallback(static fn (object $object, string $field, string $type): string => "/{$field}/{$type}.jpg");

    return new HeroBannerProvider($generator);
  }

  /**
   * block
   *
   * @param string $variant
   *
   * @return Block
   */
  private function block(string $variant): Block
  {
    return new Block(id: 'hero', type: 'component', keyname: HeroBanner::KEYNAME, variant: $variant);
  }
}
