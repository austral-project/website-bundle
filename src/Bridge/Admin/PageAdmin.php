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
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Module\Module;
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

/**
 * Austral Page Admin.
 *
 * Module "page": the tree of the pages of a domain (variant of domain-bundle), as in 3.1:
 * - the list shows the homepage of the domain, then the pages under it with their children (the pages of all the
 *   domains: the pages without parent);
 * - a page that is not the homepage has a parent, the homepage of the domain by default for a new page and when it is
 *   saved without parent (not for the pages of all the domains); a homepage has no parent; a page or one of its
 *   descendants cannot be its parent (the choices exclude them, a constraint checks it);
 * - a page without key gets "<name>-<id>";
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
   */
  public function __construct(
    private readonly AuthorizationCheckerInterface $authorizationChecker,
    private readonly PageEntityManager $pageEntityManager,
    private readonly PageDomainIds $pageDomainIds,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getEvents(): array
  {
    return [AdminEvents::FORM_SAVE_BEFORE => 'formSaveBefore'];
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
    $forAllDomains = DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS === $this->domainId($event->getModule());
    if (!$forAllDomains)
    {
      $event->addSection(self::SECTION_HOMEPAGE, 'pages.list.page.homepage', static function (QueryBuilder $queryBuilder, string $alias): void {
        $queryBuilder->andWhere("{$alias}.isHomepage = :austral_website_is_homepage")
          ->setParameter('austral_website_is_homepage', true);
      });
    }
    $event->addSection('default', false, static function (QueryBuilder $queryBuilder, string $alias) use ($forAllDomains): void {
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

    $event->getMapper()
      // The homepage is a section of its own: its children are the pages of the section "default"
      ->children(static fn (mixed $page): iterable => $page instanceof PageInterface && !$page->getIsHomepage() ? $page->getChildren() : [], self::LIST_MAX_DEPTH)
      ->add(new TemplateColumn('picto', ['label' => false, 'template' => self::TEMPLATE_PICTO]))
      ->add(new TemplateColumn('name', ['label' => 'fields.pageName.entitled', 'template' => self::TEMPLATE_TITLE]))
      ->add(new TemplateColumn('children', ['label' => 'fields.children.entitled', 'template' => self::TEMPLATE_CHILDREN]));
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
    $domainId = $this->domainId($event->getModule());
    $forAllDomains = DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS === $domainId;
    $isRoot = $this->authorizationChecker->isGranted('ROLE_ROOT');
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
          if ($object instanceof PageInterface && $parent instanceof PageInterface && $this->isInBranchOf($parent, $object))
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
      ]));

    $mapper->addFieldset('devConfig', 'fieldset.dev.config')
      ->setCollapse(true)
      ->setVisible($isRoot)
      ->add(TextField::create('keyname', ['visible' => $isRoot, 'auto_constraints' => false]))
      ->add(TextField::create('australPictoClass', ['visible' => $isRoot]))
      ->add(TextField::create('entityExtends', ['visible' => $isRoot, 'helper' => 'fields.entityExtends.information']));

    $mapper->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(TextField::create('name', [
        'label' => 'fields.pageName.entitled',
        'required' => true,
        'constraints' => [new NotBlank(message: 'errors.required')],
        'form_options' => ['empty_data' => ''],
      ]))
      ->add(TextField::create('refH1', ['placeholder' => 'fields.refH1.placeholder']))
      ->addGroup('generalInformations', false)
        ->addGroup('generalInformationsSummary', false)
          ->setDirection(Group::DIRECTION_COLUMN)
          ->setSize(Group::SIZE_COL_6)
          ->add(TextareaField::create('summary'))
        ->end()
        ->addGroup('image', false)
          ->setDirection(Group::DIRECTION_COLUMN)
          ->setSize(Group::SIZE_COL_6)
          ->add(UploadField::create('image'))
          ->add(TextField::create('imageAlt', ['label' => 'fields.alt.entitled']))
          ->add(TextField::create('imageReelname', ['label' => 'fields.reelname.entitled']))
        ->end()
      ->end();

    $mapper->addFieldset('contentBlock', 'fieldset.contentBlock')
      ->add(ContentBlockField::create(ComponentsInterface::DEFAULT_AREA));
  }

  /**
   * formSaveBefore
   * A page without key gets "<name>-<id>"; a homepage has no parent; a page without parent gets the homepage of its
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
      $page->setKeyname("{$page->getName()}-{$page->getId()}");
    }
    if ($page->getIsHomepage())
    {
      $page->setParent(null);

      return;
    }
    $parent = $page->getParent();
    $domainId = $this->domainId($event->getModule());
    if ((null === $parent || $parent->getId() === $page->getId()) && DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS !== $domainId)
    {
      $page->setParent($this->defaultParent($domainId));
    }
  }

  /**
   * domainId
   * The domain of the variant of the module (domain-bundle), null without variant (single domain).
   *
   * @param Module $module
   *
   * @return string|null
   */
  private function domainId(Module $module): ?string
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
   * defaultParent
   * The homepage of a domain.
   *
   * @param string|null $domainId
   *
   * @return PageInterface|null
   */
  private function defaultParent(?string $domainId): ?PageInterface
  {
    return $this->pageEntityManager->getRepository()?->retrieveHomepage($this->pageDomainIds->of($domainId));
  }

  /**
   * isInBranchOf
   * Whether a page is a page or one of its descendants: its parents are read up to the root.
   *
   * @param PageInterface $page
   * @param PageInterface $root
   *
   * @return bool
   */
  private function isInBranchOf(PageInterface $page, PageInterface $root): bool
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
