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

namespace Austral\WebsiteBundle\Tests\Listener;

use Austral\WebsiteBundle\Config\ConfigType;
use Austral\WebsiteBundle\Listener\ConfigVariableResponseListener;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Config;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The variables of the website in the responses of the test application: replaced in the HTML of a page, as typed in
 * the admin (the escaping of a text is checked by ConfigVariableTest); never in a JSON response or a redirection.
 */
#[CoversClass(ConfigVariableResponseListener::class)]
final class ConfigVariableResponseTest extends WebsiteWebTestCase
{
  protected function setUp(): void
  {
    parent::setUp();
    $config = new Config();
    $config->setCurrentLanguage(self::LANGUAGE);
    $config->setKeyname('site')->setName('Site')->setType(ConfigType::Text->value);
    $config->setContentText("contact@austral.dev & Co\nLine 2");
    $this->doctrine()->persist($config);
    $this->doctrine()->flush();
  }

  public function testTheVariablesAreReplacedInThePage(): void
  {
    $page = $this->page('About us', 'about');

    $crawler = $this->client->request('GET', '/'.$this->urlOf($page)->getPath());

    self::assertResponseIsSuccessful();
    $variable = $crawler->filter('[data-variable="site"]');
    self::assertStringStartsWith('contact@austral.dev & Co', trim($variable->text()), 'The text of the variable as it was typed (never encoded twice).');
    self::assertStringEndsWith('Line 2', trim($variable->text()));
    self::assertCount(1, $variable->filter('br'), 'The line breaks of a text variable (nl2br()).');
  }

  public function testAJsonResponseIsNeverChanged(): void
  {
    $this->client->request('GET', '/_json');

    self::assertResponseIsSuccessful();
    self::assertSame(['site' => '%site%'], json_decode((string) $this->client->getResponse()->getContent(), true));
  }

  public function testARedirectionIsNeverChanged(): void
  {
    $this->client->request('GET', '/_go');

    self::assertResponseStatusCodeSame(302);
    self::assertSame('/target?site=%site%', $this->client->getResponse()->headers->get('Location'));
  }
}
