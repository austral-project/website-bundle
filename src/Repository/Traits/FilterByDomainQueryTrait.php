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

namespace Austral\WebsiteBundle\Repository\Traits;

use Austral\DomainBundle\Services\DomainsManagement;
use Doctrine\ORM\QueryBuilder;

/**
 * Austral Filter By Domain Query Trait.
 *
 * The filter by domain of the queries of the repositories of website-bundle (pages, social networks): the entities
 * whose domainId is one of the values, and the entities without domain (NULL, saved by 3.1) when "master" is one of
 * them.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait FilterByDomainQueryTrait
{
  /**
   * filterByDomain
   * Adds the filter by domain to a query.
   *
   * @param QueryBuilder      $queryBuilder
   * @param list<string>|null $domainIds    null: no filter
   * @param string            $alias        Alias of the entity in the query
   *
   * @return void
   */
  protected function filterByDomain(QueryBuilder $queryBuilder, ?array $domainIds, string $alias = 'root'): void
  {
    if (null === $domainIds)
    {
      return;
    }
    $condition = "{$alias}.domainId IN (:domainIds)";
    if (\in_array(DomainsManagement::DOMAIN_ID_MASTER, $domainIds, true))
    {
      $condition = "({$condition} OR {$alias}.domainId IS NULL)";
    }
    $queryBuilder->andWhere($condition)->setParameter('domainIds', $domainIds);
  }
}
