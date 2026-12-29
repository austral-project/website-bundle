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

use Austral\Contracts\File\FileInterface;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityFileBundle\Entity\Traits\EntityFileTrait;
use Austral\EntityTranslateBundle\Attribute\Translate;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateMasterTrait;
use Austral\WebsiteBundle\Config\ConfigType;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigInterface;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigTranslateInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral Config Entity.
 *
 * A variable of the website (table austral_website_config in the skeleton of the recipe), replaced in the pages by
 * its value (%keyname%): its name, key, type (ConfigType) and function, its values by language (ConfigTranslate) and,
 * with withDomain, its values by domain. The files of the translations are uploaded through the variable (#[Translate]
 * merges the mapping of the files of ConfigTranslate).
 *
 * The application gives the class of its translations (getTranslateClassname(), see the skeleton of the recipe).
 *
 * @template T of object
 *
 * @extends Entity<T>
 *
 * @implements TranslateMasterInterface<T>
 * @implements FileInterface<T>
 *
 * @use EntityTranslateMasterTrait<T>
 * @use EntityFileTrait<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
#[Translate(relationClass: ConfigTranslateInterface::class)]
abstract class Config extends Entity implements ConfigInterface, TranslateMasterInterface, FileInterface
{
  /** @use EntityTranslateMasterTrait<T> */
  use EntityTranslateMasterTrait;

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
   * @var string|null
   */
  #[ORM\Column(name: 'name', type: 'string', length: 255, nullable: false)]
  protected ?string $name = null;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'with_domain', type: 'boolean', nullable: true, options: ['default' => false])]
  protected bool $withDomain = false;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'keyname', type: 'string', length: self::KEYNAME_MAX_LENGTH, nullable: false)]
  protected ?string $keyname = null;

  /**
   * @var Collection<int, TranslateChildInterface<T>>
   */
  #[ORM\OneToMany(targetEntity: ConfigTranslateInterface::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  /**
   * @var string
   */
  #[ORM\Column(name: 'type', type: 'string', length: 255, nullable: false)]
  protected string $type = ConfigType::Text->value;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'function_name', type: 'string', length: 255, nullable: true)]
  protected ?string $functionName = null;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_exposed', type: 'boolean', nullable: false, options: ['default' => false])]
  protected bool $isExposed = false;

  /**
   * Config constructor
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
   * @throws \LogicException when the class of the translations does not implement ConfigTranslateInterface
   */
  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    $class = $this->getTranslateClassname();
    /** @var TranslateChildInterface<T> $translate */
    $translate = new $class();
    if (!$translate instanceof ConfigTranslateInterface)
    {
      throw new \LogicException(\sprintf('The translation "%s" of "%s" must implement %s.', $class, static::class, ConfigTranslateInterface::class));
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
  public function getType(): string
  {
    return $this->type;
  }

  /**
   * {@inheritDoc}
   */
  public function setType(string $type): static
  {
    $this->type = $type;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getWithDomain(): bool
  {
    return $this->withDomain;
  }

  /**
   * {@inheritDoc}
   */
  public function setWithDomain(bool $withDomain): static
  {
    $this->withDomain = $withDomain;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getIsExposed(): bool
  {
    return $this->isExposed;
  }

  /**
   * {@inheritDoc}
   */
  public function setIsExposed(bool $isExposed): static
  {
    $this->isExposed = $isExposed;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getFunctionName(): ?string
  {
    return $this->functionName;
  }

  /**
   * {@inheritDoc}
   */
  public function setFunctionName(?string $functionName): static
  {
    $this->functionName = $functionName;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getContentText(): ?string
  {
    return $this->currentTranslation()?->getContentText();
  }

  /**
   * setContentText
   * The text of the current translation (the first one is created when the variable has none).
   *
   * @param string|null $contentText
   *
   * @return $this
   */
  public function setContentText(?string $contentText): static
  {
    $this->translationForWrite()->setContentText($contentText);

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getContentBoolean(): bool
  {
    return (bool) $this->currentTranslation()?->getContentBoolean();
  }

  /**
   * setContentBoolean
   *
   * @param bool $contentBoolean
   *
   * @return $this
   */
  public function setContentBoolean(bool $contentBoolean): static
  {
    $this->translationForWrite()->setContentBoolean($contentBoolean);

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getInternalLink(): ?string
  {
    return $this->currentTranslation()?->getInternalLink();
  }

  /**
   * setInternalLink
   *
   * @param string|null $internalLink
   *
   * @return $this
   */
  public function setInternalLink(?string $internalLink): static
  {
    $this->translationForWrite()->setInternalLink($internalLink);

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
  public function getFile(): ?string
  {
    return $this->currentTranslation()?->getFile();
  }

  /**
   * setFile
   *
   * @param string|null $file
   *
   * @return $this
   */
  public function setFile(?string $file): static
  {
    $this->translationForWrite()->setFile($file);

    return $this;
  }

  /**
   * currentTranslation
   * The current translation, never created (a read never changes the variable).
   *
   * @return ConfigTranslateInterface|null
   */
  private function currentTranslation(): ?ConfigTranslateInterface
  {
    $translate = $this->getTranslateCurrent();

    return $translate instanceof ConfigTranslateInterface ? $translate : null;
  }

  /**
   * translationForWrite
   * The current translation, to write in it: the first one is created when the variable has none.
   *
   * @return ConfigTranslateInterface
   *
   * @throws \LogicException when the variable has translations but none in its current language, or when the translation
   *                         does not implement ConfigTranslateInterface
   */
  private function translationForWrite(): ConfigTranslateInterface
  {
    $translate = $this->getTranslateForWrite();
    if (!$translate instanceof ConfigTranslateInterface)
    {
      throw new \LogicException(\sprintf('The translation of "%s" must implement %s.', static::class, ConfigTranslateInterface::class));
    }

    return $translate;
  }
}
