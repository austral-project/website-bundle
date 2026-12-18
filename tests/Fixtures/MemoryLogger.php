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

use Psr\Log\AbstractLogger;

/**
 * Logger of the test application: the records are kept (the logs of the website are read by the tests), the critical
 * ones are written on the error output (the exception behind an unexpected 500).
 */
final class MemoryLogger extends AbstractLogger
{
  /**
   * @var list<array{level: string, message: string, context: array<mixed>}>
   */
  public array $records = [];

  /**
   * {@inheritDoc}
   *
   * @param array<mixed> $context
   */
  public function log($level, \Stringable|string $message, array $context = []): void
  {
    $level = \is_scalar($level) ? (string) $level : 'unknown';
    $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
    if ('critical' === $level && \defined('STDERR'))
    {
      fwrite(\STDERR, (string) $message.\PHP_EOL);
    }
  }

  /**
   * messages
   * The messages of a level starting with a text.
   *
   * @param string $level
   * @param string $prefix
   *
   * @return list<string>
   */
  public function messages(string $level, string $prefix = ''): array
  {
    $messages = [];
    foreach ($this->records as $record)
    {
      if ($level === $record['level'] && str_starts_with($record['message'], $prefix))
      {
        $messages[] = $record['message'];
      }
    }

    return $messages;
  }
}
