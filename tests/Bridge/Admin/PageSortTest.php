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

use Austral\DomainBundle\Services\DomainsManagement;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\WebsiteBundle\Bridge\Admin\Listener\PageSortListener;
use Austral\WebsiteBundle\Bridge\Admin\PageAdmin;
use Austral\WebsiteBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The list of the pages of the admin as a sortable tree, as root: the picto of a page and the handle of its row, the
 * title of the list, the attributes of the sortable lists (PageAdmin), and the action "sort" of admin-bundle with the
 * page moved and its new parent (PageSortListener): a sort among sisters, a page moved under another page or back to
 * the first level, and the moves refused (a sub-page, itself, a homepage, the section of the homepage, another
 * domain, no parent).
 *
 * Needs the proposals design-bundle-pages-tree (template of the layout "list") and admin-bundle-pages-tree (the column
 * "sort" kept for a tree in the layout "list", the title of the sections).
 */
#[CoversClass(PageAdmin::class)]
#[CoversClass(PageSortListener::class)]
final class PageSortTest extends WebsiteWebTestCase
{
  /**
   * URL of the module of the pages.
   */
  private const string PAGES_MODULE = '/austral-admin/pages-manage';

  /**
   * URL of the pages of the master domain (variant "master" of domain-bundle, no domain in the database).
   */
  private const string PAGES = self::PAGES_MODULE.'/master';

  protected static bool $withAdmin = true;

  protected function setUp(): void
  {
    parent::setUp();
    $user = new User();
    $user->setUsername('root')->setEmail('root@austral.dev')->setIsActive(true)->setTypeUser(UserInterface::USER_TYPE_ROOT)->setLanguage('en');
    $user->setPassword('secret');
    $this->doctrine()->persist($user);
    $this->doctrine()->flush();
    $this->client->loginUser($user, 'austral_admin');
  }

  /**
   * The column "sort": the picto of each page and the handle of the pages that are not the homepage; the name takes
   * the rest of the row; the lists of the tree are one sortable group, with the parent of each list and the texts of
   * the confirmation; the section "default" has its title.
   */
  public function testTheListShowsThePictosTheHandlesAndTheTitle(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $design = $this->page('Design', 'design', ['parent' => $services]);
    $this->doctrine()->clear();

    $crawler = $this->client->request('GET', self::PAGES);

    self::assertResponseIsSuccessful();
    self::assertCount(3, $crawler->filter('.austral-list-picto-handle'), 'A picto by page.');
    $handles = $crawler->filter('.austral-list-picto-handle .austral-list-sort-handle.sortable-handle[data-reload-trigger-ignore]')
      ->each(static fn (Crawler $handle): string => (string) $handle->attr('data-sortable-id'));
    self::assertSame([$services->getId(), $design->getId()], $handles, 'The homepage has no handle.');
    $fixed = $crawler->filter('.austral-list-picto-handle[data-sortable-fixed]');
    self::assertCount(1, $fixed, 'The homepage is fixed in its list.');
    self::assertSame($homepage->getId(), $fixed->attr('data-sortable-id'), 'It stays in the new order of its list.');
    self::assertGreaterThan(0, $crawler->filter('.austral-list-cell.col--fill')->count(), 'The name takes the rest of the row.');

    $lists = $crawler->filter('ol[data-sortable-group="'.PageAdmin::SORT_GROUP.'"]');
    self::assertGreaterThan(0, $lists->count());
    $parents = $lists->each(static function (Crawler $list): string {
      $values = json_decode((string) $list->attr('data-sortable-form-values'), true);

      return \is_array($values) && \is_scalar($values['parent'] ?? null) ? (string) $values['parent'] : '?';
    });
    self::assertContains($homepage->getId(), $parents, 'The first level goes under the homepage.');
    self::assertContains($services->getId(), $parents, 'The sub-pages of a page go under it.');
    self::assertContains($design->getId(), $parents, 'A page without sub-page can receive one.');
    $first = $lists->first();
    self::assertSame('The URLs of this page and of its sub-pages will change.', $first->attr('data-sortable-confirm'));
    self::assertSame('Move this page?', $first->attr('data-sortable-confirm-title'));
    self::assertSame('false', $first->attr('data-sortable-multi-drag'), 'One page by move.');

    $titles = $crawler->filter('h2')->each(static fn (Crawler $title): string => $title->text());
    self::assertContains('List of the pages', $titles);
  }

