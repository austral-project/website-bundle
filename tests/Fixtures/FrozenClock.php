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

use Psr\Clock\ClockInterface;

/**
 * Clock stopped at a given time.
 */
final class FrozenClock implements ClockInterface
{
  /**
   * FrozenClock constructor
   *
   * @param \DateTimeImmutable $now
   */
  public function __construct(private readonly \DateTimeImmutable $now)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function now(): \DateTimeImmutable
  {
    return $this->now;
  }
}
