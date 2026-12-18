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

namespace Austral\WebsiteBundle\EntityManager;

use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\EntityManager\EntityManager;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\Repository\PageRepository;
use Doctrine\ORM\EntityManagerInterface as DoctrineEntityManagerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Austral Page Entity Manager.
 *
 * A page created by this manager has a translation in the current language: the language of the manager, else the
 * language of the current request, else the default language of the application.
 *
 * @extends EntityManager<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class PageEntityManager extends EntityManager
{
  /**
   * PageEntityManager constructor
   *
   * @param DoctrineEntityManagerInterface $doctrineEntityManager
   * @param EventDispatcherInterface       $eventDispatcher
   * @param class-string|null              $class
   * @param RequestStack|null              $requestStack
   * @param string|null                    $defaultLanguage       kernel.default_locale
   */
  public function __construct(
    DoctrineEntityManagerInterface $doctrineEntityManager,
    EventDispatcherInterface $eventDispatcher,
    ?string $class = null,
    private readonly ?RequestStack $requestStack = null,
    private readonly ?string $defaultLanguage = null,
  ) {
    parent::__construct($doctrineEntityManager, $eventDispatcher, $class);
  }

  /**
   * {@inheritDoc}
   */
  public function getRepository(?string $entity = null): ?PageRepository
  {
    return $this->repository instanceof PageRepository ? $this->repository : null;
  }

  /**
   * create
   * A new page, with a translation in the current language.
   *
   * @param array<string, mixed> $values
   *
   * @return PageInterface
   *
   * @throws \LogicException when the class of the manager is not a translated page
   */
  public function create(array $values = []): PageInterface
  {
    $object = parent::create($values);
    if (!$object instanceof PageInterface || !$object instanceof TranslateMasterInterface)
    {
      throw new \LogicException(\sprintf('The class "%s" does not implement "%s" and "%s".', $object::class, PageInterface::class, TranslateMasterInterface::class));
    }
    $object->setCurrentLanguage($this->currentLanguage ?? $this->requestStack?->getCurrentRequest()?->getLocale() ?? $this->defaultLanguage);
    $object->createNewTranslateByLanguage();

    return $object;
  }
}
