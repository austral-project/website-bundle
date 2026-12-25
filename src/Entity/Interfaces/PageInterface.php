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

namespace Austral\WebsiteBundle\Entity\Interfaces;

use Austral\Contracts\Entity\EntityInterface;
use Doctrine\Common\Collections\Collection;

/**
 * Austral Page Interface.
 *
 * A page of the website: a tree of pages by domain (parent, children, homepage), its translations (name, H1, summary,
 * image) and the classes of the objects listed by the page (entityExtends). It owns the container "hero-banner"
 * (HeroBannerInterface).
 *
 * @extends EntityInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface PageInterface extends EntityInterface, HeroBannerInterface
{
  /**
   * Separator of the classes of entityExtends.
   */
  public const string ENTITY_EXTENDS_SEPARATOR = ',';

  /**
   * Length of the column of the key.
   */
  public const int KEYNAME_MAX_LENGTH = 128;

  /**
   * getKeyname
   *
   * @return string|null
   */
  public function getKeyname(): ?string;

  /**
   * setKeyname
   * The value is turned into a key (keynameGenerator()).
   *
   * @param string|null $keyname
   *
   * @return $this
   */
  public function setKeyname(?string $keyname): static;

  /**
   * getParent
   *
   * @return PageInterface|null
   */
  public function getParent(): ?PageInterface;

  /**
   * setParent
   *
   * @param PageInterface|null $parent
   *
   * @return $this
   */
  public function setParent(?PageInterface $parent): static;

  /**
   * getPageParent
   * The parent page (alias of getParent(), kept for the templates).
   *
   * @return PageInterface|null
   */
  public function getPageParent(): ?PageInterface;

  /**
   * getChildren
   *
   * @return Collection<int, PageInterface>
   */
  public function getChildren(): Collection;

  /**
   * addChild
   *
   * @param PageInterface $child
   *
   * @return $this
   */
  public function addChild(PageInterface $child): static;

  /**
   * removeChild
   *
   * @param PageInterface $child
   *
   * @return $this
   */
  public function removeChild(PageInterface $child): static;

  /**
   * getHomepage
   * The homepage of the tree of the page: the page itself, or its first ancestor that is a homepage, or its root.
   *
   * @return PageInterface
   */
  public function getHomepage(): PageInterface;

  /**
   * getIsHomepage
   *
   * @return bool
   */
  public function getIsHomepage(): bool;

  /**
   * setIsHomepage
   *
   * @param bool $isHomepage
   *
   * @return $this
   */
  public function setIsHomepage(bool $isHomepage): static;

  /**
   * getPosition
   *
   * @return int|null
   */
  public function getPosition(): ?int;

  /**
   * setPosition
   *
   * @param int|null $position
   *
   * @return $this
   */
  public function setPosition(?int $position): static;

  /**
   * getAustralPictoClass
   * The picto of the page in the admin, the picto of the homepage or of a page by default.
   *
   * @return string
   */
  public function getAustralPictoClass(): string;

  /**
   * setAustralPictoClass
   *
   * @param string|null $australPictoClass
   *
   * @return $this
   */
  public function setAustralPictoClass(?string $australPictoClass = null): static;

  /**
   * getEntityExtends
   * The classes of the objects listed by the page (separated by ENTITY_EXTENDS_SEPARATOR): the page is the parent of
   * the URL of these objects in its domain.
   *
   * @return string|null
   */
  public function getEntityExtends(): ?string;

  /**
   * setEntityExtends
   *
   * @param string|null $entityExtends
   *
   * @return $this
   */
  public function setEntityExtends(?string $entityExtends): static;

  /**
   * getEntityExtendsClasses
   * The classes of entityExtends, trimmed, without the empty ones.
   *
   * @return list<string>
   */
  public function getEntityExtendsClasses(): array;

  /**
   * getName
   * The name of the current translation.
   *
   * @return string|null
   *
   * @throws \Exception
   */
  public function getName(): ?string;

  /**
   * getRefH1
   * The H1 of the current translation.
   *
   * @return string|null
   *
   * @throws \Exception
   */
  public function getRefH1(): ?string;

  /**
   * getRefH1OrDefault
   * The H1 of the current translation, its name without H1.
   *
   * @return string|null
   *
   * @throws \Exception
   */
  public function getRefH1OrDefault(): ?string;

  /**
   * getSummary
   * The summary of the current translation.
   *
   * @return string|null
   *
   * @throws \Exception
   */
  public function getSummary(): ?string;

  /**
   * getImage
   * The image of the current translation.
   *
   * @return string|null
   *
   * @throws \Exception
   */
  public function getImage(): ?string;

  /**
   * getImageAlt
   * The alternative text of the image of the current translation.
   *
   * @return string|null
   *
   * @throws \Exception
   */
  public function getImageAlt(): ?string;
}
