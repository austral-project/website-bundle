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

namespace Austral\WebsiteBundle\Exception;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Page Has Children Exception.
 *
 * Thrown when a page that still has sub-pages is deleted: its sub-pages are moved or deleted first. Its message is
 * translatable (domain austral) for the admin, with the name of the page and the number of its sub-pages.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PageHasChildrenException extends \DomainException implements TranslatableInterface
{
  /**
   * Translation key of the message.
   */
  public const string MESSAGE_KEY = 'errors.page_has_children';

  /**
   * PageHasChildrenException constructor
   *
   * @param string $pageName name or keyname of the page
   * @param int    $count    number of its sub-pages
   */
  public function __construct(
    private readonly string $pageName,
    private readonly int $count,
  ) {
    parent::__construct(\sprintf('The page "%s" cannot be deleted: it has %d sub-page(s). Move or delete its sub-pages first.', $pageName, $count));
  }

  /**
   * getPageName
   * Name or keyname of the page.
   *
   * @return string
   */
  public function getPageName(): string
  {
    return $this->pageName;
  }

  /**
   * getCount
   * Number of its sub-pages.
   *
   * @return int
   */
  public function getCount(): int
  {
    return $this->count;
  }

  /**
   * {@inheritDoc}
   */
  public function trans(TranslatorInterface $translator, ?string $locale = null): string
  {
    return $translator->trans(self::MESSAGE_KEY, ['%name%' => $this->pageName], 'austral', $locale);
  }
}
