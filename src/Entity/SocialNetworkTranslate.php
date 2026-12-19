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
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateChildTrait;
use Austral\WebsiteBundle\Entity\Interfaces\SocialNetworkInterface;
use Austral\WebsiteBundle\Entity\Interfaces\SocialNetworkTranslateInterface;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral Social Network Translate Entity.
 *
 * The URL of a social network in a language (table austral_social_network_translate in the skeleton of the recipe,
 * the table of social-network-bundle 3.1).
 *
 * @template T of object
 *
 * @extends Entity<T>
 *
 * @implements TranslateChildInterface<T>
 *
 * @use EntityTranslateChildTrait<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
abstract class SocialNetworkTranslate extends Entity implements SocialNetworkTranslateInterface, TranslateChildInterface
{
  /** @use EntityTranslateChildTrait<T> */
  use EntityTranslateChildTrait;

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
  #[ORM\ManyToOne(targetEntity: SocialNetworkInterface::class, inversedBy: 'translates', cascade: ['persist'])]
  #[ORM\JoinColumn(name: 'master_id', referencedColumnName: 'id')]
  protected TranslateMasterInterface $master;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'url', type: 'string', length: 255, nullable: true)]
  protected ?string $url = null;

  /**
   * SocialNetworkTranslate constructor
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
  public function getUrl(): ?string
  {
    return $this->url;
  }

  /**
   * {@inheritDoc}
   */
  public function setUrl(?string $url): static
  {
    $this->url = $url;

    return $this;
  }
}
