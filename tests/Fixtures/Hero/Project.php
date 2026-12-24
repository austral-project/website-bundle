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

namespace Austral\WebsiteBundle\Tests\Fixtures\Hero;

use Austral\Contracts\File\FileInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityFileBundle\Entity\Traits\EntityFileTrait;
use Austral\WebsiteBundle\Entity\Interfaces\HeroBannerInterface;
use Ramsey\Uuid\Uuid;

/**
 * An entity of the application with a hero banner that is not a page (e.g. the projects of a portfolio): its own H1,
 * summary and image (field "image"), without translation. Not mapped by Doctrine.
 *
 * @extends Entity<object>
 *
 * @implements FileInterface<object>
 */
class Project extends Entity implements HeroBannerInterface, FileInterface
{
  /** @use EntityFileTrait<object> */
  use EntityFileTrait;

  /**
   * @var string
   */
  protected string $id;

  /**
   * @var string|null
   */
  protected ?string $refH1 = null;

  /**
   * @var string|null
   */
  protected ?string $summary = null;

  /**
   * @var string|null
   */
  protected ?string $image = null;

  /**
   * @var string|null
   */
  protected ?string $imageAlt = null;

  /**
   * Project constructor
   *
   * @param string $name
   */
  public function __construct(protected string $name = '')
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
  }

  /**
   * {@inheritDoc}
   */
  public function getId(): string
  {
    return $this->id;
  }

  /**
   * getName
   *
   * @return string
   */
  public function getName(): string
  {
    return $this->name;
  }

  /**
   * setRefH1
   *
   * @param string|null $refH1
   *
   * @return $this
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
    return null !== $this->refH1 && '' !== $this->refH1 ? $this->refH1 : $this->name;
  }

  /**
   * {@inheritDoc}
   */
  public function getSummary(): ?string
  {
    return $this->summary;
  }

  /**
   * setSummary
   *
   * @param string|null $summary
   *
   * @return $this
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
   * setImage
   *
   * @param string|null $image
   * @param string|null $imageAlt
   *
   * @return $this
   */
  public function setImage(?string $image, ?string $imageAlt = null): static
  {
    $this->image = $image;
    $this->imageAlt = $imageAlt;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getImageAlt(): ?string
  {
    return $this->imageAlt;
  }
}
