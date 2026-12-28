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

namespace Austral\WebsiteBundle\Tests\Bridge\Admin;

use Austral\Contracts\Enum\PublicationStatus;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\TrashBundle\Trash\TrashManager;
use Austral\WebsiteBundle\Bridge\Admin\Listener\PageBranchDeleteListener;
use Austral\WebsiteBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\SocialNetwork;
use Austral\WebsiteBundle\Tests\Fixtures\Trash\TrashItem;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteKernel;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The deletion of the pages in the admin with trash-bundle, with the foreign keys of the database: a page goes to the
 * trash with its sub-pages, none of them is deleted from the database, and they are restored together.
 */
#[CoversClass(PageBranchDeleteListener::class)]
final class PageTrashTest extends WebsiteWebTestCase
{
  /**
   * URL of the pages of the master domain.
   */
  private const string PAGES = '/austral-admin/pages-manage/master';

  /**
   * URL of the social networks.
   */
  private const string SOCIAL_NETWORKS = '/austral-admin/config/social-network/master';

  protected static bool $withAdmin = true;

  /**
   * {@inheritDoc}
   *
   * @param array<string, mixed> $options
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new WebsiteKernel('test', false, true, ['page' => ['truncate' => true]], withTrash: true);
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->doctrine()->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
    $user = new User();
    $user->setUsername('root')->setEmail('root@austral.dev')->setIsActive(true)->setTypeUser(UserInterface::USER_TYPE_ROOT)->setLanguage('en');
    $user->setPassword('secret');
    $this->doctrine()->persist($user);
    $this->doctrine()->flush();
    $this->client->loginUser($user, 'austral_admin');
  }

  public function testAPageGoesToTheTrashWithItsBranchAndIsRestoredWithIt(): void
  {
    $services = $this->tree()['services'];

    $this->post(self::PAGES, '/'.$services->getId().'/delete');

    self::assertResponseRedirects(self::PAGES);
    self::assertSame(['homepage'], $this->visible());
    self::assertSame(5, $this->rows('austral_website_page'), 'No page is deleted from the database.');
    self::assertSame(['homepage' => PublicationStatus::Published->value], array_filter($this->statuses(), static fn (string $status): bool => PublicationStatus::Published->value === $status), 'The URLs of the branch are unpublished.');
    self::assertCount(1, $this->rootItems(), 'One item to restore: the page deleted.');

    $this->trash()->restore($this->rootItems()[0]);

    self::assertSame(['design', 'homepage', 'logo', 'services', 'web'], $this->visible());
    self::assertSame(0, $this->rows('austral_trash_item'));
    self::assertSame([PublicationStatus::Published->value], array_values(array_unique($this->statuses())), 'Their URLs are published again.');
    self::assertSame('design', $this->byKey('logo')->getParent()?->getKeyname());
  }

  public function testABranchIsDeletedPermanentlyWithItsUrls(): void
  {
    $this->post(self::PAGES, '/'.$this->tree()['services']->getId().'/delete');

    $this->trash()->purge($this->rootItems()[0]);

    self::assertSame(['homepage'], $this->visible());
    self::assertSame(1, $this->rows('austral_website_page'));
    self::assertSame(['homepage'], array_keys($this->statuses()));
    self::assertSame(0, $this->rows('austral_trash_item'));
  }

  public function testTheHomepageWithSubPagesIsRefused(): void
  {
    $homepage = $this->tree()['homepage'];

    $this->post(self::PAGES, '/'.$homepage->getId().'/delete');

    self::assertResponseRedirects(self::PAGES);
    self::assertStringContainsString('The page "Home" has sub-pages. Move or delete its sub-pages first.', html_entity_decode($this->client->followRedirect()->html(), \ENT_QUOTES));
    self::assertCount(5, $this->visible());
    self::assertSame(0, $this->rows('austral_trash_item'));
  }

  /**
   * More pages than a batch of the action (EntityActions::TRUNCATE_BATCH): a page and its sub-pages can be in two
   * batches.
   *
   * @param int $number
   */
  #[DataProvider('numbersOfPages')]
  public function testDeleteAllPutsEveryPageInTheTrash(int $number): void
  {
    $design = $this->tree()['design'];
    for ($index = 1; $index <= $number; ++$index)
    {
      $this->page("Project {$index}", "project-{$index}", ['parent' => $design]);
    }

    $this->post(self::PAGES, '/delete-all');

    self::assertResponseRedirects(self::PAGES);
    self::assertSame([], $this->visible());
    self::assertSame(5 + $number, $this->rows('austral_website_page'), 'No page is deleted from the database.');
    self::assertSame(5 + $number, $this->rows('austral_trash_item'));

    // The homepage first: a page is not restored before its parent
    foreach ($this->rootItems() as $item)
    {
      $this->trash()->restore($item);
    }
    self::assertCount(5 + $number, $this->visible());
    self::assertSame(0, $this->rows('austral_trash_item'));
  }

