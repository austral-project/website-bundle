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

use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Hero Banner.
 *
 * The container "hero-banner" of the pages and of the entities of the application that implement HeroBannerInterface
 * (e.g. a project), a component of content-block-bundle: it shows the H1 of its owner, and its summary and its image
 * unless the banner has its own (HeroBannerProvider). The media is the variant of the block: the image of the owner
 * (by default), another image, a video, an embedded page, or none. It is offered in the areas that accept it only
 * (austral_website.hero_areas: the ones of austral_website.page_areas and of austral_content_block.areas).
 *
 * A component is an entity edited in the admin: create() writes it once (command austral:website:hero-banner) and
 * never changes the one of the project.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class HeroBanner
{
  /**
   * Keyname of the container, given in the "containers" of an area of austral_website.page_areas or of
   * austral_content_block.areas.
   */
  public const string KEYNAME = 'hero-banner';

  /**
   * Template of the container on the website.
   */
  public const string TEMPLATE = '@AustralWebsite/content-block/hero-banner/hero-banner.html.twig';

  /**
   * Variants: where the media comes from.
   */
  public const string MEDIA_PAGE_IMAGE = 'page-image';
  public const string MEDIA_IMAGE = 'image';
  public const string MEDIA_VIDEO = 'video';
  public const string MEDIA_EMBED = 'embed';
  public const string MEDIA_NONE = 'none';

  /**
   * Style axis of the position of the media, added to austral_content_block.style_axes.
   */
  public const string AXIS_MEDIA_POSITION = 'media_position';
  public const array MEDIA_POSITIONS = ['full', 'left', 'right', 'top', 'bottom'];

  /**
   * HeroBanner constructor
   *
   * @param EntityManagerInterface      $entityManager
   * @param TranslatorInterface         $translator
   * @param array<string, list<string>> $areas         areas that accept the container, by short classname of their
   *                                                   owner (austral_website.hero_areas)
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly TranslatorInterface $translator,
    private readonly array $areas,
  ) {
  }

  /**
   * create
   * Creates the container when the project does not have it, its names in the default language of the application.
   *
   * @return bool false when it exists: nothing is written
   */
  public function create(): bool
  {
    if (null !== $this->entityManager->getRepository(EditorComponentInterface::class)->findOneBy(['keyname' => self::KEYNAME]))
    {
      return false;
    }
    $class = $this->entityManager->getClassMetadata(EditorComponentInterface::class)->getName();
    /** @var EditorComponentInterface $component */
    $component = new $class();
    $component->setKeyname(self::KEYNAME)
      ->setName($this->trans('name'))
      ->setCategory('container')
      ->setIsContainer(true)
      ->setIsEnabled(true)
      ->setTemplate('web', self::TEMPLATE)
      ->setDataProvider(HeroBannerProvider::getName())
      ->setVariants($this->variants())
      ->setStyleAxes([
        'align' => $this->axis('align', ['left', 'center', 'right'], 'left'),
        self::AXIS_MEDIA_POSITION => $this->axis(self::AXIS_MEDIA_POSITION, self::MEDIA_POSITIONS, 'full'),
      ])
      ->setAccepts(['categories' => ['text'], 'layout' => false, 'libraries' => false])
      ->setRestrictions($this->restrictions());
    $this->fields($component);

    $this->entityManager->persist($component);
    $this->entityManager->flush();

    return true;
  }

  /**
   * fields
   *
   * @param EditorComponentInterface $component
   *
   * @return void
   */
  private function fields(EditorComponentInterface $component): void
  {
    $component->addField($this->field('overtitle', 'text', 0))
      ->addField($this->field('subtitle', 'text', 1))
      ->addField($this->field('custom_text', 'switch', 2))
      ->addField($this->field('text', 'wysiwyg', 3));

    $buttons = $this->field('buttons', 'list', 4, ['max' => 3]);
    $component->addField($buttons);
    // A field of a list belongs to the component and to its list
    $button = $this->field('button', 'button', 0);
    $buttons->addChild($button);
    $component->addField($button);

    $component->addField($this->field('image', 'image', 5, [], [self::MEDIA_IMAGE]))
      ->addField($this->field('video', 'video', 6, [], [self::MEDIA_VIDEO]))
      ->addField($this->field('embed', 'embed', 7, [], [self::MEDIA_EMBED]));
  }

  /**
   * field
   *
   * @param string               $keyname
   * @param string               $type     name of a field type of content-block-bundle
   * @param int                  $position
   * @param array<string, mixed> $options
   * @param list<string>         $variants variants that show the field, all of them by default
   *
   * @return EditorComponentTypeInterface
   */
  private function field(string $keyname, string $type, int $position, array $options = [], array $variants = []): EditorComponentTypeInterface
  {
    $class = $this->entityManager->getClassMetadata(EditorComponentTypeInterface::class)->getName();
    /** @var EditorComponentTypeInterface $field */
    $field = new $class();

    return $field->setKeyname($keyname)
      ->setName($this->trans("fields.{$keyname}"))
      ->setType($type)
      ->setPosition($position)
      ->setOptions($options)
      ->setVariants($variants);
  }

  /**
   * variants
   *
   * @return array<string, array{label: string, default: bool}>
   */
  private function variants(): array
  {
    $variants = [];
    foreach ([self::MEDIA_PAGE_IMAGE, self::MEDIA_IMAGE, self::MEDIA_VIDEO, self::MEDIA_EMBED, self::MEDIA_NONE] as $variant)
    {
      $variants[$variant] = ['label' => $this->trans("variants.{$variant}"), 'default' => self::MEDIA_PAGE_IMAGE === $variant];
    }

    return $variants;
  }

  /**
   * axis
   *
   * @param string       $axis
   * @param list<string> $values
   * @param string       $default
   *
   * @return array{values: array<string, string>, default: string}
   */
  private function axis(string $axis, array $values, string $default): array
  {
    $labels = [];
    foreach ($values as $value)
    {
      $labels[$value] = $this->translator->trans("content_block.style_axes.{$axis}.values.{$value}", [], 'austral');
    }

    return ['values' => $labels, 'default' => $default];
  }

  /**
   * restrictions
   * The container is offered in the areas that accept it only: a restriction by owner and by area.
   *
   * @return list<array{value: string, condition: string, area: string, container: string}>
   */
  private function restrictions(): array
  {
    $restrictions = [];
    foreach ($this->areas as $owner => $areas)
    {
      foreach ($areas as $area)
      {
        $restrictions[] = ['value' => "{$owner}:all", 'condition' => 'include', 'area' => $area, 'container' => 'all'];
      }
    }

    return $restrictions;
  }

  /**
   * trans
   *
   * @param string $key
   *
   * @return string
   */
  private function trans(string $key): string
  {
    return $this->translator->trans("hero_banner.{$key}", [], 'austral');
  }
}