  public function testAPageIsSortedAmongItsSisters(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $a = $this->page('A', 'a', ['parent' => $homepage]);
    $b = $this->page('B', 'b', ['parent' => $homepage]);
    $c = $this->page('C', 'c', ['parent' => $homepage]);

    $this->sort([$c->getId(), $a->getId(), $b->getId()], $c->getId(), $homepage->getId());

    self::assertResponseIsSuccessful();
    $c = $this->reload($c);
    $a = $this->reload($a);
    $b = $this->reload($b);
    self::assertLessThan($a->getPosition(), $c->getPosition());
    self::assertLessThan($b->getPosition(), $a->getPosition());
    self::assertSame($homepage->getId(), $c->getParent()?->getId(), 'The parent is not changed.');
  }

  /**
   * Without the page moved and its parent (a sortable list of another module, or the form of 4.0), only the order
   * changes.
   */
  public function testASortWithoutParentChangesTheOrderOnly(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $a = $this->page('A', 'a', ['parent' => $homepage]);
    $b = $this->page('B', 'b', ['parent' => $homepage]);

    $this->sort([$b->getId(), $a->getId()]);

    self::assertResponseIsSuccessful();
    $b = $this->reload($b);
    $a = $this->reload($a);
    self::assertLessThan($a->getPosition(), $b->getPosition());
    self::assertSame($homepage->getId(), $b->getParent()?->getId());
  }

  /**
   * A page dropped in the sub-pages of another page gets it as parent, at its place among them, and its URL is made
   * under the URL of its new parent (seo-bundle).
   */
  public function testAPageIsMovedUnderAnotherPage(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $design = $this->page('Design', 'design', ['parent' => $services]);
    $contact = $this->page('Contact', 'contact', ['parent' => $homepage]);
    $this->doctrine()->clear();

    $this->sort([$contact->getId(), $design->getId()], $contact->getId(), $services->getId());

    self::assertResponseIsSuccessful();
    $moved = $this->reload($contact);
    self::assertSame($services->getId(), $moved->getParent()?->getId());
    self::assertLessThan($this->reload($design)->getPosition(), $moved->getPosition());
    $servicesPath = $this->urlOf($services)->getPath();
    self::assertStringStartsWith($servicesPath.'/', $this->urlOf($contact)->getPath());
  }

  public function testAPageIsMovedBackToTheFirstLevel(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $design = $this->page('Design', 'design', ['parent' => $services]);
    $this->doctrine()->clear();

    $this->sort([$design->getId(), $services->getId()], $design->getId(), $homepage->getId());

    self::assertResponseIsSuccessful();
    self::assertSame($homepage->getId(), $this->reload($design)->getParent()?->getId());
  }

  public function testAPageIsNotMovedUnderOneOfItsSubPages(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $design = $this->page('Design', 'design', ['parent' => $services]);
    $logo = $this->page('Logo', 'logo', ['parent' => $design]);
    $this->doctrine()->clear();

    $this->sort([$services->getId()], $services->getId(), $logo->getId());

    self::assertResponseStatusCodeSame(400);
    self::assertSame($homepage->getId(), $this->reload($services)->getParent()?->getId(), 'The parent is not changed.');
  }

  public function testAPageIsNotMovedUnderItself(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $this->doctrine()->clear();

    $this->sort([$services->getId()], $services->getId(), $services->getId());

    self::assertResponseStatusCodeSame(400);
    self::assertSame($homepage->getId(), $this->reload($services)->getParent()?->getId());
  }

  public function testAHomepageIsNotMoved(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $this->doctrine()->clear();

    $this->sort([$homepage->getId()], $homepage->getId(), $services->getId());

    self::assertResponseStatusCodeSame(400);
    self::assertNull($this->reload($homepage)->getParent());
  }

