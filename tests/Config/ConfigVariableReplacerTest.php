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

namespace Austral\WebsiteBundle\Tests\Config;

use Austral\HttpBundle\Event\HttpEvent;
use Austral\WebsiteBundle\Config\ConfigVariable;
use Austral\WebsiteBundle\Config\ConfigVariableReplacer;
use Austral\WebsiteBundle\Event\WebsiteHttpEvent;
use Austral\WebsiteBundle\Listener\ConfigVariableResponseListener;
use Austral\WebsiteBundle\Tests\Fixtures\FrozenClock;
use Austral\WebsiteBundle\Tests\Fixtures\MemoryLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\MockObject\Rule\InvocationOrder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The final pass on the HTML of a page of the website: %key% replaced by the value of the variable, %dateNow.*% by the
 * current date, the suffixes _span and _nl2br of 3.1; nothing is read for a response without "%", a response that is
 * not HTML or a redirection.
 */
#[CoversClass(ConfigVariableReplacer::class)]
#[CoversClass(ConfigVariableResponseListener::class)]
final class ConfigVariableReplacerTest extends TestCase
{
  /**
   * Values of the variables of the tests.
   */
  private const array REPLACEMENTS = [
    'site' => 'Austral',
    'phone' => '01 02 03 04 05',
    'contact.text' => 'Contact',
    'address' => "1 Main Street\nNantes",
    'promo' => 'Value of promo',
    'promo_span' => 'Value of promo_span',
  ];

  public function testTheVariablesAreReplaced(): void
  {
    $replacer = $this->replacer(self::once());

    self::assertSame('Austral - 01 02 03 04 05 - Contact', $replacer->replace('%site% - %phone% - %contact.text%'));
  }

  public function testAnUnknownKeyIsLeftAsItIs(): void
  {
    $replacer = $this->replacer(self::once());

    self::assertSame('100% of %unknown% for Austral, 50 %', $replacer->replace('100% of %unknown% for %site%, 50 %'));
  }

  /**
   * %key_span%: the value in a span whose class holds the key normalized by AustralTools::strip() (as 3.1).
   */
  public function testTheSuffixSpan(): void
  {
    $replacer = $this->replacer(self::once());

    self::assertSame(
      "<span class='config-element element_site'>Austral</span> - <span class='config-element element_contact-text'>Contact</span>",
      $replacer->replace('%site_span% - %contact.text_span%'),
    );
  }

  /**
   * %key_nl2br%: the line breaks of the value become <br /> (as 3.1).
   */
  public function testTheSuffixNl2br(): void
  {
    $replacer = $this->replacer(self::once());

    self::assertSame("1 Main Street<br />\nNantes", $replacer->replace('%address_nl2br%'));
  }

  /**
   * Both suffixes together, in any order: the value with its <br /> in the span.
   */
  public function testTheSuffixesNl2brAndSpanTogether(): void
  {
    // Two calls of replace(): the variables are read by each one (ConfigVariable keeps them in memory)
    $replacer = $this->replacer(self::exactly(2));
    $expected = "<span class='config-element element_address'>1 Main Street<br />\nNantes</span>";

    self::assertSame($expected, $replacer->replace('%address_nl2br_span%'));
    self::assertSame($expected, $replacer->replace('%address_span_nl2br%'));
  }

  /**
   * A variable whose key ends with a suffix wins over the suffix of a shorter key.
   */
  public function testTheExactKeyWinsOverASuffix(): void
  {
    $replacer = $this->replacer(self::once());

    self::assertSame('Value of promo_span', $replacer->replace('%promo_span%'));
  }

  /**
   * A suffix on an unknown key, or an unknown suffix on a known key, is left as it is.
   */
  public function testASuffixOfAnUnknownKeyIsLeftAsItIs(): void
  {
    $replacer = $this->replacer(self::once());

    self::assertSame(
      '%unknown_span% %unknown_nl2br% %unknown_nl2br_span% %site_bold% %_span%',
      $replacer->replace('%unknown_span% %unknown_nl2br% %unknown_nl2br_span% %site_bold% %_span%'),
    );
  }

  /**
   * %dateNow.year%, %dateNow.month% and %dateNow.day%: the date of the clock, without reading the variables.
   */
  public function testTheCurrentDate(): void
  {
    $replacer = $this->replacer(self::never(), new FrozenClock(new \DateTimeImmutable('2026-03-05 10:00:00')));

    self::assertSame('© 2026 - 05/03/2026', $replacer->replace('© %dateNow.year% - %dateNow.day%/%dateNow.month%/%dateNow.year%'));
  }

  public function testATextWithoutPercentReadsNothing(): void
  {
    $replacer = $this->replacer(self::never());

    self::assertSame('<p>No variable</p>', $replacer->replace('<p>No variable</p>'));
  }

  /**
   * A failure of PCRE (here the backtrack limit, forced to 1): the content is given back as it is and the failure is
   * logged; without logger, the content is given back too. Invalid UTF-8 does not fail: the pattern has no "u"
   * modifier. In a process of its own: PHP keeps the compiled patterns (with JIT, which ignores the backtrack limit).
   */
  #[RunInSeparateProcess]
  public function testAFailureOfPcreGivesBackTheContent(): void
  {
    $logger = new MemoryLogger();
    $configVariable = $this->createStub(ConfigVariable::class);
    $configVariable->method('getReplacements')->willReturn(self::REPLACEMENTS);
    $replacer = new ConfigVariableReplacer($configVariable, null, $logger);
    $withoutLogger = new ConfigVariableReplacer($configVariable);

    [$replaced, $replacedWithoutLogger] = self::withBacktrackLimitOne(static fn (): array => [
      $replacer->replace('<p>%site%</p>'),
      $withoutLogger->replace('<p>%site%</p>'),
    ]);

    self::assertSame('<p>%site%</p>', $replaced);
    self::assertSame('<p>%site%</p>', $replacedWithoutLogger);
    self::assertCount(1, $logger->messages('error', 'The variables of the website cannot be replaced in the content'));
    self::assertSame("<p>Austral \xC3(</p>", $replacer->replace("<p>%site% \xC3(</p>"), 'Invalid UTF-8 is replaced as any text.');
  }

