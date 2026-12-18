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

use Austral\DomainBundle\Services\DomainsManagement;

/**
 * Austral Page Domain Ids.
 *
 * The values of the column domainId of the pages of a domain: the id of the domain, "master" for the pages saved
 * before the master domain existed (master domain only, as the lists of the admin), and "for-all-domains" for the
 * pages of all the domains when they are asked. A page without domain (domainId NULL, saved by 3.1) belongs to the
 * master domain: matches() reads it as "master", and the queries given "master" take the NULL values too
 * (PageRepository, PageAdmin). Without domain (single domain, URL context without domain), the pages are not
 * filtered. No state: the domains are read from DomainsManagement.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class PageDomainIds
{
  /**
   * PageDomainIds constructor
   *
   * @param DomainsManagement<object> $domainsManagement
   */
  public function __construct(private readonly DomainsManagement $domainsManagement)
  {
  }

  /**
   * of
   * The values of domainId of the pages of a domain, null for no filter.
   *
   * @param string|null $domainId      Id of the domain (UrlContext::$domainId), null without domain
   * @param bool        $forAllDomains Whether the pages of all the domains are included
   *
   * @return list<string>|null
   */
  public function of(?string $domainId, bool $forAllDomains = false): ?array
  {
    if (null === $domainId)
    {
      return null;
    }
    $domainIds = [$domainId];
    if (DomainsManagement::DOMAIN_ID_MASTER !== $domainId && $this->domainsManagement->getDomainMaster()?->getId() === $domainId)
    {
      $domainIds[] = DomainsManagement::DOMAIN_ID_MASTER;
    }
    if ($forAllDomains && DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS !== $domainId)
    {
      $domainIds[] = DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS;
    }

    return $domainIds;
  }

  /**
   * matches
   * Whether a page (its domainId, null for "master") belongs to a domain.
   *
   * @param string|null $pageDomainId
   * @param string|null $domainId
   * @param bool        $forAllDomains
   *
   * @return bool
   */
  public function matches(?string $pageDomainId, ?string $domainId, bool $forAllDomains = false): bool
  {
    $domainIds = $this->of($domainId, $forAllDomains);

    return null === $domainIds || \in_array($pageDomainId ?? DomainsManagement::DOMAIN_ID_MASTER, $domainIds, true);
  }
}
