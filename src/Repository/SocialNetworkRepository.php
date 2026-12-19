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

namespace Austral\WebsiteBundle\Repository;

use Austral\EntityBundle\Repository\EntityRepository;
use Austral\WebsiteBundle\Entity\Interfaces\SocialNetworkInterface;
use Austral\WebsiteBundle\Repository\Traits\FilterByDomainQueryTrait;

/**
 * Austral Social Network Repository.
 *
 * The social networks of a domain are filtered by the values of PageDomainIds, as the pages; a social network without
 * domain (domainId NULL, saved by 3.1 before the domains) belongs to the master domain ("master" in the values).
 *
 * @extends EntityRepository<SocialNetworkInterface>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class SocialNetworkRepository extends EntityRepository
{
  use FilterByDomainQueryTrait;

  /**
   * selectActive
   * The active social networks of the domains with all their translations (the language is chosen in memory), by
   * position.
   *
   * @param list<string>|null $domainIds Domains of the social networks (PageDomainIds), null: whatever their domain
   *
   * @return list<SocialNetworkInterface>
   */
  public function selectActive(?array $domainIds): array
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->leftJoin('root.translates', 'translates')->addSelect('translates')
      ->where('root.isActive = :isActive')
      ->setParameter('isActive', true)
      ->orderBy('root.position', 'ASC');
    $this->filterByDomain($queryBuilder, $domainIds);
    $socialNetworks = $queryBuilder->getQuery()->getResult();

    return array_values(array_filter(\is_array($socialNetworks) ? $socialNetworks : [], static fn (mixed $socialNetwork): bool => $socialNetwork instanceof SocialNetworkInterface));
  }
}
