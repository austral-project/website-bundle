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
use Austral\WebsiteBundle\Bridge\Admin\ConfigAdmin;
use Austral\WebsiteBundle\Bridge\Admin\Listener\DashboardListener;
use Austral\WebsiteBundle\Bridge\Admin\Listener\TemplateFormListener;
use Austral\WebsiteBundle\Bridge\Admin\PageAdmin;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Config;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Page;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The bridge with admin-bundle in the test application, as root: the modules "page" and "config/config", the form of a
 * page (its parent, its template), the button "Create a page" of the dashboard.
 *
 * Needs admin-bundle, content-block-bundle (the blocks of the pages) and the proposal form-bundle-wysiwyg-variables.
 */
#[CoversClass(PageAdmin::class)]
#[CoversClass(ConfigAdmin::class)]
#[CoversClass(DashboardListener::class)]
#[CoversClass(TemplateFormListener::class)]
final class WebsiteAdminTest extends WebsiteWebTestCase
{
  /**
   * URL of the module of the pages (route "pages-manage" of 3.1).
   */
  private const string PAGES_MODULE = '/austral-admin/pages-manage';

  /**
   * URL of the pages of the master domain: Page has #[DomainFilter(autoDomainId: true)], so the module has one
   * variant by domain (DomainVariantProvider of domain-bundle), here the master domain "master".
   */
  private const string PAGES = self::PAGES_MODULE.'/master';

  /**
   * URL of the module of the variables (config/config of 3.1).
   */
  private const string CONFIGS = '/austral-admin/config/config';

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

  public function testTheModulesOfTheWebsite(): void
  {
    $this->page('Home', 'homepage', ['isHomepage' => true]);
    $this->page('About us', 'about', ['parent' => null]);

    $this->client->request('GET', self::PAGES_MODULE);
    self::assertResponseRedirects(self::PAGES, null, 'The module opens the variant of the master domain.');

    $this->client->request('GET', self::PAGES);
    self::assertResponseIsSuccessful();

    $this->client->request('GET', self::CONFIGS);
    self::assertResponseIsSuccessful();
  }

  /**
   * The form of a new page: its parent (the homepage by default) and the choice of its template among the templates
   * offered (isChoice).
   */
  public function testTheFormOfAPage(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);

    $crawler = $this->client->request('GET', self::PAGES.'/new');

