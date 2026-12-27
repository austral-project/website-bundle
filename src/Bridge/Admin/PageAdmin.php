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

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\ObjectAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Page\ListConfigurator;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockField;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\DomainBundle\Bridge\Admin\DomainVariantProvider;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FormBundle\Field\EntityField;
use Austral\FormBundle\Field\SwitcherField;
use Austral\FormBundle\Field\TextareaField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Field\UploadField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Layout\Group;
use Austral\ListBundle\Column\TemplateColumn;
use Austral\ListBundle\Mapper\ListMapper;
use Austral\ToolsBundle\AustralTools;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Austral\WebsiteBundle\Page\PageDomainIds;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Page Admin.
 *
 * Module "page": the tree of the pages of a domain (variant of domain-bundle), as in 3.1:
 * - the list shows the homepage of the domain, then the pages under it with their children (the pages of all the
 *   domains: the pages without parent), in the layout "list" of list-bundle (nested div, no header), as in 3.1;
 * - the picto of a page gives way to the handle of the row when the user can sort (column "sort" of admin-bundle);
 *   the lists of the tree are one sortable group: a page is sorted among its sisters or dropped in the sub-pages of
 *   another page, after a confirmation (its URLs change), and PageSortListener changes its parent;
 * - a page that is not the homepage has a parent, the homepage of the domain by default for a new page and when it is
 *   saved without parent (not for the pages of all the domains); a homepage has no parent; a page or one of its
 *   descendants cannot be its parent (the choices exclude them, a constraint checks it);
 * - a page does not become a homepage when its domain already has one;
 * - a page that has sub-pages is not deleted (PageDeleteListener); "delete all" deletes the sub-pages with their page;
 * - a page without key gets "<name>-<id>", the name shortened to the length of the column;
 * - the fields are grouped by use: the name, what the lists show (summary, image), then the areas of content blocks of
 *   austral_website.page_areas, a fieldset each, before the content (area "master"); the H1 is above the blocks of the
 *   hero banner (HeroBannerFields, the first area that accepts it), with the name without hero banner;
 * - the quick edit opened from the website has the name and the H1, the SEO of the URL is added by seo-bundle;
 * - the key, the picto and entityExtends are for the root users; the template is chosen by TemplateFormListener, the
 *   SEO of the URLs is added by seo-bundle.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class PageAdmin extends Admin
{
  /**
   * Section of the list of the homepage.
   */
  public const string SECTION_HOMEPAGE = 'homepage';

  /**
   * Group of the sortable lists of the tree (component sortable of design-bundle): a page goes from a list to another.
   */
  public const string SORT_GROUP = 'pages';

  /**
   * Templates of the columns of the list.
   */
  public const string TEMPLATE_PICTO = '@AustralWebsite/admin/page-picto/page-picto.html.twig';
  public const string TEMPLATE_TITLE = '@AustralWebsite/admin/page-title/page-title.html.twig';
  public const string TEMPLATE_CHILDREN = '@AustralWebsite/admin/page-children/page-children.html.twig';

  /**
   * Depth of the children shown in the list.
   */
  public const int LIST_MAX_DEPTH = 4;

  /**
   * PageAdmin constructor
   *
   * @param AuthorizationCheckerInterface $authorizationChecker
   * @param PageEntityManager             $pageEntityManager
   * @param PageDomainIds                 $pageDomainIds
   * @param TranslatorInterface           $translator           The texts of the confirmation of a move (attributes)
   * @param HeroBannerFields              $heroBannerFields     The fieldset of the hero banner
   * @param array<string, string|null>    $pageAreas            austral_website.page_areas: titles by name of the area
   */
  public function __construct(
    private readonly AuthorizationCheckerInterface $authorizationChecker,
    private readonly PageEntityManager $pageEntityManager,
    private readonly PageDomainIds $pageDomainIds,
    private readonly TranslatorInterface $translator,
    private readonly HeroBannerFields $heroBannerFields,
    private readonly array $pageAreas = [],
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getEvents(): array
  {
    return [
      AdminEvents::FORM_SAVE_BEFORE => 'formSaveBefore',
      AdminEvents::DELETE_BEFORE => 'deleteBefore',
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    if ($event->is(QueryAdminEvent::CONTEXT_LIST) || $event->is(QueryAdminEvent::CONTEXT_EXPORT))
    {
      $alias = $event->getRootAlias();
      $event->getQueryBuilder()
        ->leftJoin("{$alias}.translates", 'translates')->addSelect('translates')
        ->orderBy("{$alias}.position", 'ASC');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $module = $event->getModule();
    $domainId = self::domainId($module);
    $forAllDomains = DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS === $domainId;
    if (!$forAllDomains)
    {
      $event->addSection(self::SECTION_HOMEPAGE, 'pages.list.page.homepage', static function (QueryBuilder $queryBuilder, string $alias): void {
        $queryBuilder->andWhere("{$alias}.isHomepage = :austral_website_is_homepage")
          ->setParameter('austral_website_is_homepage', true);
      });
    }
    $event->addSection('default', 'pages.list.page.list', static function (QueryBuilder $queryBuilder, string $alias) use ($forAllDomains): void {
      $queryBuilder->leftJoin("{$alias}.parent", 'parent')
        ->leftJoin("{$alias}.children", 'children')->addSelect('children')
        ->leftJoin('children.translates', 'childrenTranslates')->addSelect('childrenTranslates');
      if ($forAllDomains)
      {
        $queryBuilder->andWhere('parent.id IS NULL');
      }
      else
      {
        $queryBuilder->andWhere('parent.isHomepage = :austral_website_parent_is_homepage')
          ->setParameter('austral_website_parent_is_homepage', true)
          ->andWhere("{$alias}.isHomepage = :austral_website_not_homepage")
          ->setParameter('austral_website_not_homepage', false);
      }
    });

    $mapper = $event->getMapper()
      ->setLayout(ListMapper::LAYOUT_LIST)
      // The homepage is a section of its own: its children are the pages of the section "default"
      ->children(static fn (mixed $page): iterable => $page instanceof PageInterface && !$page->getIsHomepage() ? $page->getChildren() : [], self::LIST_MAX_DEPTH)
      // The picto and the handle of the row: the column "sort" is kept by admin-bundle (ListConfigurator), which adds
      // the attributes of the sortable list when the user can sort (among the sisters of a page)
      ->add(new TemplateColumn(ListConfigurator::SORT_COLUMN, ['label' => false, 'property_path' => 'id', 'template' => self::TEMPLATE_PICTO, 'size' => 'col--auto']))
      ->add(new TemplateColumn('name', ['label' => 'fields.pageName.entitled', 'template' => self::TEMPLATE_TITLE, 'size' => 'col--fill']))
      ->add(new TemplateColumn('children', ['label' => 'fields.children.entitled', 'template' => self::TEMPLATE_CHILDREN]));
    // The tree (a page moved to another parent) needs the right to edit too: with the right to sort only, the pages
    // are sorted among their sisters
    if (null !== $module->getDefinition()->getSortableField() && $module->isGranted(ModuleAction::SORT) && $module->isGranted(ModuleAction::EDIT))
    {
      $bodyAttr = $mapper->getOption('body_attr');
      $mapper->setOptions(['body_attr' => (\is_array($bodyAttr) ? $bodyAttr : []) + $this->sortAttributes($forAllDomains ? null : $this->defaultParent($domainId))]);
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()->add(new SearchFilter('search', ['properties' => ['translates.name', 'keyname']]));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $page = $event->getObject();
    if (!$page instanceof PageInterface)
    {
      return;
    }
    $domainId = self::domainId($event->getModule());
    $forAllDomains = DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS === $domainId;
    $isRoot = $this->authorizationChecker->isGranted('ROLE_ROOT');
    $wasHomepage = $page->getIsHomepage();
    if ($event->isCreate() && !$forAllDomains && null === $page->getParent() && !$page->getIsHomepage())
    {
      $page->setParent($this->defaultParent($domainId));
    }
    $mapper = $event->getMapper();

    $mapper->addFieldset('right', false, Fieldset::POSITION_RIGHT)
      ->add(EntityField::create('parent', $event->getModule()->getEntityClass() ?? $page::class, [
        'query_builder' => fn (EntityRepository $repository): QueryBuilder => $this->parentsQuery($repository, $page, $domainId),
        'visible' => !$page->getIsHomepage(),
        'constraints' => [new Callback(function (mixed $parent, ExecutionContextInterface $context) use ($forAllDomains): void {
          $form = $context->getRoot();
          $object = $form instanceof FormInterface ? $form->getData() : null;
          if (!$forAllDomains && null === $parent && $object instanceof PageInterface && !$object->getIsHomepage())
          {
            $context->buildViolation('errors.not_null')->setTranslationDomain('austral')->addViolation();
          }
          if ($object instanceof PageInterface && $parent instanceof PageInterface && self::isInBranchOf($parent, $object))
          {
            $context->buildViolation('errors.page_parent_cycle')->setTranslationDomain('austral')->addViolation();
          }
        })],
      ]))
      ->add(SwitcherField::create('isHomepage', [
        'choices.status.no' => ['value' => false, 'colors' => [
          'backgroundHighlight' => 'var(--color-2-10)',
          'colorChecked' => 'var(--color-2-md)',
          'colorHover' => 'var(--color-2-md)',
        ]],
        'choices.status.yes' => ['value' => true, 'colors' => [
          'backgroundHighlight' => 'var(--others-info-succes-lg)',
          'colorChecked' => 'var(--others-info-succes-sg)',
          'colorHover' => 'var(--others-info-succes-sg)',
        ]],
      ], [
        'visible' => $isRoot && !$forAllDomains,
        'constraints' => [new Callback(function (mixed $isHomepage, ExecutionContextInterface $context) use ($page, $domainId, $wasHomepage): void {
          $homepage = true === $isHomepage && !$wasHomepage ? $this->defaultParent($domainId, $page) : null;
          if (null !== $homepage)
          {
            $context->buildViolation('errors.page_homepage_unique')->setParameter('%name%', (string) $homepage->getName())->setTranslationDomain('austral')->addViolation();
          }
        })],
      ]));

    $mapper->addDevFieldset()
      ->setVisible($isRoot)
      ->add(TextField::create('keyname', ['visible' => $isRoot, 'auto_constraints' => false]))
      ->add(TextField::create('australPictoClass', ['visible' => $isRoot]))
      ->add(TextField::create('entityExtends', ['visible' => $isRoot, 'helper' => 'fields.entityExtends.information']));

    $heroArea = $this->heroBannerFields->heroArea($page);
    $general = $mapper->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add($this->nameField());
    if (null === $heroArea)
    {
      $general->add($this->heroBannerFields->refH1Field());
    }

    $mapper->addFieldset('listPresentation', 'fieldset.listPresentation')
      ->addGroup('generalInformations', false)
        ->addGroup('generalInformationsSummary', false)
          ->setDirection(Group::DIRECTION_COLUMN)
          ->setSize(Group::SIZE_COL_6)
          ->add(TextareaField::create('summary'))
        ->end()
        ->addGroup('image', false)
          ->setDirection(Group::DIRECTION_COLUMN)
          ->setSize(Group::SIZE_COL_6)
          // The name of the file and the alternative text are in the modal of the editor of the file (entity-file-bundle)
          ->add(UploadField::create('image'))
        ->end()
      ->end();

    foreach ($this->pageAreas as $area => $label)
    {
      if ($heroArea === (string) $area)
      {
        $this->heroBannerFields->addFieldset($mapper, $heroArea, $label);
        continue;
      }
      $mapper->addFieldset(HeroBannerFields::FIELDSET_PREFIX.$area, $label ?? $area)
        ->add(ContentBlockField::create((string) $area));
    }

    $mapper->addFieldset('contentBlock', 'fieldset.contentBlock')
      ->add(ContentBlockField::create(ComponentsInterface::DEFAULT_AREA));
  }

  /**
   * {@inheritDoc}
   */
  public function configureQuickFormMapper(FormAdminEvent $event): void
  {
    if (!$event->getObject() instanceof PageInterface)
    {
      return;
    }
    $event->getMapper()->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add($this->nameField())
      ->add($this->heroBannerFields->refH1Field());
  }

  /**
   * formSaveBefore
   * A page without key gets "<name>-<id>" (the name is shortened, never the identifier); a homepage has no parent; a page without parent gets the homepage of its
   * domain (not for the pages of all the domains).
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  protected function formSaveBefore(FormAdminEvent $event): void
  {
    $page = $event->getObject();
    if (!$page instanceof PageInterface)
    {
      return;
    }
    if (null === $page->getKeyname() || '' === $page->getKeyname())
    {
      $name = mb_substr(AustralTools::generatorKey((string) $page->getName()), 0, PageInterface::KEYNAME_MAX_LENGTH - \strlen("-{$page->getId()}"));
      $page->setKeyname("{$name}-{$page->getId()}");
    }
    if ($page->getIsHomepage())
    {
      $page->setParent(null);

      return;
    }
    $parent = $page->getParent();
    $domainId = self::domainId($event->getModule());
    if ((null === $parent || $parent->getId() === $page->getId()) && DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS !== $domainId)
    {
      $page->setParent($this->defaultParent($domainId, $page));
    }
  }

  /**
   * deleteBefore
   * The action "delete all" reads the pages in any order and by batches: the sub-pages of a page are deleted with it,
   * the deepest ones first.
   *
   * @param ObjectAdminEvent $event
   *
   * @return void
   */
  protected function deleteBefore(ObjectAdminEvent $event): void
  {
    $page = $event->getObject();
    if ($page instanceof PageInterface && ModuleAction::TRUNCATE === $event->getRequest()->attributes->get(AdminRouteLoader::ATTRIBUTE_ACTION))
    {
      $this->deleteChildren($page);
    }
  }

  /**
   * deleteChildren
   *
   * @param PageInterface $page
   *
   * @return void
   */
  private function deleteChildren(PageInterface $page): void
  {
    foreach ($this->pageEntityManager->selectRemainingChildrenIds($page) as $childId)
    {
      $child = $this->pageEntityManager->retrieveById($childId);
      if ($child instanceof PageInterface)
      {
        $this->deleteChildren($child);
        $this->pageEntityManager->delete($child, false);
      }
    }
  }

  /**
   * domainId
   * The domain of the variant of the module (domain-bundle), null without variant (single domain). Read by
   * PageSortListener too.
   *
   * @param Module $module
   *
   * @return string|null
   */
  public static function domainId(Module $module): ?string
  {
    foreach ($module->getVariants() as $variant)
    {
      $domainId = $variant->attributes[DomainVariantProvider::ATTRIBUTE_DOMAIN_ID] ?? null;
      if (\is_string($domainId))
      {
        return $domainId;
      }
    }

    return null;
  }

  /**
   * sortAttributes
   * The attributes of the sortable lists of the tree (body_attr of list-bundle, component sortable of design-bundle):
   * the lists are one group (a page goes from a list to another, one page by move), a page dropped in a list gets its
   * parent in the form of the new order (the list of a page: the page; the first level: the homepage of the domain,
   * none for the pages of all the domains), and a page coming from another list is moved after a confirmation (its
   * URLs and the ones of its sub-pages change). The handles and the form of the new order are added by admin-bundle
   * (ListConfigurator). Only when the user can sort and edit; computed only then (a query of the homepage).
   *
   * @param PageInterface|null $parent The parent of the pages of the first level
   *
   * @return array<string, mixed>
   */
  private function sortAttributes(?PageInterface $parent): array
  {
    return [
      'data-sortable-group' => self::SORT_GROUP,
      'data-sortable-multi-drag' => 'false',
      'data-sortable-form-values' => ['parent' => $parent?->getId() ?? ''],
      'data-sortable-confirm' => $this->translator->trans('pages.list.page.move.text', [], 'austral'),
      'data-sortable-confirm-title' => $this->translator->trans('pages.list.page.move.title', [], 'austral'),
      'data-sortable-confirm-yes' => $this->translator->trans('confirm.yes', [], 'austral'),
      'data-sortable-confirm-no' => $this->translator->trans('confirm.no', [], 'austral'),
    ];
  }

  /**
   * nameField
   *
   * @return TextField
   */
  private function nameField(): TextField
  {
    return TextField::create('name', [
      'label' => 'fields.pageName.entitled',
      'required' => true,
      'constraints' => [new NotBlank(message: 'errors.required')],
      'form_options' => ['empty_data' => ''],
    ]);
  }

  /**
   * defaultParent
   * The homepage of a domain.
   *
   * @param string|null        $domainId
   * @param PageInterface|null $excluded Page that is not read (never its own parent)
   *
   * @return PageInterface|null
   */
  private function defaultParent(?string $domainId, ?PageInterface $excluded = null): ?PageInterface
  {
    return $this->pageEntityManager->getRepository()?->retrieveHomepage($this->pageDomainIds->of($domainId), null !== $excluded ? [$excluded->getId()] : []);
  }

  /**
   * isInBranchOf
   * Whether a page is a page or one of its descendants: its parents are read up to the root. Read by
   * PageSortListener too (a page cannot be moved under itself or one of its sub-pages).
   *
   * @param PageInterface $page
   * @param PageInterface $root
   *
   * @return bool
   */
  public static function isInBranchOf(PageInterface $page, PageInterface $root): bool
  {
    $visited = [];
    for ($ancestor = $page; null !== $ancestor && !isset($visited[spl_object_id($ancestor)]); $ancestor = $ancestor->getParent())
    {
      if ($ancestor === $root || $ancestor->getId() === $root->getId())
      {
        return true;
      }
      $visited[spl_object_id($ancestor)] = true;
    }

    return false;
  }

  /**
   * descendantIds
   * The identifiers of the descendants of a page (its children, their children...).
   *
   * @param PageInterface       $page
   * @param array<string, true> $ids  The identifiers found
   *
   * @return array<string, true>
   */
  private function descendantIds(PageInterface $page, array $ids = []): array
  {
    foreach ($page->getChildren() as $child)
    {
      if (!isset($ids[$child->getId()]))
      {
        $ids[$child->getId()] = true;
        $ids = $this->descendantIds($child, $ids);
      }
    }

    return $ids;
  }

  /**
   * parentsQuery
   * The pages that can be the parent of a page: the other pages of its domain (with the pages without domain for the
   * master domain) that are not its descendants, by name.
   *
   * @param EntityRepository<object> $repository
   * @param PageInterface            $page
   * @param string|null              $domainId
   *
   * @return QueryBuilder
   */
  private function parentsQuery(EntityRepository $repository, PageInterface $page, ?string $domainId): QueryBuilder
  {
    $queryBuilder = $repository->createQueryBuilder('root')
      ->leftJoin('root.translates', 'translates')->addSelect('translates')
      ->where('root.id != :pageId')
      ->setParameter('pageId', $page->getId())
      ->orderBy('translates.name', 'ASC');
    $domainIds = $this->pageDomainIds->of($domainId);
    if (null !== $domainIds)
    {
      $condition = 'root.domainId IN (:domainIds)';
      if (\in_array(DomainsManagement::DOMAIN_ID_MASTER, $domainIds, true))
      {
        $condition = "({$condition} OR root.domainId IS NULL)";
      }
      $queryBuilder->andWhere($condition)->setParameter('domainIds', $domainIds);
    }
    $descendantIds = array_keys($this->descendantIds($page));
    if ([] !== $descendantIds)
    {
      $queryBuilder->andWhere('root.id NOT IN (:descendantIds)')->setParameter('descendantIds', $descendantIds);
    }

    return $queryBuilder;
  }
}
