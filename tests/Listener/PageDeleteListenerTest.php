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

namespace Austral\WebsiteBundle\Tests\Listener;

use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Austral\WebsiteBundle\Exception\PageHasChildrenException;
use Austral\WebsiteBundle\Listener\PageDeleteListener;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\PageTranslate;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A page that has sub-pages is not deleted: nothing is changed in the database, whose foreign keys are on. A page is
 * deleted with its URLs, alone or with all its sub-pages.
 */
#[CoversClass(PageDeleteListener::class)]
#[CoversClass(PageEntityManager::class)]
#[CoversClass(PageHasChildrenException::class)]
final class PageDeleteListenerTest extends WebsiteWebTestCase
{
  protected function setUp(): void
  {
    parent::setUp();
    $this->doctrine()->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
  }

  public function testAPageWithSubPagesIsRefused(): void
  {
    $services = $this->tree()['services'];
    $page = $this->read($services);

    try
    {
      $this->pages()->delete($page);
      self::fail('The page has sub-pages.');
    }
    catch (PageHasChildrenException $exception)
    {
      self::assertSame('The page "Services" cannot be deleted: it has 2 sub-page(s). Move or delete its sub-pages first.', $exception->getMessage());
      self::assertSame('Services', $exception->getPageName());
      self::assertSame(2, $exception->getCount());
    }

    // Nothing waits for the next flush
    $this->pages()->flush();
    self::assertSame([5, 5, 5], $this->counts());
  }

  /**
   * Without the entity manager of Austral.
   */
  public function testAPageRemovedFromDoctrineIsRefused(): void
  {
    $page = $this->read($this->tree()['services']);
    $this->doctrine()->remove($page);

    try
    {
      $this->doctrine()->flush();
      self::fail('The page has sub-pages.');
    }
    catch (PageHasChildrenException)
    {
      self::assertSame([5, 5, 5], $this->counts());
    }
  }

  public function testAPageWithoutSubPageIsDeletedWithItsUrl(): void
  {
    $this->pages()->delete($this->read($this->tree()['web']));

    self::assertSame([4, 4, 4], $this->counts());
  }

  /**
   * The pages in any order: the deepest ones are deleted first.
   */
  public function testABranchIsDeletedAtOnce(): void
  {
    $ids = $this->tree();

    $this->pages()->deletes([$this->read($ids['services']), $this->read($ids['logo']), $this->read($ids['design']), $this->read($ids['web'])]);

    self::assertSame([1, 1, 1], $this->counts());
  }

  /**
   * A sub-page moved to another page before the flush does not count.
   */
  public function testAPageWhoseSubPagesAreMovedIsDeleted(): void
  {
    $ids = $this->tree();
    $homepage = $this->read($ids['homepage']);
    foreach (['design', 'web'] as $keyname)
    {
      $this->pages()->update($this->read($ids[$keyname])->setParent($homepage), false);
    }

    $this->pages()->delete($this->read($ids['services']));

    self::assertSame([4, 4, 4], $this->counts());
    self::assertSame($ids['homepage'], $this->read($ids['web'])->getParentId());
  }

  /**
   * tree
   * Home > Services > (Design > Logo, Web), read again from the database.
   *
   * @return array<string, string> ids by key
   */
  private function tree(): array
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $design = $this->page('Design', 'design', ['parent' => $services]);
    $web = $this->page('Web', 'web', ['parent' => $services]);
    $logo = $this->page('Logo', 'logo', ['parent' => $design]);
    $this->doctrine()->clear();

    return ['homepage' => $homepage->getId(), 'services' => $services->getId(), 'design' => $design->getId(), 'web' => $web->getId(), 'logo' => $logo->getId()];
  }

  /**
   * read
   *
   * @param string $id
   *
   * @return Page
   */
  private function read(string $id): Page
  {
    $page = $this->doctrine()->find(Page::class, $id);
    self::assertInstanceOf(Page::class, $page);
    $page->setCurrentLanguage(self::LANGUAGE);

    return $page;
  }

  /**
   * pages
   *
   * @return PageEntityManager
   */
  private function pages(): PageEntityManager
  {
    $pages = static::getContainer()->get(PageEntityManager::class);
    self::assertInstanceOf(PageEntityManager::class, $pages);

    return $pages;
  }

  /**
   * counts
   * The pages, their translations and their URLs in the database.
   *
   * @return list<int>
   */
  private function counts(): array
  {
    $this->doctrine()->clear();

    return array_map(fn (string $class): int => $this->doctrine()->getRepository($class)->count([]), [Page::class, PageTranslate::class, UrlParameter::class]);
  }
}
