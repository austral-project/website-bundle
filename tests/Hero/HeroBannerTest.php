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

use Austral\ContentBlockBundle\Render\ContentBlockRenderer;
use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\EntityFileBundle\File\Link\Generator;
use Austral\WebsiteBundle\Command\HeroBannerCommand;
use Austral\WebsiteBundle\Hero\HeroBanner;
use Austral\WebsiteBundle\Hero\HeroBannerProvider;
use Austral\WebsiteBundle\Tests\Fixtures\ContentBlock\Component;
use Austral\WebsiteBundle\Tests\Fixtures\ContentBlock\ComponentValue;
use Austral\WebsiteBundle\Tests\Fixtures\ContentBlock\EditorComponent;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteKernel;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The container "hero-banner": its creation by the command, and its render on a page with the cache of the content
 * blocks enabled.
 */
#[CoversClass(HeroBanner::class)]
#[CoversClass(HeroBannerCommand::class)]
#[CoversClass(HeroBannerProvider::class)]
final class HeroBannerTest extends WebsiteWebTestCase
{
  /**
   * {@inheritDoc}
   *
   * @param array<string, mixed> $options
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new WebsiteKernel('test', false, true, [], true);
  }

  public function testTheCommandCreatesTheContainerOnce(): void
  {
    self::assertStringContainsString('was created', $this->runCommand());

    $container = $this->heroBanner();
    self::assertTrue($container->getIsContainer());
    self::assertSame('Hero banner', $container->getName());
    self::assertSame('page-image', $container->getDefaultVariant());
    self::assertSame('Image of the page', $container->getVariants()['page-image']['label']);
    self::assertSame('Full background', $container->getStyleAxes()['media_position']['values']['full']);
    self::assertSame([['value' => 'Page:all', 'condition' => 'include', 'area' => 'hero', 'container' => 'all']], $container->getRestrictions());

    // The changes of the project are kept
    $container->setName('Banner of the project');
    $this->doctrine()->flush();
    self::assertStringContainsString('nothing was changed', $this->runCommand());
    $this->doctrine()->clear();
    self::assertSame('Banner of the project', $this->heroBanner()->getName());
    self::assertCount(1, $this->doctrine()->getRepository(EditorComponent::class)->findAll());
  }

  public function testTheBannerShowsThePage(): void
  {
    $page = $this->pageWithBanner();

    $crawler = $this->render($page);
    self::assertSame('Home', $crawler->filter('section.hero-banner h1')->text(), 'The name without H1.');
    self::assertSame('Summary & text', $crawler->filter('.hero-banner-text')->text());
    self::assertStringContainsString('media-page-image', (string) $crawler->filter('section')->attr('class'));
    self::assertStringContainsString('media_position-full', (string) $crawler->filter('section')->attr('class'));
    self::assertCount(0, $crawler->filter('.hero-banner-media'), 'The page has no image.');
  }

  public function testAChangeOfThePageIsShownAtOnce(): void
  {
    $page = $this->pageWithBanner();
    $this->render($page);

    $page->setRefH1('L\'été & "nous"');
    $page->setSummary('New summary');
    $this->doctrine()->flush();
    $this->resetServices();

    $crawler = $this->render($page);
    self::assertSame('L\'été & "nous"', $crawler->filter('h1')->text());
    self::assertSame('New summary', $crawler->filter('.hero-banner-text')->text());
  }

  public function testTheTextOfTheBannerReplacesTheSummary(): void
  {
    $page = $this->pageWithBanner(['custom_text' => '1', 'text' => '<p>Text of the <strong>banner</strong></p>', 'overtitle' => 'Over']);
    $crawler = $this->render($page);
    self::assertSame('Text of the banner', $crawler->filter('.hero-banner-text')->text());
    self::assertCount(1, $crawler->filter('.hero-banner-text strong'));
    self::assertSame('Over', $crawler->filter('.hero-banner-overtitle')->text());
  }

  public function testWithoutTextTheReplacementHidesTheSummary(): void
  {
    self::assertCount(0, $this->render($this->pageWithBanner(['custom_text' => '1']))->filter('.hero-banner-text'));
  }

  public function testTheImageOfThePage(): void
  {
    $generator = $this->createStub(Generator::class);
    $generator->method('image')->willReturnCallback(static fn (object $object, string $field, string $type): string => "/{$field}/{$type}.jpg");
    $provider = new HeroBannerProvider($generator);
    $page = new Page();
    $page->setCurrentLanguage(self::LANGUAGE);
    $page->setName('Home');
    $page->setImage('home.jpg');
    $page->setImageAlt('The house');
    // The renderer gives the translation, which carries the blocks
    $context = new RenderContext('web', owner: $page->getTranslateCurrent());

    $image = ['alt' => 'The house', 'desktop' => '/image/desktop.jpg', 'tablet' => '/image/tablet.jpg', 'mobile' => '/image/mobile.jpg'];
    self::assertSame($image, $provider->provide($this->block(HeroBanner::MEDIA_PAGE_IMAGE), $context)['image']);
    self::assertNull($provider->provide($this->block(HeroBanner::MEDIA_NONE), $context)['image']);
    self::assertSame(
      ['title' => null, 'summary' => null, 'image' => null],
      $provider->provide($this->block(HeroBanner::MEDIA_PAGE_IMAGE), new RenderContext('web')),
      'Without page: nothing.'
    );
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

  /**
   * pageWithBanner
   * A page with a summary and a banner in its area "hero".
   *
   * @param array<string, string> $values content by keyname of the field
   *
   * @return Page
   */
  private function pageWithBanner(array $values = []): Page
  {
    $this->runCommand();
    $page = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $page->setSummary('Summary & text');
    $owner = $page->getTranslateCurrent();
    self::assertNotNull($owner);
    $editorComponent = $this->heroBanner();
    $component = new Component();
    $component->setObjectClassname($owner->getClassname())->setObjectId($owner->getId())
      ->setArea('hero')->setEditorComponent($editorComponent)->setVariant($editorComponent->getDefaultVariant());
    $this->doctrine()->persist($component);
    foreach ($editorComponent->getRootFields() as $field)
    {
      if (isset($values[$field->getKeyname()]))
      {
        $value = new ComponentValue();
        $value->setComponent($component)->setEditorComponentType($field)->setContent($values[$field->getKeyname()]);
        $this->doctrine()->persist($value);
      }
    }
    $this->doctrine()->flush();

    return $page;
  }

  /**
   * render
   *
   * @param Page $page
   *
   * @return Crawler
   */
  private function render(Page $page): Crawler
  {
    $renderer = self::getContainer()->get('austral.content_block.renderer');
    self::assertInstanceOf(ContentBlockRenderer::class, $renderer);

    return new Crawler($renderer->renderObject($page, 'hero'));
  }

  /**
   * heroBanner
   *
   * @return EditorComponent
   */
  private function heroBanner(): EditorComponent
  {
    $container = $this->doctrine()->getRepository(EditorComponent::class)->findOneBy(['keyname' => HeroBanner::KEYNAME]);
    self::assertInstanceOf(EditorComponent::class, $container);

    return $container;
  }

  /**
   * runCommand
   *
   * @return string
   */
  private function runCommand(): string
  {
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    $tester = new CommandTester(new Application($kernel)->find('austral:website:hero-banner'));
    self::assertSame(0, $tester->execute([]));

    return $tester->getDisplay();
  }
}
