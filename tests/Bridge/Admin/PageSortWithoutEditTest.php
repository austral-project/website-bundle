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

use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\WebsiteBundle\Bridge\Admin\Listener\PageSortListener;
use Austral\WebsiteBundle\Bridge\Admin\PageAdmin;
use Austral\WebsiteBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteKernel;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The right to sort without the right to edit: the action "edit" of the module of the pages is disabled (the roles of
 * the two actions are the same, ROLE_PAGE_EDIT, so only a disabled action separates them). The pages are sorted among
 * their sisters, the list is not a tree (no group nor parent of the lists), and a new parent is denied (403).
 */
#[CoversClass(PageAdmin::class)]
#[CoversClass(PageSortListener::class)]
final class PageSortWithoutEditTest extends WebsiteWebTestCase
{
  /**
   * URL of the pages of the master domain.
   */
  private const string PAGES = '/austral-admin/pages-manage/master';

  protected static bool $withAdmin = true;

  /**
   * {@inheritDoc}
   *
   * @param array<string, mixed> $options
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new WebsiteKernel('test', false, true, ['page' => ['disabledActions' => ['edit']]]);
  }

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

  public function testTheListIsSortableButNotATree(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $this->page('Services', 'services', ['parent' => $homepage]);
    $this->doctrine()->clear();

    $crawler = $this->client->request('GET', self::PAGES);

    self::assertResponseIsSuccessful();
    self::assertGreaterThan(0, $crawler->filter('ol[data-sortable]')->count(), 'The right to sort gives the handles.');
    self::assertCount(0, $crawler->filter('[data-sortable-group]'), 'No page goes to another list.');
    self::assertCount(0, $crawler->filter('[data-sortable-form-values]'));
  }

  public function testThePagesAreSortedAmongTheirSisters(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $a = $this->page('A', 'a', ['parent' => $homepage]);
    $b = $this->page('B', 'b', ['parent' => $homepage]);

    $this->sort([$b->getId(), $a->getId()], $b->getId(), $homepage->getId());

    self::assertResponseIsSuccessful();
    $b = $this->reload($b);
    self::assertLessThan($this->reload($a)->getPosition(), $b->getPosition());
  }

  public function testANewParentIsDenied(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $contact = $this->page('Contact', 'contact', ['parent' => $homepage]);
    $this->doctrine()->clear();

    $this->sort([$contact->getId()], $contact->getId(), $services->getId());

    self::assertResponseStatusCodeSame(403);
    self::assertSame($homepage->getId(), $this->reload($contact)->getParent()?->getId(), 'The parent is not changed.');
  }

  /**
   * sort
   * Sends the form of the new order of the list page with the page moved and the parent of its list.
   *
   * @param list<string> $ids
   * @param string       $item
   * @param string       $parent
   *
   * @return void
   */
  private function sort(array $ids, string $item, string $parent): void
  {
    $crawler = $this->client->request('GET', self::PAGES);
    self::assertResponseIsSuccessful();
    $form = $crawler->filter('form#austral-admin-sort');
    self::assertCount(1, $form, 'The form of the new order: the user can sort.');
    $this->doctrine()->clear();

    $this->client->request('POST', (string) $form->attr('action'), [
      '_token' => (string) $form->filter('input[name="_token"]')->attr('value'),
      'ids' => $ids,
      PageSortListener::FIELD_ITEM => $item,
      PageSortListener::FIELD_PARENT => $parent,
    ], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);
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