  /**
   * withBacktrackLimitOne
   * Runs a callable with the backtrack limit of PCRE at 1 (and without JIT), restored after. Only effective for a
   * pattern not compiled before in the process (RunInSeparateProcess).
   *
   * @template R
   *
   * @param \Closure(): R $callable
   *
   * @return R
   */
  public static function withBacktrackLimitOne(\Closure $callable): mixed
  {
    $backtrackLimit = \ini_get('pcre.backtrack_limit');
    $jit = \ini_get('pcre.jit');
    ini_set('pcre.jit', '0');
    ini_set('pcre.backtrack_limit', '1');
    try
    {
      return $callable();
    }
    finally
    {
      ini_set('pcre.backtrack_limit', false !== $backtrackLimit ? $backtrackLimit : '1000000');
      ini_set('pcre.jit', false !== $jit ? $jit : '1');
    }
  }

  /**
   * @return iterable<string, array{string|null}>
   */
  public static function htmlContentTypes(): iterable
  {
    yield 'no content type' => [null];
    yield 'text/html' => ['text/html; charset=UTF-8'];
    yield 'application/xhtml+xml' => ['application/xhtml+xml'];
  }

  #[DataProvider('htmlContentTypes')]
  public function testAnHtmlResponse(?string $contentType): void
  {
    $response = new Response('<p data-site="%site%">%site%</p>');
    if (null !== $contentType)
    {
      $response->headers->set('Content-Type', $contentType);
    }

    $this->replacer(self::once())->replaceResponse($response);

    self::assertSame('<p data-site="Austral">Austral</p>', $response->getContent());
  }

  /**
   * @return iterable<string, array{Response}>
   */
  public static function responsesNeverChanged(): iterable
  {
    yield 'JSON' => [new JsonResponse(['site' => '%site%'])];
    $text = new Response('%site%');
    $text->headers->set('Content-Type', 'text/plain');
    yield 'text' => [$text];
    yield 'redirection' => [new RedirectResponse('/target?site=%site%')];
    yield 'streamed' => [new StreamedResponse(static function (): void {
      echo '%site%';
    })];
    yield 'HTML without variable' => [new Response('<p>No variable</p>')];
  }

  #[DataProvider('responsesNeverChanged')]
  public function testTheResponsesNeverChanged(Response $response): void
  {
    $content = $response->getContent();
    $location = $response->headers->get('Location');

    $this->replacer(self::never())->replaceResponse($response);

    self::assertSame($content, $response->getContent());
    self::assertSame($location, $response->headers->get('Location'));
  }

  /**
   * The listener of austral.event.http.website.response replaces the variables in the response of the main request of
   * the website only.
   */
  public function testTheListenerReplacesTheMainResponseOfTheWebsite(): void
  {
    $response = new Response('%site%');
    $listener = new ConfigVariableResponseListener($this->replacer(self::once()));

    $listener->onResponse($this->httpEvent(new WebsiteHttpEvent(), $response));

    self::assertSame('Austral', $response->getContent());
  }

  public function testTheListenerIgnoresASubRequest(): void
  {
    $response = new Response('%site%');
    $listener = new ConfigVariableResponseListener($this->replacer(self::never()));

    $listener->onResponse($this->httpEvent(new WebsiteHttpEvent(), $response, HttpKernelInterface::SUB_REQUEST));

    self::assertSame('%site%', $response->getContent());
  }

  public function testTheListenerIgnoresTheOtherHttpEvents(): void
  {
    $response = new Response('%site%');
    $listener = new ConfigVariableResponseListener($this->replacer(self::never()));
    $httpEvent = new class extends HttpEvent {
    };

    $listener->onResponse($this->httpEvent($httpEvent, $response));

    self::assertSame('%site%', $response->getContent());
  }

  /**
   * replacer
   * The replacer on the variables REPLACEMENTS, read the number of times expected.
   *
   * @param InvocationOrder  $readCount
   * @param FrozenClock|null $clock
   *
   * @return ConfigVariableReplacer
   */
  private function replacer(InvocationOrder $readCount, ?FrozenClock $clock = null): ConfigVariableReplacer
  {
    $configVariable = $this->createMock(ConfigVariable::class);
    $configVariable->expects($readCount)->method('getReplacements')->willReturn(self::REPLACEMENTS);

    return new ConfigVariableReplacer($configVariable, $clock);
  }

  /**
   * httpEvent
   *
   * @param HttpEvent<object> $httpEvent
   * @param Response          $response
   * @param int               $requestType
   *
   * @return HttpEvent<object>
   */
  private function httpEvent(HttpEvent $httpEvent, Response $response, int $requestType = HttpKernelInterface::MAIN_REQUEST): HttpEvent
  {
    $httpEvent->setKernelEvent(new ResponseEvent($this->createStub(HttpKernelInterface::class), Request::create('/'), $requestType, $response));

    return $httpEvent;
  }
}
