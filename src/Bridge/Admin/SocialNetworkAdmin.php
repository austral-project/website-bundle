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
use Austral\Contracts\File\FileInterface;
use Austral\EntityFileBundle\File\Link\Generator as FileLinkGenerator;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FormBundle\Field\SwitcherField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Field\UploadField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Layout\Group;
use Austral\ListBundle\Column\DateColumn;
use Austral\ListBundle\Column\ImageColumn;
use Austral\ListBundle\Column\SwitchColumn;
use Austral\ListBundle\Column\ValueColumn;
use Austral\WebsiteBundle\Bridge\GraphicItems\GraphicItemPicto;
use Austral\WebsiteBundle\Entity\Interfaces\SocialNetworkInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Url;

/**
 * Austral Social Network Admin.
 *
 * Module "config/social_network": the social networks of the website (social-network-bundle in 3.1), sorted by
 * position, by domain (variant of domain-bundle, with "all the domains"):
 * - the list shows the picto, the name, whether the social network is shown (switch) and the last update;
 * - the form: the name, the URL of the current language (http or https), the uploaded picto (cropper
 *   "social_network_picto"), the picto of graphic-items-bundle when it is installed, whether it is shown, and the key
 *   for the root users;
 * - a social network without key gets its name as key.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class SocialNetworkAdmin extends Admin
{
  /**
   * Size of the picto in the list.
   */
  public const int LIST_PICTO_SIZE = 40;

  /**
   * SocialNetworkAdmin constructor
   *
   * @param AuthorizationCheckerInterface $authorizationChecker
   * @param FileLinkGenerator<object>     $fileLinkGenerator
   * @param GraphicItemPicto|null         $graphicItemPicto     the selector of pictos (graphic-items-bundle)
   */
  public function __construct(
    private readonly AuthorizationCheckerInterface $authorizationChecker,
    private readonly FileLinkGenerator $fileLinkGenerator,
    private readonly ?GraphicItemPicto $graphicItemPicto = null,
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
    $mapper = $event->getMapper();
    $mapper->add(new ImageColumn('picto', [
      'label' => false,
      'width' => self::LIST_PICTO_SIZE,
      'height' => self::LIST_PICTO_SIZE,
      'alt' => static fn (mixed $socialNetwork): string => $socialNetwork instanceof SocialNetworkInterface ? ($socialNetwork->getPictoAlt() ?? '') : '',
      'getter' => $this->pictoUrl(...),
    ]));
    if (null !== $this->graphicItemPicto)
    {
      $mapper->add($this->graphicItemPicto->column('graphicItemIcon', ['label' => false]));
    }
    $mapper->add(new ValueColumn('name'))
      ->add(new SwitchColumn('isActive', ['label' => 'fields.socialNetworkIsActive.entitled'] + $event->toggle('isActive')))
      ->add(new DateColumn('updated', ['date_format' => 'd/m/Y']));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()->add(new SearchFilter('search', ['properties' => ['name', 'keyname']]));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    if (!$event->getObject() instanceof SocialNetworkInterface)
    {
      return;
    }
    $isRoot = $this->authorizationChecker->isGranted('ROLE_ROOT');
    $mapper = $event->getMapper();

    $mapper->addFieldset('right', false, Fieldset::POSITION_RIGHT)
      ->add(SwitcherField::create('isActive', [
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
        'label' => 'fields.socialNetworkIsActive.entitled',
      ]));

    $mapper->addFieldset('devConfig', 'fieldset.dev.config')
      ->setCollapse(true)
      ->setVisible($isRoot)
      ->add(TextField::create('keyname', ['visible' => $isRoot, 'auto_constraints' => false]));

    $fieldset = $mapper->addFieldset('generalInformation', 'fieldset.generalInformation');
    $fieldset->add(TextField::create('name', [
      'required' => true,
      'constraints' => [new NotBlank(message: 'errors.required')],
      'form_options' => ['empty_data' => ''],
    ]))
      ->add(TextField::create('url', [
        'label' => 'fields.socialNetworkUrl.entitled',
        'placeholder' => 'fields.socialNetworkUrl.placeholder',
        'constraints' => [new Url(protocols: ['http', 'https'], requireTld: true)],
      ]));
    // Not named "picto": the name is a CSS class of the group, and .picto is the class of the pictos of the design system
    $groupPicto = $fieldset->addGroup('socialNetworkPictos', false)->setDirection(Group::DIRECTION_ROW);
    $groupPicto->addGroup('pictoUpload', false)
      ->setDirection(Group::DIRECTION_COLUMN)
      ->setSize(Group::SIZE_COL_6)
      // The name of the file and the alternative text are in the modal of the editor of the file (entity-file-bundle)
      ->add(UploadField::create('picto', ['label' => 'fields.socialNetworkPicto.entitled']));
    if (null !== $this->graphicItemPicto)
    {
      $groupPicto->addGroup('pictoGraphicItem', false)
        ->setDirection(Group::DIRECTION_COLUMN)
        ->setSize(Group::SIZE_COL_6)
        ->add($this->graphicItemPicto->field('graphicItemIcon', ['label' => 'fields.graphicItemIcon.entitled']));
    }
  }

  /**
   * formSaveBefore
   * A social network without key gets its name as key.
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  protected function formSaveBefore(FormAdminEvent $event): void
  {
    $socialNetwork = $event->getObject();
    if ($socialNetwork instanceof SocialNetworkInterface && (null === $socialNetwork->getKeyname() || '' === $socialNetwork->getKeyname()))
    {
      $socialNetwork->setKeyname($socialNetwork->getName());
    }
  }

  /**
   * pictoUrl
   * The URL of the uploaded picto of a social network, null without one.
   *
   * @param mixed $socialNetwork
   *
   * @return string|null
   *
   * @throws \Exception when the URL of the picto cannot be generated
   */
  private function pictoUrl(mixed $socialNetwork): ?string
  {
    if (!$socialNetwork instanceof SocialNetworkInterface || !$socialNetwork instanceof FileInterface || null === $socialNetwork->getPicto() || '' === $socialNetwork->getPicto())
    {
      return null;
    }

    return $this->fileLinkGenerator->image($socialNetwork, 'picto', 'original', 'resize', self::LIST_PICTO_SIZE, self::LIST_PICTO_SIZE);
  }
}