  /**
   * The section of the homepage is a list of the group too: a page dropped there is sent with the homepage (fixed, its
   * id in the order of the section) and the parent of the section, the homepage: refused, the homepage is not one of
   * its sub-pages.
   */
  public function testAPageIsNotDroppedInTheSectionOfTheHomepage(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $design = $this->page('Design', 'design', ['parent' => $services]);
    $this->doctrine()->clear();

    $this->sort([$homepage->getId(), $design->getId()], $design->getId(), $homepage->getId());

    self::assertResponseStatusCodeSame(400);
    self::assertSame($services->getId(), $this->reload($design)->getParent()?->getId());
  }

  public function testAPageOfADomainNeedsAParent(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $this->doctrine()->clear();

    $this->sort([$services->getId()], $services->getId(), '');

    self::assertResponseStatusCodeSame(400);
    self::assertSame($homepage->getId(), $this->reload($services)->getParent()?->getId());
  }

  public function testAPageOfAnotherDomainIsNotAParent(): void
  {
    $siteA = $this->domain('a.test', ['isMaster' => true, 'name' => 'Site A']);
    $siteB = $this->domain('b.test', ['name' => 'Site B']);
    $homepageA = $this->page('Home A', 'homepage', ['isHomepage' => true, 'domainId' => $siteA->getId()]);
    $pageA = $this->page('Page A', 'page-a', ['parent' => $homepageA, 'domainId' => $siteA->getId()]);
    $homepageB = $this->page('Home B', 'homepage', ['isHomepage' => true, 'domainId' => $siteB->getId()]);
    $pageB = $this->page('Page B', 'page-b', ['parent' => $homepageB, 'domainId' => $siteB->getId()]);
    $this->doctrine()->clear();

    // The variant of the site A: its key is the keyname of the domain (DomainVariantProvider)
    $this->sort([$pageA->getId()], $pageA->getId(), $pageB->getId(), self::PAGES_MODULE.'/a-test');

    self::assertResponseStatusCodeSame(400);
    self::assertSame($homepageA->getId(), $this->reload($pageA)->getParent()?->getId());
  }

  /**
   * The pages of all the domains have no homepage: a page goes back to the first level without parent.
   */
  public function testAPageOfAllTheDomainsIsMovedToTheFirstLevel(): void
  {
    $this->domain('a.test', ['isMaster' => true, 'name' => 'Site A']);
    $this->domain('b.test', ['name' => 'Site B']);
    $legal = $this->page('Legal', 'legal', ['domainId' => DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS]);
    $cookies = $this->page('Cookies', 'cookies', ['parent' => $legal, 'domainId' => DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS]);
    $this->doctrine()->clear();

    $this->sort([$legal->getId(), $cookies->getId()], $cookies->getId(), '', self::PAGES_MODULE.'/'.DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS);

    self::assertResponseIsSuccessful();
    self::assertNull($this->reload($cookies)->getParent());
  }

  /**
   * sort
   * Sends the form of the new order of the list page, as the component sortable of design-bundle.
   *
   * @param list<string> $ids    The new order
   * @param string|null  $item   The page moved, null for none
   * @param string|null  $parent The parent of the list, null for none
   * @param string       $list   URL of the list of the pages
   *
   * @return void
   */
  private function sort(array $ids, ?string $item = null, ?string $parent = null, string $list = self::PAGES): void
  {
    $crawler = $this->client->request('GET', $list);
    self::assertResponseIsSuccessful();
    $form = $crawler->filter('form#austral-admin-sort');
    self::assertCount(1, $form, 'The form of the new order of a sortable module.');
    $values = ['_token' => (string) $form->filter('input[name="_token"]')->attr('value'), 'ids' => $ids];
    if (null !== $item)
    {
      $values[PageSortListener::FIELD_ITEM] = $item;
    }
    if (null !== $parent)
    {
      $values[PageSortListener::FIELD_PARENT] = $parent;
    }
    $this->doctrine()->clear();

    $this->client->request('POST', (string) $form->attr('action'), $values, [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);
  }

  /**
   * reload
   * A page read again from the database.
   *
   * @param Page $page
   *
   * @return Page
   */
  private function reload(Page $page): Page
  {
    $this->doctrine()->clear();
    $loaded = $this->doctrine()->find(Page::class, $page->getId());
    self::assertInstanceOf(Page::class, $loaded);

    return $loaded;
  }
}
