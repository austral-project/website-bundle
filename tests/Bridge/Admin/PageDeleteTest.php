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
use Austral\WebsiteBundle\Bridge\Admin\Listener\PageBranchDeleteListener;
use Austral\WebsiteBundle\Bridge\Admin\Listener\PageHasChildrenListener;
use Austral\WebsiteBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteKernel;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The deletion of the pages in the admin, with the foreign keys of the database: a page that has sub-pages is refused
 * with a message, and the action "delete all" (option "truncate" of the module) deletes every page.
 */
#[CoversClass(PageBranchDeleteListener::class)]
#[CoversClass(PageHasChildrenListener::class)]
final class PageDeleteTest extends WebsiteWebTestCase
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
    return new WebsiteKernel('test', false, true, ['page' => ['truncate' => true]]);
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->doctrine()->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
  }

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function messages(): iterable
  {
    yield 'English' => ['en', 'The page "Services" has sub-pages. Move or delete its sub-pages first.'];
    yield 'French' => ['fr', "La page « Services » a des sous-pages. Déplacez ou supprimez d'abord ses sous-pages."];
  }

  #[DataProvider('messages')]
  public function testAPageWithSubPagesIsRefusedWithAMessage(string $language, string $message): void
  {
    $this->login($language);
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $this->page('Design', 'design', ['parent' => $services]);

    $this->post('/'.$services->getId().'/delete');

    self::assertResponseRedirects(self::PAGES);
    self::assertStringContainsString($message, html_entity_decode($this->client->followRedirect()->html(), \ENT_QUOTES));
    self::assertSame([3, 3], $this->counts());
  }

  public function testAnAsynchronousDeletionIsRefusedInJson(): void
  {
    $this->login();
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $this->page('Design', 'design', ['parent' => $services]);

    $this->post('/'.$services->getId().'/delete', ['HTTP_X-Requested-With' => 'XMLHttpRequest']);

    self::assertResponseStatusCodeSame(409);
    self::assertSame(['status' => 'refused', 'message' => 'The page "Services" has sub-pages. Move or delete its sub-pages first.'], json_decode((string) $this->client->getResponse()->getContent(), true));
    self::assertSame([3, 3], $this->counts());
  }

  public function testTheHomepageWithSubPagesIsRefusedByTheAdmin(): void
  {
    $this->login();
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $this->page('Services', 'services', ['parent' => $homepage]);

    $this->post('/'.$homepage->getId().'/delete', ['HTTP_X-Requested-With' => 'XMLHttpRequest']);

    self::assertResponseStatusCodeSame(409);
    self::assertSame(['status' => 'refused', 'id' => $homepage->getId(), 'message' => 'The page "Home" has sub-pages. Move or delete its sub-pages first.'], json_decode((string) $this->client->getResponse()->getContent(), true));
    self::assertSame([2, 2], $this->counts());
  }

  public function testAPageWithoutSubPageIsDeleted(): void
  {
    $this->login();
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);

    $this->post('/'.$services->getId().'/delete');

    self::assertResponseRedirects(self::PAGES);
    self::assertSame([1, 1], $this->counts());
  }

  /**
   * More pages than a batch of the action (EntityActions::TRUNCATE_BATCH): a page and its sub-pages can be in two
   * batches.
   */
  #[DataProvider('numbersOfPages')]
  public function testDeleteAllDeletesThePagesAndTheirSubPages(int $number): void
  {
    $this->login();
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $design = $this->page('Design', 'design', ['parent' => $services]);
    for ($index = 1; $index <= $number; ++$index)
    {
      $this->page("Project {$index}", "project-{$index}", ['parent' => $design]);
    }

    $this->post('/delete-all');

    self::assertResponseRedirects(self::PAGES);
    self::assertSame([0, 0], $this->counts());
  }

  /**
   * @return iterable<string, array{int}>
   */
  public static function numbersOfPages(): iterable
  {
    yield 'one batch' => [2];
    yield 'two batches' => [110];
  }

  /**
   * login
   * A root user, with the language of its interface.
   *
   * @param string $language
   *
   * @return void
   */
  private function login(string $language = 'en'): void
  {
    $user = new User();
    $user->setUsername('root')->setEmail('root@austral.dev')->setIsActive(true)->setTypeUser(UserInterface::USER_TYPE_ROOT)->setLanguage($language);
    $user->setPassword('secret');
    $this->doctrine()->persist($user);
    $this->doctrine()->flush();
    $this->client->loginUser($user, 'austral_admin');
  }

  /**
   * post
   * Sends an action of the module with the token of the page of the list.
   *
   * @param string                $path
   * @param array<string, string> $server
   *
   * @return void
   */
  private function post(string $path, array $server = []): void
  {
    $this->doctrine()->clear();
    $crawler = $this->client->request('GET', self::PAGES);
    self::assertResponseIsSuccessful();
    $token = (string) $crawler->filter('input[name="_token"]')->first()->attr('value');
    $this->doctrine()->clear();
    $this->client->request('POST', self::PAGES.$path, ['_token' => $token], [], $server);
  }

  /**
   * counts
   * The pages and their URLs in the database.
   *
   * @return list<int>
   */
  private function counts(): array
  {
    $this->doctrine()->clear();

    return [$this->doctrine()->getRepository(Page::class)->count([]), $this->doctrine()->getRepository(UrlParameter::class)->count([])];
  }
}
