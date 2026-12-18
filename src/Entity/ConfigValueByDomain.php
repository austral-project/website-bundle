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

use Austral\DomainBundle\Entity\Traits\FilterByDomainTrait;
use Austral\EntityBundle\Attribute\AustralEntitySanitize;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityFileBundle\Attribute as AustralFile;
use Austral\EntityFileBundle\Entity\Traits\EntityFileTrait;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigTranslateInterface;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigValueByDomainInterface;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral Config Value By Domain Entity.
 *
 * The values of a variable for a domain, in the language of its translation (table
 * austral_website_config_value_by_domain in the skeleton of the recipe): used when the variable has withDomain.
 *
 * Not generic: ConfigValueByDomainInterface fixes the entity type to object (FileInterface<object>,
 * FilterByDomainInterface<object>).
 *
 * @extends Entity<object>
 *
 * @use EntityFileTrait<object>
 * @use FilterByDomainTrait<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
abstract class ConfigValueByDomain extends Entity implements ConfigValueByDomainInterface
{
  /** @use EntityFileTrait<object> */
  use EntityFileTrait;

  /** @use FilterByDomainTrait<object> */
  use FilterByDomainTrait;

  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var ConfigTranslateInterface|null
   */
  #[ORM\ManyToOne(targetEntity: ConfigTranslateInterface::class, inversedBy: 'valuesByDomain', cascade: ['persist'])]
  #[ORM\JoinColumn(name: 'config_id', referencedColumnName: 'id')]
  protected ?ConfigTranslateInterface $config = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'image', type: 'string', length: 255, nullable: true)]
  #[AustralFile\UploadParameters(configName: 'default_image')]
  #[AustralFile\ImageSize]
  protected ?string $image = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'file', type: 'string', length: 255, nullable: true)]
  #[AustralFile\UploadParameters(configName: 'default_file')]
  protected ?string $file = null;

  /**
   * @var string|null
   */
  #[AustralEntitySanitize('html')]
  #[ORM\Column(name: 'content_text', type: 'text', nullable: true)]
  protected ?string $contentText = null;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'content_boolean', type: 'boolean', nullable: true)]
  protected bool $contentBoolean = false;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'internal_link', type: 'string', length: 255, nullable: true)]
  protected ?string $internalLink = null;

  /**
   * ConfigValueByDomain constructor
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
    return $this->id;
  }

  /**
   * {@inheritDoc}
   */
  public function getConfig(): ?ConfigTranslateInterface
  {
    return $this->config;
  }

  /**
   * {@inheritDoc}
   */
  public function setConfig(ConfigTranslateInterface $config): static
  {
    $this->config = $config;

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
  public function getFile(): ?string
  {
    return $this->file;
  }

  /**
   * {@inheritDoc}
   */
  public function setFile(?string $file): static
  {
    $this->file = $file;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getContentText(): ?string
  {
    return $this->contentText;
  }

  /**
   * {@inheritDoc}
   */
  public function setContentText(?string $contentText): static
  {
    $this->contentText = $contentText;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getContentBoolean(): bool
  {
    return $this->contentBoolean;
  }

  /**
   * {@inheritDoc}
   */
  public function setContentBoolean(bool $contentBoolean): static
  {
    $this->contentBoolean = $contentBoolean;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getInternalLink(): ?string
  {
    return $this->internalLink;
  }

  /**
   * {@inheritDoc}
   */
  public function setInternalLink(?string $internalLink): static
  {
    $this->internalLink = $internalLink;

    return $this;
  }
}
