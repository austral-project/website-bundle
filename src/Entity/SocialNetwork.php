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

use Austral\Contracts\Domain\FilterByDomainInterface;
use Austral\Contracts\File\CropperInterface;
use Austral\Contracts\File\FileInterface;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\DomainBundle\Attribute\DomainFilter;
use Austral\DomainBundle\Entity\Traits\FilterByDomainTrait;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityFileBundle\Attribute as AustralFile;
use Austral\EntityFileBundle\Entity\Traits\EntityFileCropperTrait;
use Austral\EntityFileBundle\Entity\Traits\EntityFileTrait;
use Austral\EntityTranslateBundle\Attribute\Translate;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateMasterTrait;
use Austral\WebsiteBundle\Entity\Interfaces\SocialNetworkInterface;
use Austral\WebsiteBundle\Entity\Interfaces\SocialNetworkTranslateInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use Ramsey\Uuid\Uuid;

/**
 * Austral Social Network Entity.
 *
 * A social network of the website (table austral_social_network in the skeleton of the recipe, the table of
 * social-network-bundle 3.1): its name, key, picto (an uploaded image cropped by the cropper "social_network_picto",
 * and/or a picto of graphic-items-bundle), position, whether it is shown, its domain (the social networks of all the
 * domains: domainId "for-all-domains") and its URL by language (SocialNetworkTranslate).
 *
 * The application gives the class of its translations (getTranslateClassname(), see the skeleton of the recipe).
 *
 * @template T of object
 *
 * @extends Entity<T>
 *
 * @implements TranslateMasterInterface<T>
 * @implements FileInterface<T>
 * @implements CropperInterface<T>
 * @implements FilterByDomainInterface<T>
 *
 * @use EntityTranslateMasterTrait<T>
 * @use EntityFileTrait<T>
 * @use EntityFileCropperTrait<T>
 * @use FilterByDomainTrait<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
#[Translate(relationClass: SocialNetworkTranslateInterface::class)]
#[DomainFilter(autoDomainId: true, forAllDomainEnabled: true)]
abstract class SocialNetwork extends Entity implements SocialNetworkInterface, TranslateMasterInterface, FileInterface, CropperInterface, FilterByDomainInterface
{
  /** @use EntityTranslateMasterTrait<T> */
  use EntityTranslateMasterTrait;

  /** @use EntityFileTrait<T> */
  use EntityFileTrait;

  /** @use EntityFileCropperTrait<T> */
  use EntityFileCropperTrait;

  /** @use FilterByDomainTrait<T> */
  use FilterByDomainTrait;

  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var Collection<int, TranslateChildInterface<T>>
   */
  #[ORM\OneToMany(targetEntity: SocialNetworkTranslateInterface::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'name', type: 'string', length: 255, nullable: true)]
  protected ?string $name = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'keyname', type: 'string', length: 255, nullable: true)]
  protected ?string $keyname = null;

  /**
   * @var bool|null NULL in the rows of the 3.1 (nullable column): not active
   */
  #[ORM\Column(name: 'is_active', type: 'boolean', nullable: true)]
  protected ?bool $isActive = false;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'graphic_item_icon', type: 'string', length: 255, nullable: true)]
  protected ?string $graphicItemIcon = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'picto', type: 'string', length: 255, nullable: true)]
  #[AustralFile\UploadParameters(configName: 'social_network_picto', virtualNameField: 'pictoReelname', altField: 'pictoAlt')]
  #[AustralFile\ImageSize]
  #[AustralFile\Croppers(['social_network_picto'])]
  protected ?string $picto = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'picto_reelname', type: 'string', length: 255, nullable: true)]
  protected ?string $pictoReelname = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'picto_alt', type: 'string', length: 255, nullable: true)]
  protected ?string $pictoAlt = null;

  /**
   * @var int|null
   */
  #[Gedmo\SortablePosition]
  #[ORM\Column(name: 'position', type: 'integer', nullable: false)]
  protected ?int $position = null;

  /**
   * SocialNetwork constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->translates = new ArrayCollection();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->name ?? '';
  }

  /**
   * createNewTranslateByLanguage
   * A new translation (class of getTranslateClassname()) in the current language, the referent when it is the first
   * one.
   *
   * @return TranslateChildInterface<T>
   *
   * @throws \LogicException when the class of the translations does not implement SocialNetworkTranslateInterface
   */
  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    $class = $this->getTranslateClassname();
    /** @var TranslateChildInterface<T> $translate */
    $translate = new $class();
    if (!$translate instanceof SocialNetworkTranslateInterface)
    {
      throw new \LogicException(\sprintf('The translation "%s" of "%s" must implement %s.', $class, static::class, SocialNetworkTranslateInterface::class));
    }
    $translate->setMaster($this);
    $translate->setIsReferent(0 === \count($this->getTranslatesByLanguage()));
    $translate->setLanguage($this->getLanguageCurrent());
    $this->setTranslateCurrent($translate);

    return $translate;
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
  public function getKeyname(): ?string
  {
    return $this->keyname;
  }

  /**
   * {@inheritDoc}
   */
  public function setKeyname(?string $keyname): static
  {
    $this->keyname = null !== $keyname && '' !== $keyname ? $this->keynameGenerator($keyname) : null;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getIsActive(): bool
  {
    return true === $this->isActive;
  }

  /**
   * {@inheritDoc}
   */
  public function setIsActive(bool $isActive): static
  {
    $this->isActive = $isActive;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getGraphicItemIcon(): ?string
  {
    return $this->graphicItemIcon;
  }

  /**
   * {@inheritDoc}
   */
  public function setGraphicItemIcon(?string $graphicItemIcon): static
  {
    $this->graphicItemIcon = $graphicItemIcon;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getPicto(): ?string
  {
    return $this->picto;
  }

  /**
   * {@inheritDoc}
   */
  public function setPicto(?string $picto): static
  {
    $this->picto = $picto;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getPictoReelname(): ?string
  {
    return $this->pictoReelname;
  }

  /**
   * {@inheritDoc}
   */
  public function setPictoReelname(?string $pictoReelname): static
  {
    $this->pictoReelname = $pictoReelname;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getPictoAlt(): ?string
  {
    return $this->pictoAlt;
  }

  /**
   * {@inheritDoc}
   */
  public function setPictoAlt(?string $pictoAlt): static
  {
    $this->pictoAlt = $pictoAlt;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getPosition(): ?int
  {
    return $this->position;
  }

  /**
   * {@inheritDoc}
   */
  public function setPosition(?int $position): static
  {
    $this->position = $position;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getUrl(): ?string
  {
    return $this->currentTranslation()?->getUrl();
  }

  /**
   * setUrl
   * The URL of the current translation (the first one is created when the social network has none).
   *
   * @param string|null $url
   *
   * @return $this
   */
  public function setUrl(?string $url): static
  {
    $this->translationForWrite()->setUrl($url);

    return $this;
  }

  /**
   * currentTranslation
   * The current translation, never created (a read never changes the social network).
   *
   * @return SocialNetworkTranslateInterface|null
   */
  private function currentTranslation(): ?SocialNetworkTranslateInterface
  {
    $translate = $this->getTranslateCurrent();

    return $translate instanceof SocialNetworkTranslateInterface ? $translate : null;
  }

  /**
   * translationForWrite
   * The current translation, to write in it: the first one is created when the social network has none.
   *
   * @return SocialNetworkTranslateInterface
   *
   * @throws \LogicException when the social network has translations but none in its current language, or when the translation
   *                         does not implement SocialNetworkTranslateInterface
   */
  private function translationForWrite(): SocialNetworkTranslateInterface
  {
    $translate = $this->getTranslateForWrite();
    if (!$translate instanceof SocialNetworkTranslateInterface)
    {
      throw new \LogicException(\sprintf('The translation of "%s" must implement %s.', static::class, SocialNetworkTranslateInterface::class));
    }

    return $translate;
  }
}
