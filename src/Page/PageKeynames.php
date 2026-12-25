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

namespace Austral\WebsiteBundle\Page;

use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;

/**
 * Austral Page Keynames.
 *
 * The key of a page stays unique in its domain: the key itself when it is free, else "<key>-2", "<key>-3"... (a long key
 * is shortened: PageInterface::KEYNAME_MAX_LENGTH). Used when
 * a page is copied into a domain (PageDuplicateListener) and when pages are reattached to a domain
 * (PageDomainReassignListener). The keys given in the same operation and not saved yet are reserved by the caller
 * ($reserved). No state: one query by key.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class PageKeynames
{
  /**
   * Characters kept for the number added to a long key.
   */
  public const int NUMBER_LENGTH = 10;

  /**
   * PageKeynames constructor
   *
   * @param PageEntityManager $pageEntityManager
   */
  public function __construct(private readonly PageEntityManager $pageEntityManager)
  {
  }

  /**
   * unique
   * A key free in the domains given, made from a key ("-2", "-3"... added when it is taken); the key returned is
   * added to $reserved.
   *
   * @param string              $keyname
   * @param list<string>|null   $domainIds   Domains of the pages (PageDomainIds), null: whatever their domain
   * @param array<string, true> $reserved    Keys already given in the same operation (not saved yet)
   * @param list<string>        $excludedIds Pages whose key is not read (pages moved with their key)
   *
   * @return string
   */
  public function unique(string $keyname, ?array $domainIds, array &$reserved = [], array $excludedIds = []): string
  {
    $taken = $reserved;
    $prefix = mb_substr($keyname, 0, PageInterface::KEYNAME_MAX_LENGTH - self::NUMBER_LENGTH);
    foreach ($this->pageEntityManager->getRepository()?->selectKeynamesLike($prefix, $domainIds, $excludedIds) ?? [] as $takenKeyname)
    {
      $taken[$takenKeyname] = true;
    }
    $candidate = $keyname;
    for ($number = 2; \array_key_exists($candidate, $taken); ++$number)
    {
      $candidate = mb_substr($keyname, 0, PageInterface::KEYNAME_MAX_LENGTH - \strlen("-{$number}"))."-{$number}";
    }
    $reserved[$candidate] = true;

    return $candidate;
  }
}
