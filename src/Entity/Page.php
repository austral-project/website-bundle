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
use Austral\EntityFileBundle\Bridge\EntityTranslate\Entity\Traits\EntityFileCropperTranslateMasterTrait;
use Austral\EntityFileBundle\Entity\Traits\EntityFileTrait;
use Austral\EntityTranslateBundle\Attribute\Translate;
use Austral\SeoBundle\Attribute\UrlParameterObject;
use Austral\SeoBundle\Entity\Interfaces\TreePageInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterAwareInterface;
use Austral\SeoBundle\Entity\Traits\UrlParameterTrait;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\Entity\Interfaces\PageTranslateInterface;
use Austral\WebsiteBundle\Entity\Traits\EntityTemplateTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use Ramsey\Uuid\Uuid;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

/**
 * Austral Page Entity.
 *
 * A page of the website (table austral_website_page in the skeleton of the recipe): a tree of pages by domain sorted
 * by position (the homepage at its root), a URL by language (seo-bundle: its last segment is its name, empty for the
 * homepage), the pages of all the domains (domainId "for-all-domains"), a key unique in its domain, a template, the
 * classes of the objects it lists (entityExtends) and its translations (PageTranslate: name, H1, summary, image and
 * the content blocks of the area "master").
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
 * @implements TreePageInterface<T>
 *
 * @use EntityFileTrait<T>
 * @use EntityFileCropperTranslateMasterTrait<T>
 * @use FilterByDomainTrait<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
#[Translate(relationClass: PageTranslateInterface::class)]
#[UrlParameterObject(methodGenerateLastPath: 'stringToLastPath', methodUrlName: 'getName')]
#[DomainFilter(autoDomainId: true, forAllDomainEnabled: true)]
#[UniqueEntity(fields: ['domainId', 'keyname'], errorPath: 'keyname')]
abstract class Page extends Entity implements PageInterface, TranslateMasterInterface, FileInterface, CropperInterface, FilterByDomainInterface, TreePageInterface, UrlParameterAwareInterface
{
  use EntityTimestampableTrait;

  /** @use EntityFileTrait<T> */
  use EntityFileTrait;

  /** @use EntityFileCropperTranslateMasterTrait<T> */
  use EntityFileCropperTranslateMasterTrait;

  use EntityTemplateTrait;

  /** @use FilterByDomainTrait<T> */
  use FilterByDomainTrait;

  use UrlParameterTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'keyname', type: 'string', length: self::KEYNAME_MAX_LENGTH, nullable: false)]
  protected ?string $keyname = null;

  /**
   * @var Collection<int, TranslateChildInterface<T>>
   */
  #[ORM\OneToMany(targetEntity: PageTranslateInterface::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  /**
   * @var PageInterface|null
   */
  #[Gedmo\SortableGroup]
  #[ORM\ManyToOne(targetEntity: PageInterface::class, inversedBy: 'children')]
  #[ORM\JoinColumn(referencedColumnName: 'id', onDelete: 'CASCADE')]
  protected ?PageInterface $parent = null;

  /**
   * @var Collection<int, PageInterface>
   */
  #[ORM\OneToMany(targetEntity: PageInterface::class, mappedBy: 'parent')]
  #[ORM\OrderBy(['position' => 'ASC'])]
  protected Collection $children;

  /**
   * @var int|null
   */
  #[Gedmo\SortablePosition]
  #[ORM\Column(name: 'position', type: 'integer', nullable: false)]
  protected ?int $position = null;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_homepage', type: 'boolean', nullable: true, options: ['default' => false])]
  protected bool $isHomepage = false;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'austral_picto_class', type: 'string', length: 50, nullable: true)]
  protected ?string $australPictoClass = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'entity_extends', type: 'string', length: 128, nullable: true)]
  protected ?string $entityExtends = null;

  /**
   * Page constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->translates = new ArrayCollection();
    $this->children = new ArrayCollection();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return (string) $this->getName();
  }

  /**
   * createNewTranslateByLanguage
   * A new translation (class of getTranslateClassname()) in the current language, the referent when it is the first
   * one.
   *
   * @return TranslateChildInterface<T>
   *
   * @throws \LogicException when the class of the translations does not implement PageTranslateInterface
   */
  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    $class = $this->getTranslateClassname();
    /** @var TranslateChildInterface<T> $translate */
    $translate = new $class();
    if (!$translate instanceof PageTranslateInterface)
    {
      throw new \LogicException(\sprintf('The translation "%s" of "%s" must implement %s.', $class, static::class, PageTranslateInterface::class));
    }
    $translate->setMaster($this);
    $translate->setIsReferent(0 === \count($this->getTranslatesByLanguage()));
    $translate->setLanguage($this->getLanguageCurrent());
    $this->setTranslateCurrent($translate);

    return $translate;
  }

  /**
   * stringToLastPath
   * The last segment of the URL of the page (seo-bundle): none for the homepage, its name otherwise.
   *
   * @return string|null
   */
  public function stringToLastPath(): ?string
  {
    return $this->isHomepage ? null : $this->__toString();
  }

  /**
   * {@inheritDoc}
   */
  public function getTreePageParent(?string $domainId = null): ?TreePageInterface
  {
    return $this->parent instanceof TreePageInterface ? $this->parent : null;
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
  public function getParent(): ?PageInterface
  {
    return $this->parent;
  }

  /**
   * {@inheritDoc}
   */
  public function setParent(?PageInterface $parent): static
  {
    $this->parent = $parent;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getPageParent(): ?PageInterface
  {
    return $this->parent;
  }

  /**
   * getParentId
   *
   * @return string|null
   */
  public function getParentId(): ?string
  {
    return $this->parent?->getId();
  }

  /**
   * {@inheritDoc}
   */
  public function getChildren(): Collection
  {
    return $this->children;
  }

  /**
   * {@inheritDoc}
   */
  public function addChild(PageInterface $child): static
  {
    if (!$this->children->contains($child))
    {
      $this->children->add($child);
      $child->setParent($this);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function removeChild(PageInterface $child): static
  {
    if ($this->children->contains($child))
    {
      $this->children->removeElement($child);
      $child->setParent(null);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getHomepage(): PageInterface
  {
    $page = $this;
    while (!$page->getIsHomepage() && null !== ($parent = $page->getParent()))
    {
      $page = $parent;
    }

    return $page;
  }

  /**
   * {@inheritDoc}
   */
  public function getIsHomepage(): bool
  {
    return $this->isHomepage;
  }

  /**
   * {@inheritDoc}
   */
  public function setIsHomepage(bool $isHomepage): static
  {
    $this->isHomepage = $isHomepage;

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
  public function getAustralPictoClass(): string
  {
    return $this->australPictoClass ?: ($this->isHomepage ? 'austral-picto-home' : 'austral-picto-file-paper');
  }

  /**
   * {@inheritDoc}
   */
  public function setAustralPictoClass(?string $australPictoClass = null): static
  {
    $this->australPictoClass = $australPictoClass;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getEntityExtends(): ?string
  {
    return $this->entityExtends;
  }

  /**
   * {@inheritDoc}
   */
  public function setEntityExtends(?string $entityExtends): static
  {
    $this->entityExtends = $entityExtends;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getEntityExtendsClasses(): array
  {
    $classes = [];
    foreach (explode(self::ENTITY_EXTENDS_SEPARATOR, (string) $this->entityExtends) as $class)
    {
      $class = trim($class);
      if ('' !== $class)
      {
        $classes[] = $class;
      }
    }

    return $classes;
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): ?string
  {
    return $this->currentTranslation()?->getName();
  }

  /**
   * setName
   * The name of the current translation (the first one is created when the page has none).
   *
   * @param string|null $name
   *
   * @return $this
   */
  public function setName(?string $name): static
  {
    $this->translationForWrite()->setName($name);

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getRefH1(): ?string
  {
    return $this->currentTranslation()?->getRefH1();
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
    $this->translationForWrite()->setRefH1($refH1);

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getRefH1OrDefault(): ?string
  {
    return $this->currentTranslation()?->getRefH1OrDefault();
  }

  /**
   * {@inheritDoc}
   */
  public function getSummary(): ?string
  {
    return $this->currentTranslation()?->getSummary();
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
    $this->translationForWrite()->setSummary($summary);

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getImage(): ?string
  {
    return $this->currentTranslation()?->getImage();
  }

  /**
   * setImage
   *
   * @param string|null $image
   *
   * @return $this
   */
  public function setImage(?string $image): static
  {
    $this->translationForWrite()->setImage($image);

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getImageAlt(): ?string
  {
    return $this->currentTranslation()?->getImageAlt();
  }

  /**
   * setImageAlt
   *
   * @param string|null $imageAlt
   *
   * @return $this
   */
  public function setImageAlt(?string $imageAlt): static
  {
    $this->translationForWrite()->setImageAlt($imageAlt);

    return $this;
  }

  /**
   * getImageReelname
   *
   * @return string|null
   */
  public function getImageReelname(): ?string
  {
    return $this->currentTranslation()?->getImageReelname();
  }

  /**
   * setImageReelname
   *
   * @param string|null $imageReelname
   *
   * @return $this
   */
  public function setImageReelname(?string $imageReelname): static
  {
    $this->translationForWrite()->setImageReelname($imageReelname);

    return $this;
  }

  /**
   * getImageFilenameRewrite
   * The name of the file of the image of the current translation.
   *
   * @return string|null
   */
  public function getImageFilenameRewrite(): ?string
  {
    return $this->getImageReelname();
  }

  /**
   * currentTranslation
   * The current translation, never created (a read never changes the page).
   *
   * @return PageTranslateInterface|null
   */
  private function currentTranslation(): ?PageTranslateInterface
  {
    $translate = $this->getTranslateCurrent();

    return $translate instanceof PageTranslateInterface ? $translate : null;
  }

  /**
   * translationForWrite
   * The current translation, to write in it: the first one is created when the page has none.
   *
   * @return PageTranslateInterface
   *
   * @throws \LogicException when the page has translations but none in its current language, or when the translation
   *                         does not implement PageTranslateInterface
   */
  private function translationForWrite(): PageTranslateInterface
  {
    $translate = $this->getTranslateForWrite();
    if (!$translate instanceof PageTranslateInterface)
    {
      throw new \LogicException(\sprintf('The translation of "%s" must implement %s.', static::class, PageTranslateInterface::class));
    }

    return $translate;
  }
}