    self::assertResponseIsSuccessful();
    $parent = $crawler->filter('select[name$="[parent]"]');
    self::assertCount(1, $parent);
    self::assertSame($homepage->getId(), $parent->filter('option[selected]')->attr('value'), 'The homepage is the parent by default.');
    self::assertSame(['default', 'landing'], $this->optionValues($crawler->filter('select[name$="[template]"]')));
    self::assertCount(1, $crawler->filter('[name$="[name]"]'));
    self::assertCount(1, $crawler->filter('[name$="[keyname]"]'), 'A root sees the configuration of the page.');
  }

  /**
   * testTheQuickEditOfAPage
   * The name, the H1 and the SEO of the URL (seo-bundle); the path does not follow the name.
   *
   * @return void
   */
  public function testTheQuickEditOfAPage(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $page = $this->page('Services', 'services', ['parent' => $homepage]);
    $url = $this->urlOf($page);
    $path = $url->getPath();
    $quickEditUrl = self::PAGES."/{$page->getId()}/quick-edit?url={$url->getId()}";
    $this->doctrine()->clear();

    $crawler = $this->client->request('GET', $quickEditUrl);

    self::assertResponseIsSuccessful();
    self::assertSame('Services', $crawler->filter('[name="quick_edit[name]"]')->attr('value'));
    self::assertCount(0, $crawler->filter('[name$="[parent]"], [name$="[pathLast]"], [name*="contentBlock"]'));
    $form = $crawler->filter('form')->form();
    $this->doctrine()->clear();

    $crawler = $this->client->submit($form, [
      'quick_edit[name]' => 'Our services',
      'quick_edit[refH1]' => 'What we do',
      'quick_edit[urlParameters][0][seoTitle]' => 'Services of Austral',
    ]);

    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('[data-quick-edit-saved]'));
    $this->doctrine()->clear();
    $saved = $this->doctrine()->find(Page::class, $page->getId());
    self::assertInstanceOf(Page::class, $saved);
    self::assertSame('Our services', $saved->getName());
    self::assertSame('What we do', $saved->getRefH1());
    self::assertSame('services', $saved->getKeyname());
    self::assertSame($homepage->getId(), $saved->getParent()?->getId());
    self::assertSame('Services of Austral', $this->urlOf($saved)->getSeoTitle());
    self::assertSame($path, $this->urlOf($saved)->getPath());
  }

  /**
   * testTheQuickEditNeedsTheNameOfThePage
   *
   * @return void
   */
  public function testTheQuickEditNeedsTheNameOfThePage(): void
  {
    $page = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $form = $this->client->request('GET', self::PAGES."/{$page->getId()}/quick-edit")->filter('form')->form();

    $this->client->submit($form, ['quick_edit[name]' => '']);

    self::assertResponseStatusCodeSame(422);
    $this->doctrine()->clear();
    self::assertSame('Home', $this->doctrine()->find(Page::class, $page->getId())?->getName());
  }

  /**
   * A page or one of its descendants is never offered as its parent.
   */
  public function testTheDescendantsAreNotChoicesOfTheParent(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $design = $this->page('Design', 'design', ['parent' => $services]);
    $logo = $this->page('Logo', 'logo', ['parent' => $design]);
    $contact = $this->page('Contact', 'contact', ['parent' => $homepage]);
    // The children of a page are read from the database, as in a new request (Page::setParent() does not fill the
    // collection of the parent).
    $this->doctrine()->clear();

    $crawler = $this->client->request('GET', $this->editUrl($services->getId()));

    self::assertResponseIsSuccessful();
    $choices = $this->optionValues($crawler->filter('select[name$="[parent]"]'));
    self::assertContains($homepage->getId(), $choices);
    self::assertContains($contact->getId(), $choices);
    self::assertNotContains($services->getId(), $choices, 'The page itself.');
    self::assertNotContains($design->getId(), $choices, 'A child.');
    self::assertNotContains($logo->getId(), $choices, 'A descendant of a child.');
  }

  /**
   * A descendant sent as parent is refused: the page is not saved (no cycle in the tree). The choices exclude the
   * descendants, so the form refuses the value before the constraint "errors.page_parent_cycle" of PageAdmin.
   */
  public function testADescendantIsRefusedAsParent(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $design = $this->page('Design', 'design', ['parent' => $services]);
    $this->doctrine()->clear();
    $crawler = $this->client->request('GET', $this->editUrl($services->getId()));
    self::assertResponseIsSuccessful();
    $select = $crawler->filter('select[name$="[parent]"]');
    $form = $select->closest('form')?->form();
    self::assertNotNull($form);
    $form->disableValidation();
    $form->setValues([(string) $select->attr('name') => $design->getId()]);

    $this->client->submit($form);

    self::assertFalse($this->client->getResponse()->isRedirection(), 'The form is shown again with its error.');
    $this->doctrine()->clear();
    $read = $this->doctrine()->find(Page::class, $services->getId());
    self::assertInstanceOf(Page::class, $read);
    self::assertSame($homepage->getId(), $read->getParent()?->getId(), 'The parent is not changed.');
  }

  /**
   * The homepage is the parent by default of a new page only: the form of an existing page without parent does not
   * choose one for it (the page is changed only when it is saved).
   */
  public function testAnExistingPageWithoutParentGetsNoParentWhenItIsShown(): void
  {
    $this->page('Home', 'homepage', ['isHomepage' => true]);
    $orphan = $this->page('Orphan', 'orphan');

    $crawler = $this->client->request('GET', $this->editUrl($orphan->getId()));

    self::assertResponseIsSuccessful();
    $parent = $crawler->filter('select[name$="[parent]"]');
    self::assertCount(1, $parent);
    self::assertSame([], array_values(array_filter($parent->filter('option[selected]')->each(static fn (Crawler $option): string => (string) $option->attr('value')), static fn (string $value): bool => '' !== $value)));
    $this->doctrine()->clear();
    $read = $this->doctrine()->find(Page::class, $orphan->getId());
    self::assertInstanceOf(Page::class, $read);
    self::assertNull($read->getParent(), 'Showing the form writes nothing.');
  }

  /**
   * An area of austral_website.page_areas has its own editor of blocks, with its limits, before the content.
   */
  public function testTheAreasOfThePages(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);

    $crawler = $this->client->request('GET', $this->editUrl($homepage->getId()));

    self::assertResponseIsSuccessful();
    $editors = $crawler->filter('[data-content-block-editor]');
    self::assertSame(['form_contentBlocks_hero', 'form_contentBlocks_master'], $editors->each(static fn (Crawler $editor): string => (string) $editor->attr('id')));
    self::assertSame('1', $editors->first()->attr('data-content-block-max'));
    self::assertNull($editors->last()->attr('data-content-block-max'));
    self::assertStringContainsString('Hero banner', $crawler->filter('body')->text());

    // The fields by use: the name, the presentation in the lists, the H1 above the hero banner, the content
    $names = $crawler->filter('[name="form[name]"], [name="form[summary]"], [name="form[refH1]"], [data-content-block-editor]')
      ->each(static fn (Crawler $field): string => (string) ($field->attr('name') ?? $field->attr('id')));
    self::assertSame(['form[name]', 'form[summary]', 'form[refH1]', 'form_contentBlocks_hero', 'form_contentBlocks_master'], $names);
  }

  /**
   * The container "hero-banner" (command austral:website:hero-banner) is offered in the area of the hero banner only.
   */
  public function testTheHeroBannerIsOfferedInItsArea(): void
  {
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    new CommandTester(new Application($kernel)->find('austral:website:hero-banner'))->execute([]);
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);

    $crawler = $this->client->request('GET', $this->editUrl($homepage->getId()));

    self::assertResponseIsSuccessful();
    $candidate = (string) $crawler->filter('#form_contentBlocks_hero [data-content-block-candidate]')->attr('data-content-block-candidate');
    self::assertSame([$candidate], json_decode((string) $crawler->filter('#form_contentBlocks_hero')->attr('data-content-block-places'), true)['root'] ?? null);
    self::assertSame([], json_decode((string) $crawler->filter('#form_contentBlocks_master')->attr('data-content-block-places'), true)['root'] ?? null);
  }

  public function testTheFormOfAVariable(): void
  {
    $crawler = $this->client->request('GET', self::CONFIGS.'/new');

    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('[name$="[keyname]"]'));
    self::assertCount(1, $crawler->filter('[name$="[type]"]'));
  }

  /**
   * A page without key gets "<name>-<id>" in the length of the column, with its whole identifier.
   */
  public function testTheKeyOfAPageWithALongName(): void
  {
    $this->page('Home', 'homepage', ['isHomepage' => true]);

    $this->submit(self::PAGES.'/new', ['form[name]' => str_repeat('Été ', 60)]);

    self::assertResponseRedirects();
    $page = $this->doctrine()->getRepository(Page::class)->findOneBy(['isHomepage' => false]);
    self::assertInstanceOf(Page::class, $page);
    self::assertStringStartsWith('ete-ete-', (string) $page->getKeyname());
    self::assertStringEndsWith("-{$page->getId()}", (string) $page->getKeyname());
    self::assertLessThanOrEqual(PageInterface::KEYNAME_MAX_LENGTH, \strlen((string) $page->getKeyname()));
  }

  /**
   * One homepage by site: another page cannot become the homepage, the homepage itself is saved.
   */
  public function testASecondHomepageIsRefused(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $about = $this->page('About us', 'about', ['parent' => $homepage]);

    foreach ([self::PAGES.'/new', $this->editUrl($about->getId())] as $url)
    {
      $this->submit($url, ['form[name]' => 'Second', 'form[isHomepage]' => '1']);

      self::assertResponseStatusCodeSame(422);
      self::assertStringContainsString('This site already has a homepage: "Home".', $this->text());
    }
    $this->doctrine()->clear();
    self::assertCount(1, $this->doctrine()->getRepository(Page::class)->findBy(['isHomepage' => true]));

    $this->submit($this->editUrl($homepage->getId()), ['form[name]' => 'Welcome']);
    self::assertResponseRedirects();
  }

  public function testTheFirstHomepageIsAccepted(): void
  {
    $this->submit(self::PAGES.'/new', ['form[name]' => 'Home', 'form[isHomepage]' => '1']);

    self::assertResponseRedirects();
    self::assertCount(1, $this->doctrine()->getRepository(Page::class)->findBy(['isHomepage' => true]));
  }

  /**
   * The homepage that is no longer one: it is never its own parent.
   */
  public function testAHomepageIsNeverItsOwnParent(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);

    $this->submit($this->editUrl($homepage->getId()), ['form[isHomepage]' => '0']);

    self::assertResponseRedirects();
    $this->doctrine()->clear();
    $page = $this->doctrine()->find(Page::class, $homepage->getId());
    self::assertInstanceOf(Page::class, $page);
    self::assertFalse($page->getIsHomepage());
    self::assertNull($page->getParent());
  }

  /**
   * The key of a variable is unique: the key saved is checked, typed or made from the name.
   */
  public function testTheKeyOfAnotherVariableIsRefused(): void
  {
    $this->submit(self::CONFIGS.'/new', ['form[name]' => 'Phone number', 'form[type]' => 'text']);
    self::assertResponseRedirects();

    foreach (['form[name]' => 'Phone  Number', 'form[keyname]' => 'Phone Number'] as $field => $value)
    {
      $this->submit(self::CONFIGS.'/new', [$field => $value, 'form[type]' => 'text'] + ['form[name]' => 'Other']);

      self::assertResponseStatusCodeSame(422);
      self::assertStringContainsString('The key "phone-number" is already used by another variable.', $this->text());
    }
    $this->doctrine()->clear();
    $configs = $this->doctrine()->getRepository(Config::class)->findAll();
    self::assertCount(1, $configs);

    $this->submit(self::CONFIGS.'/'.$configs[0]->getId().'/edit', ['form[contentText]' => '01 02 03 04 05']);
    self::assertResponseRedirects();
  }

  public function testTheTextsOfTheFormOfAVariable(): void
  {
    $this->client->request('GET', self::CONFIGS.'/new');

    self::assertResponseIsSuccessful();
    self::assertStringNotContainsString('fields.type.entitled', $this->text());
    self::assertStringNotContainsString('fieldset.config_value', $this->text());
  }

  /**
   * The button "Create a page" of 3.1, now in the bridge: the module has a variant by domain, so the button opens the
   * module, where the domain is chosen (DashboardListener).
   */
  public function testTheButtonCreateAPageOfTheDashboard(): void
  {
    $crawler = $this->client->request('GET', '/austral-admin/');

    self::assertResponseIsSuccessful();
    $action = $crawler->filter('.austral-admin-dashboard-block--actions a.austral-admin-dashboard-action--page');
    self::assertCount(1, $action, 'An action of the admin.');
    self::assertStringStartsWith(self::PAGES_MODULE, (string) $action->attr('href'));
    self::assertSame('Create a page', $action->filter('.entitled')->text());
  }

  /**
   * submit
   * Sends the form of a page of the admin with some values.
   *
   * @param string                $url
   * @param array<string, string> $values
   *
   * @return void
   */
  private function submit(string $url, array $values): void
  {
    $this->doctrine()->clear();
    $crawler = $this->client->request('GET', $url);
    self::assertResponseIsSuccessful();
    $form = $crawler->filter('[name="form[name]"]')->closest('form')?->form();
    self::assertNotNull($form);
    $this->doctrine()->clear();

    $this->client->submit($form->setValues($values));
  }

  /**
   * text
   * The text of the page shown.
   *
   * @return string
   */
  private function text(): string
  {
    return $this->client->getCrawler()->filter('body')->text();
  }

  /**
   * editUrl
   * URL of the form of an existing page.
   *
   * @param string $id
   *
   * @return string
   */
  private function editUrl(string $id): string
  {
    return self::PAGES.'/'.$id.'/edit';
  }

  /**
   * optionValues
   *
   * @param Crawler $select
   *
   * @return list<string>
   */
  private function optionValues(Crawler $select): array
  {
    self::assertCount(1, $select);

    return array_values(array_filter($select->filter('option')->each(static fn (Crawler $option): string => (string) $option->attr('value')), static fn (string $value): bool => '' !== $value));
  }
}
