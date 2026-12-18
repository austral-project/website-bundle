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

namespace Austral\WebsiteBundle\Config;

use Austral\ToolsBundle\AustralTools;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Austral Config Variable Replacer.
 *
 * The final pass on the HTML of a page: %key% is replaced by the value of the variable (ConfigVariable), and
 * %dateNow.year%, %dateNow.month%, %dateNow.day% by the current date; an unknown key is left as it is. As in 3.1,
 * %key_nl2br% gives the value with its line breaks as <br />, and %key_span% the value in
 * <span class='config-element element_<key>'> (key normalized by AustralTools::strip()); both suffixes can be
 * combined (%key_nl2br_span%). One preg_replace_callback() on the content; the variables are computed only when the
 * content has a "%" (a page without variable costs no query). A redirection, a file, a streamed response or a
 * response that is not HTML is never changed; the content is kept as it is when the replacement fails
 * (preg_replace_callback() error, logged).
 *
 * Every variable can be written in any public page by an editor (%key%): a variable must never hold a secret (API
 * key, password, token...) nor a personal data.
 *
 * Replaces ConfigReplaceDom of 3.1: the tags [[...]] and the #INTERNAL_LINK_...# placeholders of the whole HTML are
 * not replaced any more.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ConfigVariableReplacer
{
  /**
   * Formats of the variables of the current date.
   */
  public const array DATE_NOW_FORMATS = [
    'dateNow.year' => 'Y',
    'dateNow.month' => 'm',
    'dateNow.day' => 'd',
  ];

  /**
   * Suffix of a variable wrapped in a span (as 3.1).
   */
  public const string SUFFIX_SPAN = '_span';

  /**
   * Suffix of a variable whose line breaks become <br /> (as 3.1).
   */
  public const string SUFFIX_NL2BR = '_nl2br';

  /**
   * ConfigVariableReplacer constructor
   *
   * @param ConfigVariable       $configVariable
   * @param ClockInterface|null  $clock          The current date, the system clock when null
   * @param LoggerInterface|null $logger
   */
  public function __construct(
    private readonly ConfigVariable $configVariable,
    private readonly ?ClockInterface $clock = null,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * replaceResponse
   * Replaces the variables in the content of an HTML response.
   *
   * @param Response $response
   *
   * @return void
   *
   * @throws \Exception
   */
  public function replaceResponse(Response $response): void
  {
    if ($response instanceof RedirectResponse || $response instanceof BinaryFileResponse || $response instanceof StreamedResponse)
    {
      return;
    }
    $contentType = $response->headers->get('Content-Type');
    if (null !== $contentType && !str_contains(strtolower($contentType), 'html'))
    {
      return;
    }
    $content = $response->getContent();
    if (false === $content || !str_contains($content, '%'))
    {
      return;
    }
    $replaced = $this->replace($content);
    if ($replaced !== $content)
    {
      $response->setContent($replaced);
    }
  }

  /**
   * replace
   * Replaces the variables in a text; the text is returned as it is when the replacement fails (preg_replace_callback()
   * error, logged).
   *
   * @param string $content
   *
   * @return string
   *
   * @throws \Exception
   */
  public function replace(string $content): string
  {
    if (!str_contains($content, '%'))
    {
      return $content;
    }
    $values = null;
    $now = null;

    $replaced = preg_replace_callback(ConfigVariable::VARIABLE_PATTERN, function (array $matches) use (&$values, &$now): string {
      $key = $matches[1];
      if (\array_key_exists($key, self::DATE_NOW_FORMATS))
      {
        $now ??= $this->clock?->now() ?? new \DateTimeImmutable();

        return $now->format(self::DATE_NOW_FORMATS[$key]);
      }
      $values ??= $this->configVariable->getReplacements();

      return $values[$key] ?? $this->formatted($key, $values) ?? $matches[0];
    }, $content);
    if (null === $replaced)
    {
      $this->logger?->error('The variables of the website cannot be replaced in the content: {message}', [
        'message' => preg_last_error_msg(),
      ]);

      return $content;
    }

    return $replaced;
  }

  /**
   * formatted
   * The value of a key with the suffixes of 3.1 (_nl2br, _span, in any order), null when the key has no such suffix
   * or its variable is unknown.
   *
   * @param string                $key
   * @param array<string, string> $values
   *
   * @return string|null
   */
  private function formatted(string $key, array $values): ?string
  {
    $span = false;
    $nl2br = false;
    $variableKey = $key;
    while (true)
    {
      if (str_ends_with($variableKey, self::SUFFIX_SPAN))
      {
        $span = true;
        $variableKey = substr($variableKey, 0, -\strlen(self::SUFFIX_SPAN));
      }
      elseif (str_ends_with($variableKey, self::SUFFIX_NL2BR))
      {
        $nl2br = true;
        $variableKey = substr($variableKey, 0, -\strlen(self::SUFFIX_NL2BR));
      }
      else
      {
        break;
      }
    }
    if ((!$span && !$nl2br) || !\array_key_exists($variableKey, $values))
    {
      return null;
    }
    // The texts of ConfigVariable already have their <br /> (nl2br): %key_nl2br% never adds a second one
    $value = $nl2br && !str_contains($values[$variableKey], '<br') ? nl2br($values[$variableKey]) : $values[$variableKey];

    return $span ? \sprintf("<span class='config-element element_%s'>%s</span>", AustralTools::strip($variableKey), $value) : $value;
  }
}
