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

use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Attribute\AustralEntitySanitize;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityFileBundle\Attribute as AustralFile;
use Austral\EntityFileBundle\Entity\Traits\EntityFileTrait;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateChildTrait;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigInterface;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigTranslateInterface;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigValueByDomainInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral Config Translate Entity.
 *
 * The values of a variable in a language (table austral_website_config_translate in the skeleton of the recipe): text,
 * boolean, internal link, image (default image rule) and file (rule default_file), and its values by domain in this
 * language.
 *
 * @template T of object
 *
 * @extends Entity<T>
 *
 * @implements TranslateChildInterface<T>
 *
 * @use EntityTranslateChildTrait<T>
 * @use EntityFileTrait<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
abstract class ConfigTranslate extends Entity implements ConfigTranslateInterface, TranslateChildInterface
{
  /** @use EntityTranslateChildTrait<T> */
  use EntityTranslateChildTrait;

  /** @use EntityFileTrait<T> */
  use EntityFileTrait;

  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var TranslateMasterInterface<T>
   */
  #[ORM\ManyToOne(targetEntity: ConfigInterface::class, inversedBy: 'translates', cascade: ['persist'])]
  #[ORM\JoinColumn(name: 'master_id', referencedColumnName: 'id')]
  protected TranslateMasterInterface $master;

  /**
   * @var Collection<int, ConfigValueByDomainInterface>
   */
  #[ORM\OneToMany(targetEntity: ConfigValueByDomainInterface::class, mappedBy: 'config', cascade: ['persist', 'remove'])]
  protected Collection $valuesByDomain;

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
   * ConfigTranslate constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->valuesByDomain = new ArrayCollection();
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

  /**
   * {@inheritDoc}
   */
  public function getValuesByDomain(): Collection
  {
    return $this->valuesByDomain;
  }

  /**
   * {@inheritDoc}
   */
  public function setValuesByDomain(Collection $valuesByDomain): static
  {
    $this->valuesByDomain = $valuesByDomain;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function addValueByDomain(ConfigValueByDomainInterface $valueByDomain): static
  {
    if (!$this->valuesByDomain->contains($valueByDomain))
    {
      $valueByDomain->setConfig($this);
      $this->valuesByDomain->add($valueByDomain);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getValueByDomainId(string $domainId): ?ConfigValueByDomainInterface
  {
    foreach ($this->valuesByDomain as $valueByDomain)
    {
      if ($valueByDomain->getDomainId() === $domainId)
      {
        return $valueByDomain;
      }
    }

    return null;
  }
}
