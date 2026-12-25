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

use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Austral\WebsiteBundle\Page\PageKeynames;
use Austral\WebsiteBundle\Repository\PageRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The key of a page unique in its domain: the key when it is free, else "-2", "-3"...; the keys given in the same
 * operation are reserved; the pages moved with their key are not read.
 */
#[CoversClass(PageKeynames::class)]
final class PageKeynamesTest extends TestCase
{
  public function testAFreeKeyIsKept(): void
  {
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::once())->method('selectKeynamesLike')->with('contact', ['site'], [])->willReturn(['contact-us']);

    self::assertSame('contact', $this->keynames($repository)->unique('contact', ['site']));
  }

  public function testATakenKeyGetsTheFirstFreeNumber(): void
  {
    $repository = $this->createStub(PageRepository::class);
    $repository->method('selectKeynamesLike')->willReturn(['contact', 'contact-3']);

    self::assertSame('contact-2', $this->keynames($repository)->unique('contact', ['site']));
  }

  public function testTheNumbersFollow(): void
  {
    $repository = $this->createStub(PageRepository::class);
    $repository->method('selectKeynamesLike')->willReturn(['contact', 'contact-2']);

    self::assertSame('contact-3', $this->keynames($repository)->unique('contact', null));
  }

  /**
   * The key and its number fit in the column.
   */
  public function testALongKeyIsShortened(): void
  {
    $keyname = str_repeat('a', PageInterface::KEYNAME_MAX_LENGTH);
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::once())->method('selectKeynamesLike')->with(substr($keyname, PageKeynames::NUMBER_LENGTH), ['site'], [])->willReturn([$keyname, substr($keyname, 2).'-2']);

    self::assertSame(substr($keyname, 2).'-3', $this->keynames($repository)->unique($keyname, ['site']));
  }

  /**
   * The keys given in the same operation (not saved yet) are reserved: the key returned is added to them.
   */
  public function testTheReservedKeysAreTaken(): void
  {
    $repository = $this->createStub(PageRepository::class);
    $repository->method('selectKeynamesLike')->willReturn(['contact']);
    $keynames = $this->keynames($repository);
    /** @var array<string, true> $reserved */
    $reserved = ['contact-2' => true];

    self::assertSame('contact-3', $keynames->unique('contact', ['site'], $reserved));
    self::assertSame('contact-4', $keynames->unique('contact', ['site'], $reserved));
    self::assertSame(['contact-2' => true, 'contact-3' => true, 'contact-4' => true], $reserved);
  }

  public function testAFreeKeyIsReservedToo(): void
  {
    $repository = $this->createStub(PageRepository::class);
    $repository->method('selectKeynamesLike')->willReturn([]);
    $keynames = $this->keynames($repository);
    /** @var array<string, true> $reserved */
    $reserved = [];

    self::assertSame('about', $keynames->unique('about', ['site'], $reserved));
    self::assertSame('about-2', $keynames->unique('about', ['site'], $reserved), 'Given twice in the same operation.');
  }

  /**
   * The pages moved with their key are not read (their key goes with them).
   */
  public function testTheExcludedPagesAreGivenToTheQuery(): void
  {
    $repository = $this->createMock(PageRepository::class);
    $repository->expects(self::once())->method('selectKeynamesLike')->with('contact', ['site', 'master'], ['page-1', 'page-2'])->willReturn([]);
    /** @var array<string, true> $reserved */
    $reserved = [];

    self::assertSame('contact', $this->keynames($repository)->unique('contact', ['site', 'master'], $reserved, ['page-1', 'page-2']));
  }

  public function testWithoutRepositoryTheKeyIsKept(): void
  {
    $pageEntityManager = $this->createStub(PageEntityManager::class);
    $pageEntityManager->method('getRepository')->willReturn(null);

    self::assertSame('contact', new PageKeynames($pageEntityManager)->unique('contact', ['site']));
  }

  private function keynames(PageRepository $repository): PageKeynames
  {
    $pageEntityManager = $this->createStub(PageEntityManager::class);
    $pageEntityManager->method('getRepository')->willReturn($repository);

    return new PageKeynames($pageEntityManager);
  }
}
