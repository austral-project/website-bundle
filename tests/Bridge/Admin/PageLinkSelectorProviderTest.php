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

use Austral\ContentBlockBundle\Link\Selector\LinkSelectorGroup;
use Austral\ContentBlockBundle\Link\Selector\LinkSelectorItem;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\WebsiteBundle\Bridge\Admin\PageLinkSelectorProvider;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The pages in the selector of the internal links of content-block-bundle: one group by site with the id of the
 * target "Page" for the master site (it replaces the flat list of content-block), the pages as a tree, a search on
 * their name, their URL, and the description of a stored key.
 */
#[CoversClass(PageLinkSelectorProvider::class)]
final class PageLinkSelectorProviderTest extends WebsiteWebTestCase
{
  protected static bool $withAdmin = true;

  public function testWithoutDomainTheSiteIsASingleGroupWithTheIdOfTheTarget(): void
  {
    self::assertSame(['Page'], array_map(static fn (LinkSelectorGroup $group): string => $group->id, $this->linkGroups()));
    self::assertGreaterThan(0, $this->linkGroups()[0]->priority, 'Before the flat list of content-block (priority 0).');
  }

  public function testThePagesAreATree(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $design = $this->page('Design', 'design', ['parent' => $services]);
    $contact = $this->page('Contact', 'contact', ['parent' => $homepage]);
    $this->doctrine()->clear();

    $roots = $this->items('Page');
    self::assertSame(['Page:'.$homepage->getId()], $this->keys($roots));
    self::assertTrue($roots[0]->hasChildren);

    $children = $this->items('Page', 'Page:'.$homepage->getId());
    self::assertSame(['Page:'.$services->getId(), 'Page:'.$contact->getId()], $this->keys($children), 'By position.');
    self::assertTrue($children[0]->hasChildren);
    self::assertFalse($children[1]->hasChildren);
    self::assertSame(['Page:'.$design->getId()], $this->keys($this->items('Page', 'Page:'.$services->getId())));
    self::assertSame([], $this->items('Page', 'Page:'.$design->getId()));
    self::assertSame([], $this->items('Page', 'Other:'.$design->getId()), 'A key of another target.');
  }

  public function testTheSearchIsOnTheNameOfEveryPage(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $services = $this->page('Services', 'services', ['parent' => $homepage]);
    $design = $this->page('Web design', 'design', ['parent' => $services]);
    $this->doctrine()->clear();

    $items = $this->items('Page', null, 'DESIGN');

    self::assertSame(['Page:'.$design->getId()], $this->keys($items));
    self::assertSame('Web design', $items[0]->label);
  }

  public function testAnItemHasTheUrlOfItsPage(): void
  {
    $homepage = $this->page('Home', 'homepage', ['isHomepage' => true]);
    $about = $this->page('About us', 'about', ['parent' => $homepage]);
    $path = $this->urlOf($about)->getPath();

    $item = $this->provider()->describe('Page:'.$about->getId());

    self::assertInstanceOf(LinkSelectorItem::class, $item);
    self::assertSame('About us', $item->label);
    self::assertNotNull($item->url);
    self::assertStringEndsWith('/'.$path, $item->url);
    self::assertNull($this->provider()->describe('Page:unknown'));
    self::assertNull($this->provider()->describe('Other:'.$about->getId()));
  }

  public function testEachSiteIsAGroupWithItsPagesAndThePagesOfEveryDomain(): void
  {
    $master = $this->domain('www.a.test', ['isMaster' => true, 'name' => 'Site A']);
    $other = $this->domain('www.b.test', ['name' => 'Site B']);
    $homeA = $this->page('Home A', 'homepage', ['isHomepage' => true, 'domainId' => $master->getId()]);
    $homeB = $this->page('Home B', 'homepage-b', ['isHomepage' => true, 'domainId' => $other->getId()]);
    $legal = $this->page('Legal notice', 'legal', ['domainId' => DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS]);
    $this->doctrine()->clear();
    $this->resetServices();

    $groups = $this->linkGroups();
    self::assertSame(['Page', 'Page-'.$other->getId()], array_map(static fn (LinkSelectorGroup $group): string => $group->id, $groups));
    self::assertSame(['Site A', 'Site B'], array_map(static fn (LinkSelectorGroup $group): string => $group->label, $groups));
    self::assertSame(['Page:'.$homeA->getId(), 'Page:'.$legal->getId()], $this->keys($this->items('Page')));
    self::assertSame(['Page:'.$homeB->getId(), 'Page:'.$legal->getId()], $this->keys($this->items('Page-'.$other->getId())));
    self::assertSame([], $this->items('Page-unknown'));
  }

  private function provider(): PageLinkSelectorProvider
  {
    $provider = static::getContainer()->get(PageLinkSelectorProvider::class);
    self::assertInstanceOf(PageLinkSelectorProvider::class, $provider);

    return $provider;
  }

  /**
   * @return list<LinkSelectorGroup>
   */
  private function linkGroups(): array
  {
    return array_values([...$this->provider()->groups()]);
  }

  /**
   * @return list<LinkSelectorItem>
   */
  private function items(string $group, ?string $parent = null, ?string $search = null): array
  {
    return array_values([...$this->provider()->items($group, $parent, $search)]);
  }

  /**
   * @param list<LinkSelectorItem> $items
   *
   * @return list<string>
   */
  private function keys(array $items): array
  {
    return array_map(static fn (LinkSelectorItem $item): string => $item->key, $items);
  }
}
