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

namespace Austral\WebsiteBundle\Bridge\Admin;

use Austral\ContentBlockBundle\Link\Selector\LinkSelectorGroup;
use Austral\ContentBlockBundle\Link\Selector\LinkSelectorItem;
use Austral\ContentBlockBundle\Link\Selector\LinkSelectorProviderInterface;
use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\Contracts\Link\LinkResolverInterface;
use Austral\DomainBundle\Entity\Interfaces\DomainInterface;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Austral\WebsiteBundle\Page\PageDomainIds;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Page Link Selector Provider.
 *
 * The pages in the selector of the internal links of content-block-bundle: one group by site (the domains without
 * virtual ones, the master first; a single group without domain), its pages as a tree (the pages without parent in
 * the site at the root, then their children) with their URL, and a search on their name. The group of the master
 * site has the id of the target "Page" of content-block: it replaces its flat list (priority 10 > 0). The pages of
 * every domain are in each site. Nothing when the page is not a target with link: true (#[ContentBlockTarget]).
 * Bridge of admin-bundle: the selector is a page of the admin (module content-block-link-selector).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class PageLinkSelectorProvider implements LinkSelectorProviderInterface, ResetInterface
{
  /**
   * Priority of the tag austral_content_block.link_selector_provider: before TargetLinkSelectorProvider (0).
   */
  public const int PRIORITY = 10;

  /**
   * @var array<string, ?string>|null Domain id of each group (null: no domain), by group id
   */
  private ?array $groups = null;

  /**
   * @var array<string, array{pages: array<string, PageInterface>, children: array<string, list<string>>, roots: list<string>}>
   */
  private array $trees = [];

  /**
   * PageLinkSelectorProvider constructor
   *
   * @param PageEntityManager         $pageEntityManager
   * @param PageDomainIds             $pageDomainIds
   * @param DomainsManagement<object> $domainsManagement
   * @param ContentBlockTargets       $targets
   * @param LinkResolverInterface     $linkResolver
   * @param TranslatorInterface|null  $translator
   */
  public function __construct(
    private readonly PageEntityManager $pageEntityManager,
    private readonly PageDomainIds $pageDomainIds,
    private readonly DomainsManagement $domainsManagement,
    private readonly ContentBlockTargets $targets,
    private readonly LinkResolverInterface $linkResolver,
    private readonly ?TranslatorInterface $translator = null,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function groups(): iterable
  {
    $target = $this->target();
    if (null === $target)
    {
      return;
    }
    $domains = $this->domainsById();
    foreach (array_keys($this->groupDomainIds()) as $position => $groupId)
    {
      $domainId = $this->groupDomainIds()[$groupId];
      $label = null !== $domainId && isset($domains[$domainId]) ? ($domains[$domainId]->getName() ?: $domains[$domainId]->getDomain()) : $this->trans('pages.names.pagesManage.plural');
      yield new LinkSelectorGroup($groupId, $label, null, self::PRIORITY - $position);
    }
  }

  /**
   * {@inheritDoc}
   */
  public function items(string $group, ?string $parent = null, ?string $search = null): iterable
  {
    if (null === $this->target() || !\array_key_exists($group, $this->groupDomainIds()))
    {
      return;
    }
    $tree = $this->tree($group);
    if (null !== $search && '' !== $search)
    {
      $search = mb_strtolower($search);
      foreach ($tree['pages'] as $id => $page)
      {
        if (str_contains(mb_strtolower((string) $page->getName()), $search))
        {
          yield $this->item($page, isset($tree['children'][$id]));
        }
      }

      return;
    }
    $ids = $tree['roots'];
    if (null !== $parent)
    {
      $parentId = $this->pageId($parent);
      $ids = null !== $parentId ? ($tree['children'][$parentId] ?? []) : [];
    }
    foreach ($ids as $id)
    {
      yield $this->item($tree['pages'][$id], isset($tree['children'][$id]));
    }
  }

  /**
   * {@inheritDoc}
   */
  public function describe(string $key): ?LinkSelectorItem
  {
    $id = null !== $this->target() ? $this->pageId($key) : null;
    $page = null !== $id ? $this->pageEntityManager->getRepository()?->find($id) : null;

    return $page instanceof PageInterface ? $this->item($page, !$page->getChildren()->isEmpty()) : null;
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->groups = null;
    $this->trees = [];
  }

  /**
   * target
   * The short classname of the page when it is a target of the internal links of content-block, else null.
   *
   * @return string|null
   */
  private function target(): ?string
  {
    $class = $this->pageEntityManager->getClass();
    if (null === $class || !class_exists($class))
    {
      return null;
    }
    $shortName = new \ReflectionClass($class)->getShortName();

    return null !== $this->targets->forLink($shortName) ? $shortName : null;
  }

  /**
   * groupDomainIds
   * The domain of each group, by group id: the master site has the id of the target, the other sites "<target>-<id
   * of the domain>"; a single group without domain when there is no domain.
   *
   * @return array<string, ?string>
   */
  private function groupDomainIds(): array
  {
    if (null !== $this->groups)
    {
      return $this->groups;
    }
    $target = (string) $this->target();
    $domainIds = array_keys($this->domainsById());
    if ([] === $domainIds)
    {
      return $this->groups = [$target => null];
    }
    $groups = [];
    foreach ($domainIds as $position => $domainId)
    {
      $groups[0 === $position ? $target : "{$target}-{$domainId}"] = $domainId;
    }

    return $this->groups = $groups;
  }

  /**
   * domainsById
   * The sites: the domains without the virtual ones, the master first.
   *
   * @return array<string, DomainInterface<object>>
   */
  private function domainsById(): array
  {
    $domains = [];
    foreach ($this->domainsManagement->getDomainsWithoutVirtual() as $domain)
    {
      $domains[$domain->getId()] = $domain;
    }
    $masterId = $this->domainsManagement->getDomainMaster()?->getId();
    if (null !== $masterId && isset($domains[$masterId]))
    {
      $domains = [$masterId => $domains[$masterId]] + $domains;
    }

    return $domains;
  }

  /**
   * tree
   * The pages of a group by id, the children of each page (by position) and the pages at the root: the pages without
   * parent in the site.
   *
   * @param string $group
   *
   * @return array{pages: array<string, PageInterface>, children: array<string, list<string>>, roots: list<string>}
   */
  private function tree(string $group): array
  {
    if (isset($this->trees[$group]))
    {
      return $this->trees[$group];
    }
    $domainId = $this->groupDomainIds()[$group];
    $pages = [];
    foreach ($this->pageEntityManager->getRepository()?->selectForLinks($this->pageDomainIds->of($domainId, true)) ?? [] as $page)
    {
      $pages[(string) $page->getId()] = $page;
    }
    $children = [];
    $roots = [];
    foreach ($pages as $id => $page)
    {
      $parentId = $page->getParent()?->getId();
      if (null !== $parentId && isset($pages[(string) $parentId]) && (string) $parentId !== $id)
      {
        $children[(string) $parentId][] = $id;
      }
      else
      {
        $roots[] = $id;
      }
    }

    return $this->trees[$group] = ['pages' => $pages, 'children' => $children, 'roots' => $roots];
  }

  /**
   * pageId
   * The id of the page of a key "<target>:<id>", null for another key.
   *
   * @param string $key
   *
   * @return string|null
   */
  private function pageId(string $key): ?string
  {
    $target = $this->target();
    $prefix = "{$target}:";

    return null !== $target && str_starts_with($key, $prefix) && \strlen($key) > \strlen($prefix) ? substr($key, \strlen($prefix)) : null;
  }

  /**
   * item
   * A page in the selector: its key, its name and its URL (null when it is not published).
   *
   * @param PageInterface $page
   * @param bool          $hasChildren
   *
   * @return LinkSelectorItem
   */
  private function item(PageInterface $page, bool $hasChildren): LinkSelectorItem
  {
    $target = (string) $this->target();
    $id = (string) $page->getId();
    $name = (string) $page->getName();

    return new LinkSelectorItem("{$target}:{$id}", '' !== $name ? $name : (string) $page->getKeyname(), $this->linkResolver->resolve($target, $id)?->url, $hasChildren);
  }

  /**
   * trans
   *
   * @param string $key Translation key (domain austral)
   *
   * @return string
   */
  private function trans(string $key): string
  {
    return null !== $this->translator ? $this->translator->trans($key, [], 'austral') : $key;
  }
}
