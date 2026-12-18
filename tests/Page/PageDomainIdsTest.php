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

namespace Austral\WebsiteBundle\Tests\Page;

use Austral\DomainBundle\Services\DomainsManagement;
use Austral\WebsiteBundle\Page\PageDomainIds;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Domain;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The values of the column domainId of the pages of a domain: its id, "master" for the master domain, "for-all-domains"
 * when asked; no filter without domain.
 */
#[CoversClass(PageDomainIds::class)]
final class PageDomainIdsTest extends TestCase
{
  private const string MASTER = 'domain-master';

  private const string OTHER = 'domain-other';

  public function testWithoutDomainThePagesAreNotFiltered(): void
  {
    self::assertNull($this->pageDomainIds()->of(null));
    self::assertNull($this->pageDomainIds()->of(null, true));
    self::assertTrue($this->pageDomainIds()->matches(self::OTHER, null));
  }

  public function testTheMasterDomainHasThePagesMaster(): void
  {
    self::assertSame([self::MASTER, DomainsManagement::DOMAIN_ID_MASTER], $this->pageDomainIds()->of(self::MASTER));
    self::assertSame([self::MASTER, DomainsManagement::DOMAIN_ID_MASTER, DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS], $this->pageDomainIds()->of(self::MASTER, true));
    self::assertSame([DomainsManagement::DOMAIN_ID_MASTER], $this->pageDomainIds()->of(DomainsManagement::DOMAIN_ID_MASTER));
  }

  public function testAnotherDomain(): void
  {
    self::assertSame([self::OTHER], $this->pageDomainIds()->of(self::OTHER));
    self::assertSame([self::OTHER, DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS], $this->pageDomainIds()->of(self::OTHER, true));
    self::assertSame([DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS], $this->pageDomainIds()->of(DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS, true));
  }

  /**
   * A page without domainId is a page of the master domain.
   */
  public function testMatches(): void
  {
    $pageDomainIds = $this->pageDomainIds();

    self::assertTrue($pageDomainIds->matches(null, self::MASTER));
    self::assertFalse($pageDomainIds->matches(null, self::OTHER));
    self::assertTrue($pageDomainIds->matches(self::OTHER, self::OTHER));
    self::assertFalse($pageDomainIds->matches(self::MASTER, self::OTHER));
    self::assertFalse($pageDomainIds->matches(DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS, self::OTHER));
    self::assertTrue($pageDomainIds->matches(DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS, self::OTHER, true));
  }

  /**
   * A page without domain (domainId NULL, saved by 3.1) belongs to the master domain only, never to all the domains.
   */
  public function testAPageWithoutDomainIsAPageOfTheMasterDomain(): void
  {
    $pageDomainIds = $this->pageDomainIds();

    self::assertTrue($pageDomainIds->matches(null, DomainsManagement::DOMAIN_ID_MASTER));
    self::assertTrue($pageDomainIds->matches(null, self::MASTER, true));
    self::assertFalse($pageDomainIds->matches(null, self::OTHER, true));
    self::assertFalse($pageDomainIds->matches(null, DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS, true));
  }

  /**
   * pageDomainIds
   *
   * @return PageDomainIds
   */
  private function pageDomainIds(): PageDomainIds
  {
    $master = new Domain();
    $master->setId(self::MASTER);
    $master->setIsMaster(true);
    $domainsManagement = $this->createStub(DomainsManagement::class);
    $domainsManagement->method('getDomainMaster')->willReturn($master);

    return new PageDomainIds($domainsManagement);
  }
}
