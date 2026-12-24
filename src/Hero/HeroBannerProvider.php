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

namespace Austral\WebsiteBundle\Hero;

use Austral\ContentBlockBundle\DataProvider\DataProviderInterface;
use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\Contracts\File\FileInterface;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\EntityFileBundle\File\Link\Generator as FileLinkGenerator;
use Austral\WebsiteBundle\Entity\Interfaces\HeroBannerInterface;

/**
 * Austral Hero Banner Provider.
 *
 * What the container "hero-banner" takes from its owner (HeroBannerInterface: a page, or an entity of the
 * application such as a project): its H1 (the name without H1), its summary unless the banner has its own text, its
 * image when the media is the image of the page. The owner of the blocks is the translation: it is read when it
 * implements HeroBannerInterface, its master otherwise. A data provider is never kept in the cache of the content
 * blocks: a change of the owner is shown at once.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class HeroBannerProvider implements DataProviderInterface
{
  /**
   * Croppers of the image of the owners.
   */
  private const array IMAGE_TYPES = ['desktop', 'tablet', 'mobile'];

  /**
   * HeroBannerProvider constructor
   *
   * @param FileLinkGenerator<object> $fileLinkGenerator
   */
  public function __construct(private readonly FileLinkGenerator $fileLinkGenerator)
  {
  }

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'hero-banner';
  }

  /**
   * {@inheritDoc}
   *
   * @return array{title: string|null, summary: string|null, image: array<string, string|null>|null}
   */
  public function provide(Block $block, RenderContext $context): array
  {
    $owner = $context->owner;
    if (!$owner instanceof HeroBannerInterface && $owner instanceof TranslateChildInterface)
    {
      $owner = $owner->getMaster();
    }
    if (!$owner instanceof HeroBannerInterface)
    {
      return ['title' => null, 'summary' => null, 'image' => null];
    }

    return [
      'title' => $owner->getRefH1OrDefault(),
      'summary' => true === ($block->values['custom_text'] ?? false) ? null : $owner->getSummary(),
      'image' => HeroBanner::MEDIA_PAGE_IMAGE === $block->variant ? $this->image($owner) : null,
    ];
  }

  /**
   * image
   * The URLs of the image of the owner by cropper (field "image"), and its alternative text. The files are read from
   * the master, not from its translation (only the master is a FileInterface, as the page).
   *
   * @param HeroBannerInterface $owner
   *
   * @return array<string, string|null>|null null without image
   *
   * @throws \Exception
   */
  private function image(HeroBannerInterface $owner): ?array
  {
    $files = $owner instanceof TranslateChildInterface ? $owner->getMaster() : $owner;
    if (!$files instanceof FileInterface || '' === trim((string) $owner->getImage()))
    {
      return null;
    }
    $image = ['alt' => $owner->getImageAlt()];
    foreach (self::IMAGE_TYPES as $type)
    {
      $image[$type] = $this->fileLinkGenerator->image($files, 'image', $type);
    }

    return null === $image['desktop'] ? null : $image;
  }
}
