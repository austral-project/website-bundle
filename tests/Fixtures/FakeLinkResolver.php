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

namespace Austral\WebsiteBundle\Tests\Fixtures;

use Austral\Contracts\Link\LinkResolverInterface;
use Austral\Contracts\Link\ResolvedLink;

/**
 * Link resolver of the tests: the URLs by "<class>:<id>"; the links asked are recorded.
 */
final class FakeLinkResolver implements LinkResolverInterface
{
  /**
   * Links asked, "<class>:<id>".
   *
   * @var list<string>
   */
  public array $asked = [];

  /**
   * FakeLinkResolver constructor
   *
   * @param array<string, string> $urls URL by "<class>:<id>"
   */
  public function __construct(private readonly array $urls = [])
  {
  }

  /**
   * {@inheritDoc}
   */
  public function resolve(string $entityClass, string $id): ?ResolvedLink
  {
    $this->asked[] = "{$entityClass}:{$id}";
    $url = $this->urls["{$entityClass}:{$id}"] ?? null;

    return null !== $url ? new ResolvedLink($url) : null;
  }
}
