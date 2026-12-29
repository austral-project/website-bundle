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
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\FilterBundle\Filter\ChoiceFilter;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FormBundle\Field\CollectionEmbedField;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\SwitcherField;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Field\TemplateField;
use Austral\FormBundle\Field\TextareaField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Field\UploadField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\ListBundle\Column\DateColumn;
use Austral\ListBundle\Column\ValueColumn;
use Austral\ToolsBundle\AustralTools;
use Austral\WebsiteBundle\Config\ConfigKeynames;
use Austral\WebsiteBundle\Config\ConfigType;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigInterface;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigTranslateInterface;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigValueByDomainInterface;
use Austral\WebsiteBundle\Event\ConfigVariableFunctionEvent;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Austral Config Admin.
 *
 * Module "config/config": the variables of the website, as in 3.1. The fields of the values shown depend on the type
 * of the variable; on a site with domains, a variable can have values by domain (withDomain): one entry by domain,
 * created when the form is saved. A variable without key gets its name as key; the key of another variable is refused.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ConfigAdmin extends Admin
{
  /**
   * Template of the name of the event of a variable of type function-name.
   */
  public const string TEMPLATE_FUNCTION_NAME = '@AustralWebsite/admin/config-function-name/config-function-name.html.twig';

  /**
   * Classes of the fields shown for each type (script view-by-choices of the admin).
   */
  public const array VIEW_BY_TYPE = [
    ConfigType::All->value => 'element-view-all',
    ConfigType::Text->value => 'element-view-text',
    ConfigType::InternalLink->value => 'element-view-internal-link',
    ConfigType::Image->value => 'element-view-image',
    ConfigType::ImageText->value => ['element-view-image', 'element-view-text'],
    ConfigType::File->value => 'element-view-file',
    ConfigType::FileText->value => ['element-view-file', 'element-view-text'],
    ConfigType::Checkbox->value => 'element-view-checkbox',
    ConfigType::FunctionName->value => 'element-view-function-name',
  ];

  /**
   * ConfigAdmin constructor
   *
   * @param DomainsManagement<object> $domainsManagement
   * @param class-string              $configValueByDomainClass Entity of the values by domain of the application
   * @param ConfigKeynames            $configKeynames
   */
  public function __construct(
    private readonly DomainsManagement $domainsManagement,
    private readonly string $configValueByDomainClass,
    private readonly ConfigKeynames $configKeynames,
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
    $alias = $event->getRootAlias();
    if ($event->is(QueryAdminEvent::CONTEXT_LIST))
    {
      $event->getQueryBuilder()
        ->leftJoin("{$alias}.translates", 'translates')->addSelect('translates')
        ->orderBy("{$alias}.name", 'ASC');
    }
    elseif ($event->is(QueryAdminEvent::CONTEXT_EXPORT))
    {
      $event->getQueryBuilder()
        ->leftJoin("{$alias}.translates", 'translates')->addSelect('translates')
        ->orderBy("{$alias}.created", 'DESC');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()
      ->add(new ValueColumn('name'))
      ->add(new ValueColumn('keyname'))
      ->add(new ValueColumn('contentText'))
      ->add(new DateColumn('updated', ['date_format' => 'd/m/Y']));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()
      ->add(new SearchFilter('search', ['properties' => ['name', 'keyname']]))
      ->add(new ChoiceFilter('type', ['choices' => ConfigType::choices()]));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $config = $event->getObject();
    if (!$config instanceof ConfigInterface)
    {
      return;
    }
    $withDomains = [] !== $this->domainsManagement->getDomainsWithoutVirtual();
    $mapper = $event->getMapper();

    if ($withDomains)
    {
      $mapper->addFieldset('right', false, Fieldset::POSITION_RIGHT)
        ->add(SwitcherField::create('withDomain', [
          'choices.status.no' => false,
          'choices.status.yes' => true,
        ], [
          'attr' => [
            'data-view-by-choices-parent' => '.form-container',
            'data-view-by-choices-children' => '.fieldset-by-choice',
            'data-view-by-choices' => (string) json_encode([1 => 'fieldset-values-by-domain', 0 => 'fieldset-values-for-all-domains']),
          ],
        ]));
    }

    $mapper->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(TextField::create('name', [
        'required' => true,
        'constraints' => [new NotBlank(message: 'errors.required')],
        'form_options' => ['empty_data' => ''],
      ]))
      ->add(TextField::create('keyname', [
        'auto_constraints' => false,
        'constraints' => [new Callback(function (mixed $keyname, ExecutionContextInterface $context) use ($config): void {
          $savedKeyname = $this->savedKeyname($config);
          if ('' !== $savedKeyname && $this->configKeynames->isTaken($savedKeyname, $config->getId()))
          {
            $context->buildViolation('errors.config_keyname_unique')->setParameter('%keyname%', $savedKeyname)->setTranslationDomain('austral')->addViolation();
          }
        })],
      ]))
      ->add(SelectField::create('type', ConfigType::choices(), [
        'required' => true,
        'attr' => [
          'data-view-by-choices-parent' => '.form-container',
          'data-view-by-choices-children' => '.view-element-by-choices',
          'data-view-by-choices' => (string) json_encode(self::VIEW_BY_TYPE),
        ],
      ]));

    $mapper->addFieldset('content', 'fieldset.config_value')
      ->setAttr(['class' => 'fieldset-by-choice fieldset-values-for-all-domains'])
      ->add(TextField::create('functionName', ['row_attr' => $this->viewOf('function-name')]))
      ->add(TemplateField::create('functionNameKey', self::TEMPLATE_FUNCTION_NAME, ['row_attr' => $this->viewOf('function-name')], [
        'eventName' => ConfigVariableFunctionEvent::EVENT_AUSTRAL_CONFIG_VARIABLE_FUNCTION_BASE.'.'.($config->getFunctionName() ?: '<functionName>'),
      ]))
      ->adds($this->valueFields());

    if ($withDomains)
    {
      $this->addValuesByDomain($mapper, $config);
    }
  }

  /**
   * formSaveBefore
   * A variable without key gets its name as key.
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  protected function formSaveBefore(FormAdminEvent $event): void
  {
    $config = $event->getObject();
    if ($config instanceof ConfigInterface && (null === $config->getKeyname() || '' === $config->getKeyname()))
    {
      $config->setKeyname($config->getName());
    }
  }

  /**
   * savedKeyname
   * The key saved with a variable: its key, else the one made from its name.
   *
   * @param ConfigInterface $config
   *
   * @return string
   */
  private function savedKeyname(ConfigInterface $config): string
  {
    return $config->getKeyname() ?: AustralTools::generatorKey((string) $config->getName());
  }

  /**
   * valueFields
   * The fields of the values of a variable (its translation or a domain), shown by type.
   *
   * @return list<TextField|TextareaField|SwitchField|UploadField>
   */
  private function valueFields(): array
  {
    return [
      TextareaField::create('contentText', TextareaField::HEIGHT_MIDDLE, ['row_attr' => $this->viewOf('all', 'text')]),
      SwitchField::create('contentBoolean', ['row_attr' => $this->viewOf('all', 'checkbox')]),
      TextField::create('internalLink', ['row_attr' => $this->viewOf('all', 'internal-link'), 'helper' => 'fields.internalLink.information']),
      UploadField::create('image', ['row_attr' => $this->viewOf('all', 'image')]),
      UploadField::create('file', ['row_attr' => $this->viewOf('all', 'file'), 'block_size' => UploadField::BLOCK_SIZE_LIGHT]),
    ];
  }

  /**
   * addValuesByDomain
   * One entry by domain (without the virtual ones) for the values by domain of the current translation.
   *
   * @param FormMapper      $mapper
   * @param ConfigInterface $config
   *
   * @return void
   */
  private function addValuesByDomain(FormMapper $mapper, ConfigInterface $config): void
  {
    $translate = $config instanceof TranslateMasterInterface ? ($config->getTranslateCurrent() ?? $config->createNewTranslateByLanguage()) : null;
    if (!$translate instanceof ConfigTranslateInterface)
    {
      return;
    }
    $valuesByDomain = [];
    foreach ($this->domainsManagement->getDomainsWithoutVirtual() as $domain)
    {
      $valueByDomain = $translate->getValueByDomainId($domain->getId());
      if (null === $valueByDomain)
      {
        $valueByDomain = new ($this->configValueByDomainClass)();
        if (!$valueByDomain instanceof ConfigValueByDomainInterface)
        {
          continue;
        }
        $valueByDomain->setDomainId($domain->getId());
      }
      $valuesByDomain[] = $valueByDomain;
    }

    $entryMapper = new FormMapper('valueByDomain', $this->configValueByDomainClass);
    $entryMapper->addFieldset('contentByDomain', 'fieldset.content_by_domain')
      ->setLabelParametersResolver(fn (?object $valueByDomain): array => [
        '%domainName%' => $valueByDomain instanceof ConfigValueByDomainInterface ? (string) $this->domainsManagement->getDomainById($valueByDomain->getDomainId())?->getName() : '',
      ])
      ->adds($this->valueFields());

    $mapper->addFieldset('valuesByDomain', false, Fieldset::POSITION_NONE)
      ->setAttr(['class' => 'fieldset-by-choice fieldset-values-by-domain'])
      ->add(CollectionEmbedField::create('valuesByDomain', [
        'entry' => ['mapper' => $entryMapper],
        'allow' => ['child' => false, 'add' => false, 'delete' => false],
        'getter' => static fn (): array => $valuesByDomain,
        // The values are changed in place by the form, the new ones are attached to the translation
        'setter' => static function () use ($translate, $valuesByDomain): void {
          foreach ($valuesByDomain as $valueByDomain)
          {
            $translate->addValueByDomain($valueByDomain);
          }
        },
      ]));
  }

  /**
   * viewOf
   * The attributes of the row of a field shown for some types.
   *
   * @param string ...$types
   *
   * @return array{class: string}
   */
  private function viewOf(string ...$types): array
  {
    return ['class' => 'view-element-by-choices '.implode(' ', array_map(static fn (string $type): string => "element-view-{$type}", $types))];
  }
}