  /**
   * @return iterable<string, array{int}>
   */
  public static function numbersOfPages(): iterable
  {
    yield 'one batch' => [2];
    yield 'two batches' => [110];
  }

  public function testASocialNetworkGoesToTheTrash(): void
  {
    $socialNetwork = new SocialNetwork();
    $socialNetwork->setName('Mastodon')->setKeyname('mastodon')->setIsActive(true);
    $this->doctrine()->persist($socialNetwork);
    $this->doctrine()->flush();

    $this->post(self::SOCIAL_NETWORKS, '/'.$socialNetwork->getId().'/delete');

    self::assertResponseRedirects(self::SOCIAL_NETWORKS);
    self::assertSame(0, $this->doctrine()->getRepository(SocialNetwork::class)->count([]));
    self::assertSame(1, $this->rows('austral_social_network'));

    $this->trash()->restore($this->rootItems()[0]);

    self::assertSame(1, $this->doctrine()->getRepository(SocialNetwork::class)->count([]));
  }

  /**
   * tree
   * Home > Services > (Design > Logo, Web).
   *
   * @return array{homepage: Page, services: Page, design: Page}
   */
  private function tree(): array
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $design = $this->page('Design', 'design', ['parent' => $services]);
    $this->page('Web', 'web', ['parent' => $services]);
    $this->page('Logo', 'logo', ['parent' => $design]);

    return ['homepage' => $homepage, 'services' => $services, 'design' => $design];
  }

  /**
   * post
   * Sends an action of a module with the token of the page of the list.
   *
   * @param string $module
   * @param string $path
   *
   * @return void
   */
  private function post(string $module, string $path): void
  {
    $this->doctrine()->clear();
    $crawler = $this->client->request('GET', $module);
    self::assertResponseIsSuccessful();
    $token = (string) $crawler->filter('input[name="_token"]')->first()->attr('value');
    $this->doctrine()->clear();
    $this->client->request('POST', $module.$path, ['_token' => $token]);
    $this->doctrine()->clear();
  }

  /**
   * trash
   *
   * @return TrashManager
   */
  private function trash(): TrashManager
  {
    $trash = static::getContainer()->get('austral.trash.manager');
    self::assertInstanceOf(TrashManager::class, $trash);

    return $trash;
  }

  /**
   * rootItems
   * The items restored by themselves, the shallowest pages first.
   *
   * @return list<TrashItem>
   */
  private function rootItems(): array
  {
    $this->doctrine()->clear();
    $items = array_values(array_filter($this->doctrine()->getRepository(TrashItem::class)->findAll(), static fn (TrashItem $item): bool => null === $item->getParentItem()));
    $depths = [];
    foreach ($items as $item)
    {
      $depths[] = $this->depth($item->getObjectId());
    }
    array_multisort($depths, $items);

    return $items;
  }

  /**
   * depth
   * Number of parents of a page, read without Doctrine: the pages of the trash too.
   *
   * @param string $id
   *
   * @return int
   */
  private function depth(string $id): int
  {
    $parentId = $this->doctrine()->getConnection()->fetchOne('SELECT parent_id FROM austral_website_page WHERE id = ?', [$id]);

    return \is_string($parentId) ? 1 + $this->depth($parentId) : 0;
  }

  /**
   * visible
   * The keys of the pages that the website sees.
   *
   * @return list<string>
   */
  private function visible(): array
  {
    $this->doctrine()->clear();
    $keynames = array_map(static fn (Page $page): string => (string) $page->getKeyname(), $this->doctrine()->getRepository(Page::class)->findAll());
    sort($keynames);

    return $keynames;
  }

  /**
   * byKey
   *
   * @param string $keyname
   *
   * @return Page
   */
  private function byKey(string $keyname): Page
  {
    $page = $this->doctrine()->getRepository(Page::class)->findOneBy(['keyname' => $keyname]);
    self::assertInstanceOf(Page::class, $page);

    return $page;
  }

  /**
   * rows
   * The rows of a table, those of the trash too.
   *
   * @param string $table
   *
   * @return int
   */
  private function rows(string $table): int
  {
    return (int) $this->doctrine()->getConnection()->fetchOne("SELECT COUNT(*) FROM {$table}");
  }

  /**
   * statuses
   * The statuses of the URLs, by key of their page.
   *
   * @return array<string, string>
   */
  private function statuses(): array
  {
    /** @var array<string, string> $statuses */
    $statuses = $this->doctrine()->getConnection()->fetchAllKeyValue('SELECT page.keyname, url.status FROM austral_seo_url_parameter url INNER JOIN austral_website_page page ON page.id = url.object_id');

    return $statuses;
  }
}
