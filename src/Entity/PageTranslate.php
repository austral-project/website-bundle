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

namespace Austral\WebsiteBundle\Entity;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Traits\EntityComponentsTrait;
use Austral\Contracts\File\CropperInterface;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Attribute\AustralEntitySanitize;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityFileBundle\Attribute as AustralFile;
use Austral\EntityFileBundle\Entity\Traits\EntityFileCropperTrait;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateChildTrait;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\Entity\Interfaces\PageTranslateInterface;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral Page Translate Entity.
 *
 * The translation of a page (table austral_website_page_translate in the skeleton of the recipe): its name, H1,
 * summary and image (upload rule page_image, croppers desktop, tablet and mobile), and the owner of the content
 * blocks of the page in its language (content-block-bundle, objectClassname "PageTranslate", area "master").
 *
 * @template T of object
 *
 * @extends Entity<T>
 *
 * @implements TranslateChildInterface<T>
 * @implements CropperInterface<T>
 *
 * @use EntityTranslateChildTrait<T>
 * @use EntityFileCropperTrait<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
abstract class PageTranslate extends Entity implements PageTranslateInterface, TranslateChildInterface, CropperInterface, ComponentsInterface
{
  use EntityTimestampableTrait;

  /** @use EntityTranslateChildTrait<T> */
  use EntityTranslateChildTrait;

  /** @use EntityFileCropperTrait<T> */
  use EntityFileCropperTrait;

  use EntityComponentsTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var TranslateMasterInterface<T>
   */
  #[ORM\ManyToOne(targetEntity: PageInterface::class, inversedBy: 'translates', cascade: ['persist'])]
  #[ORM\JoinColumn(name: 'master_id', referencedColumnName: 'id')]
  protected TranslateMasterInterface $master;

  /**
   * @var string|null
   */
  #[AustralEntitySanitize('html')]
  #[ORM\Column(name: 'name', type: 'string', length: 255, nullable: false)]
  protected ?string $name = null;

  /**
   * @var string|null
   */
  #[AustralEntitySanitize('default')]
  #[ORM\Column(name: 'ref_h1', type: 'string', length: 255, nullable: true)]
  protected ?string $refH1 = null;

  /**
   * @var string|null
   */
  #[AustralEntitySanitize('html')]
  #[ORM\Column(name: 'summary', type: 'text', nullable: true)]
  protected ?string $summary = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'image', type: 'string', length: 255, nullable: true)]
  #[AustralFile\UploadParameters(configName: 'page_image', virtualNameField: 'imageReelname', altField: 'imageAlt')]
  #[AustralFile\ImageSize]
  #[AustralFile\Croppers(['desktop', 'tablet', 'mobile'])]
  protected ?string $image = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'image_reelname', type: 'string', length: 255, nullable: true)]
  protected ?string $imageReelname = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'image_alt', type: 'string', length: 255, nullable: true)]
  protected ?string $imageAlt = null;

  /**
   * PageTranslate constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->name ?? '';
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): ?string
  {
    return $this->name;
  }

  /**
   * {@inheritDoc}
   */
  public function setName(?string $name): static
  {
    $this->name = $name;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getRefH1(): ?string
  {
    return $this->refH1;
  }

  /**
   * {@inheritDoc}
   */
  public function setRefH1(?string $refH1): static
  {
    $this->refH1 = $refH1;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getRefH1OrDefault(): ?string
  {
    return $this->refH1 ?: $this->__toString();
  }

  /**
   * {@inheritDoc}
   */
  public function getSummary(): ?string
  {
    return $this->summary;
  }

  /**
   * {@inheritDoc}
   */
  public function setSummary(?string $summary): static
  {
    $this->summary = $summary;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getImage(): ?string
  {
    return $this->image;
  }

  /**
   * {@inheritDoc}
   */
  public function setImage(?string $image): static
  {
    $this->image = $image;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getImageAlt(): ?string
  {
    return $this->imageAlt;
  }

  /**
   * {@inheritDoc}
   */
  public function setImageAlt(?string $imageAlt): static
  {
    $this->imageAlt = $imageAlt;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getImageReelname(): ?string
  {
    return $this->imageReelname;
  }

  /**
   * {@inheritDoc}
   */
  public function setImageReelname(?string $imageReelname): static
  {
    $this->imageReelname = $imageReelname;

    return $this;
  }
}
