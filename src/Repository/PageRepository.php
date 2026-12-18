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

use Austral\DomainBundle\Services\DomainsManagement;
use Austral\EntityBundle\ORM\AustralQueryBuilder;
use Austral\EntityBundle\Repository\EntityRepository;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Doctrine\ORM\NonUniqueResultException;

/**
 * Austral Page Repository.
 *
 * The pages of a domain are filtered by the values of PageDomainIds; a page without domain (domainId NULL, saved by
 * 3.1 before the domains) belongs to the master domain ("master" in the values).
 *
 * @extends EntityRepository<PageInterface>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class PageRepository extends EntityRepository
{
  /**
   * Escape character of the patterns LIKE ("!": the same on MySQL, PostgreSQL and SQLite, unlike "\").
   */
  public const string LIKE_ESCAPE = '!';

  /**
   * retrieveByKeyname
   * The page of a key, with its translations.
   *
   * @param string        $keyname
   * @param \Closure|null $closure called with the query builder (bound to the repository)
   *
   * @return PageInterface|null
   *
   * @throws NonUniqueResultException
   */
  public function retrieveByKeyname(string $keyname, ?\Closure $closure = null): ?PageInterface
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->leftJoin('root.translates', 'translates')->addSelect('translates')
      ->where('root.keyname = :keyname')
      ->setParameter('keyname', $keyname);
    if (null !== $closure)
    {
      $closure->call($this, $queryBuilder);
    }
    $page = $queryBuilder->getQuery()->getOneOrNullResult();

    return $page instanceof PageInterface ? $page : null;
  }

  /**
   * selectByEntityExtends
   * The pages listing classes of objects (entityExtends), without their translations.
   *
   * @return list<PageInterface>
   */
  public function selectByEntityExtends(): array
  {
    $pages = $this->createQueryBuilder('root')
      ->where('root.entityExtends IS NOT NULL')
      ->andWhere("root.entityExtends != ''")
      ->orderBy('root.position', 'ASC')
      ->getQuery()
      ->getResult();

    return array_values(array_filter(\is_array($pages) ? $pages : [], static fn (mixed $page): bool => $page instanceof PageInterface));
  }

  /**
   * retrieveHomepage
   * The homepage of a domain (the page isHomepage of the domain), with its translations.
   *
   * @param list<string>|null $domainIds Domains of the page (PageDomainIds), null: whatever its domain
   *
   * @return PageInterface|null
   */
  public function retrieveHomepage(?array $domainIds): ?PageInterface
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->leftJoin('root.translates', 'translates')->addSelect('translates')
      ->where('root.isHomepage = :isHomepage')
      ->setParameter('isHomepage', true)
      ->orderBy('root.position', 'ASC');
    $this->filterByDomain($queryBuilder, $domainIds);
    $pages = $queryBuilder->getQuery()->getResult();
    $page = \is_array($pages) ? reset($pages) : null;

    return $page instanceof PageInterface ? $page : null;
  }

  /**
   * selectKeynamesLike
   * The keys of the pages of a domain starting with a key (its "%" and "_" are not wildcards).
   *
   * @param string            $keyname
   * @param list<string>|null $domainIds Domains of the pages (PageDomainIds), null: whatever their domain
   *
   * @return list<string>
   */
  public function selectKeynamesLike(string $keyname, ?array $domainIds): array
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->select('root.keyname')
      ->where("root.keyname LIKE :keyname ESCAPE '".self::LIKE_ESCAPE."'")
      ->setParameter('keyname', str_replace([self::LIKE_ESCAPE, '%', '_'], [self::LIKE_ESCAPE.self::LIKE_ESCAPE, self::LIKE_ESCAPE.'%', self::LIKE_ESCAPE.'_'], $keyname).'%');
    $this->filterByDomain($queryBuilder, $domainIds);
    $keynames = [];
    foreach ($queryBuilder->getQuery()->getScalarResult() as $row)
    {
      if (\is_array($row) && \is_string($row['keyname'] ?? null))
      {
        $keynames[] = $row['keyname'];
      }
    }

    return $keynames;
  }

  /**
   * selectByKeynames
   * The pages of some keys, with their translations.
   *
   * @param list<string>      $keynames
   * @param list<string>|null $domainIds Domains of the pages (PageDomainIds), null: whatever their domain
   *
   * @return list<PageInterface>
   */
  public function selectByKeynames(array $keynames, ?array $domainIds): array
  {
    if ([] === $keynames)
    {
      return [];
    }
    $queryBuilder = $this->createQueryBuilder('root')
      ->leftJoin('root.translates', 'translates')->addSelect('translates')
      ->where('root.keyname IN (:keynames)')
      ->setParameter('keynames', $keynames);
    $this->filterByDomain($queryBuilder, $domainIds);
    $pages = $queryBuilder->getQuery()->getResult();

    return array_values(array_filter(\is_array($pages) ? $pages : [], static fn (mixed $page): bool => $page instanceof PageInterface));
  }

  /**
   * filterByDomain
   * The pages whose domainId is one of the values; the pages without domain (NULL) when "master" is one of them.
   *
   * @param AustralQueryBuilder<PageInterface> $queryBuilder
   * @param list<string>|null                  $domainIds    null: no filter
   *
   * @return void
   */
  private function filterByDomain(AustralQueryBuilder $queryBuilder, ?array $domainIds): void
  {
    if (null === $domainIds)
    {
      return;
    }
    $condition = 'root.domainId IN (:domainIds)';
    if (\in_array(DomainsManagement::DOMAIN_ID_MASTER, $domainIds, true))
    {
      $condition = "({$condition} OR root.domainId IS NULL)";
    }
    $queryBuilder->andWhere($condition)->setParameter('domainIds', $domainIds);
  }
}
