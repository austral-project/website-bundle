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

namespace Austral\WebsiteBundle\Listener;

use Austral\EntityBundle\Event\EntityManagerEvent;
use Austral\WebsiteBundle\Config\ConfigKeynames;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigInterface;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigTranslateInterface;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigValueByDomainInterface;
use Doctrine\Common\Collections\ArrayCollection;

/**
 * Austral Config Duplicate Listener.
 *
 * Listener of austral.entity_manager.duplicate:
 * - the copy of a variable gets a free key: "<key>-2", "<key>-3"... (ConfigKeynames), and is not exposed: its value
 *   will be another one, to expose explicitly;
 * - the copy of the translation of a variable (a variable copied, or a translation created in the admin) gets a copy of
 *   its values by domain. They are duplicated by the same entity manager, with their own event: their images and files
 *   are copied by entity-file-bundle. They are saved with the translation.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ConfigDuplicateListener
{
  /**
   * ConfigDuplicateListener constructor
   *
   * @param ConfigKeynames $configKeynames
   */
  public function __construct(private readonly ConfigKeynames $configKeynames)
  {
  }

  /**
   * duplicate
   *
   * @param EntityManagerEvent<object> $event
   *
   * @return void
   */
  public function duplicate(EntityManagerEvent $event): void
  {
    $copy = $event->getObject();
    $source = $event->getSourceObject();
    if ($copy instanceof ConfigInterface && $source instanceof ConfigInterface)
    {
      $copy->setIsExposed(false);
      $keyname = $source->getKeyname();
      if (null !== $keyname && '' !== $keyname)
      {
        $copy->setKeyname($this->configKeynames->unique($keyname));
      }
    }
    if ($copy instanceof ConfigTranslateInterface && $source instanceof ConfigTranslateInterface)
    {
      // The clone has the collection of its source
      $copy->setValuesByDomain(new ArrayCollection());
      foreach ($source->getValuesByDomain() as $sourceValue)
      {
        $value = $event->getEntityManager()->duplicate($sourceValue);
        if ($value instanceof ConfigValueByDomainInterface)
        {
          $copy->addValueByDomain($value);
        }
      }
    }
  }
}
