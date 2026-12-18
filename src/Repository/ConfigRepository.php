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

use Austral\EntityBundle\ORM\AustralQueryBuilder;
use Austral\EntityBundle\Repository\EntityRepository;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigInterface;
use Doctrine\ORM\NonUniqueResultException;

/**
 * Austral Config Repository.
 *
 * @extends EntityRepository<ConfigInterface>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ConfigRepository extends EntityRepository
{
  /**
   * retrieveByKeyname
   * The variable of a key, with its translations and their values by domain.
   *
   * @param string        $keyname
   * @param \Closure|null $closure called with the query builder (bound to the repository)
   *
   * @return ConfigInterface|null
   *
   * @throws NonUniqueResultException
   */
  public function retrieveByKeyname(string $keyname, ?\Closure $closure = null): ?ConfigInterface
  {
    $queryBuilder = $this->queryBuilderWithValues()
      ->where('root.keyname = :keyname')
      ->setParameter('keyname', $keyname);
    if (null !== $closure)
    {
      $closure->call($this, $queryBuilder);
    }
    $config = $queryBuilder->getQuery()->getOneOrNullResult();

    return $config instanceof ConfigInterface ? $config : null;
  }

  /**
   * selectAllWithValues
   * Every variable with all its translations and their values by domain, in one query (the collections are complete:
   * the language and the domain are chosen in memory).
   *
   * @return list<ConfigInterface>
   */
  public function selectAllWithValues(): array
  {
    $configs = $this->queryBuilderWithValues()
      ->orderBy('root.keyname', 'ASC')
      ->getQuery()
      ->getResult();

    return array_values(array_filter(\is_array($configs) ? $configs : [], static fn (mixed $config): bool => $config instanceof ConfigInterface));
  }

  /**
   * selectVariablesDefinition
   * The key, the name and the type of every variable, without their values (a light query for the editors of the
   * admin).
   *
   * @return list<array{keyname: string, name: string, type: string}>
   */
  public function selectVariablesDefinition(): array
  {
    $rows = $this->createQueryBuilder('root')
      ->select('root.keyname AS keyname', 'root.name AS name', 'root.type AS type')
      ->orderBy('root.name', 'ASC')
      ->getQuery()
      ->getScalarResult();
    $definitions = [];
    foreach ($rows as $row)
    {
      if (\is_array($row) && \is_string($row['keyname'] ?? null) && \is_string($row['type'] ?? null))
      {
        $definitions[] = ['keyname' => $row['keyname'], 'name' => \is_string($row['name'] ?? null) ? $row['name'] : $row['keyname'], 'type' => $row['type']];
      }
    }

    return $definitions;
  }

  /**
   * queryBuilderWithValues
   *
   * @return AustralQueryBuilder<ConfigInterface>
   */
  private function queryBuilderWithValues(): AustralQueryBuilder
  {
    return $this->createQueryBuilder('root')
      ->leftJoin('root.translates', 'translates')->addSelect('translates')
      ->leftJoin('translates.valuesByDomain', 'valuesByDomain')->addSelect('valuesByDomain');
  }
}
