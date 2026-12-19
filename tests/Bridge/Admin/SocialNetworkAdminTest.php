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

namespace Austral\WebsiteBundle\Tests\Bridge\Admin;

use Austral\DomainBundle\Services\DomainsManagement;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\WebsiteBundle\Bridge\Admin\SocialNetworkAdmin;
use Austral\WebsiteBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\SocialNetwork;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\SocialNetworkTranslate;
use Austral\WebsiteBundle\Tests\Fixtures\WebsiteWebTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The module "config/social_network" in the test application, as root, without graphic-items-bundle (the kernel of
 * the tests does not enable it): the list of the social networks of the master domain, the form (no picto of
 * graphic-items), a new social network saved with its URL and its key, a URL that is not http(s) refused.
 */
#[CoversClass(SocialNetworkAdmin::class)]
final class SocialNetworkAdminTest extends WebsiteWebTestCase
{
  /**
   * URL of the module (route "social-network" of social-network-bundle 3.1, child of "config").
   */
  private const string MODULE = '/austral-admin/config/social-network';

  /**
   * URL of the social networks of the master domain: SocialNetwork has #[DomainFilter(autoDomainId: true)], so the
   * module has one variant by domain, here the virtual master domain "master".
   */
  private const string SOCIAL_NETWORKS = self::MODULE.'/'.DomainsManagement::DOMAIN_ID_MASTER;

  protected static bool $withAdmin = true;

  protected function setUp(): void
  {
    parent::setUp();
    $user = new User();
    $user->setUsername('root')->setEmail('root@austral.dev')->setIsActive(true)->setTypeUser(UserInterface::USER_TYPE_ROOT)->setLanguage('en');
    $user->setPassword('secret');
    $this->doctrine()->persist($user);
    $this->doctrine()->flush();
    $this->client->loginUser($user, 'austral_admin');
  }

  public function testTheListOfTheSocialNetworksOfTheDomain(): void
  {
    $this->socialNetwork('Facebook', ['en' => 'https://www.facebook.com/austral'], ['domainId' => DomainsManagement::DOMAIN_ID_MASTER]);
    $this->socialNetwork('Hidden network', ['en' => 'https://www.hidden.test'], ['domainId' => DomainsManagement::DOMAIN_ID_MASTER, 'isActive' => false]);
    $this->socialNetwork('Elsewhere', ['en' => 'https://www.elsewhere.test'], ['domainId' => 'other-domain']);

    $this->client->request('GET', self::MODULE);
    self::assertResponseRedirects(self::SOCIAL_NETWORKS, null, 'The module opens the variant of the master domain.');

    $crawler = $this->client->request('GET', self::SOCIAL_NETWORKS);
    self::assertResponseIsSuccessful();
    $text = $crawler->filter('body')->text();
    self::assertStringContainsString('Facebook', $text);
    self::assertStringContainsString('Hidden network', $text, 'The inactive social networks are listed too.');
    self::assertStringNotContainsString('Elsewhere', $text, 'Not the social networks of another domain.');
  }

  /**
   * The form of a new social network: its name, its URL, its uploaded picto (its alternative text and the name of its
   * file in the modal of the upload), whether it is shown and, for a root, its key; without graphic-items-bundle, no
   * picto of the library.
   */
  public function testTheFormOfASocialNetwork(): void
  {
    $crawler = $this->client->request('GET', self::SOCIAL_NETWORKS.'/new');

    self::assertResponseIsSuccessful();
    foreach (['name', 'url', 'picto', 'pictoAlt', 'pictoReelname', 'isActive', 'keyname'] as $field)
    {
      self::assertGreaterThan(0, $crawler->filter('[name$="['.$field.']"]')->count(), $field);
    }
    // The alternative text and the name of the file: in the modal of the upload field (entity-file-bundle and
    // design-bundle), once
    foreach (['pictoAlt', 'pictoReelname'] as $field)
    {
      self::assertCount(1, $crawler->filter('[name$="['.$field.']"]'), $field);
      self::assertCount(1, $crawler->filter('[id$="_picto-upload-modal"] .file-upload-modal-fields [name$="['.$field.']"]'), $field.' in the modal of the upload.');
    }
    self::assertCount(0, $crawler->filter('[name$="[graphicItemIcon]"]'), 'Without graphic-items-bundle.');
  }

  /**
   * A new social network is saved in the domain of the variant, with its URL in the current language; without key,
   * its name is its key.
   */
  public function testANewSocialNetworkIsSaved(): void
  {
    $this->submitNew('My Network', 'https://www.network.test/austral');

    self::assertTrue($this->client->getResponse()->isRedirection(), 'Saved.');
    $this->doctrine()->clear();
    $socialNetworks = $this->doctrine()->getRepository(SocialNetwork::class)->findAll();
    self::assertCount(1, $socialNetworks);
    $socialNetwork = $socialNetworks[0];
    self::assertInstanceOf(SocialNetwork::class, $socialNetwork);
    self::assertSame('My Network', $socialNetwork->getName());
    self::assertSame($socialNetwork->keynameGenerator('My Network'), $socialNetwork->getKeyname(), 'The name as key.');
    self::assertSame(DomainsManagement::DOMAIN_ID_MASTER, $socialNetwork->getDomainId());
    $translate = $socialNetwork->getTranslateByLanguage(self::LANGUAGE);
    self::assertInstanceOf(SocialNetworkTranslate::class, $translate);
    self::assertSame('https://www.network.test/austral', $translate->getUrl());
  }

  /**
   * A URL that is not http(s) is refused: nothing is saved.
   */
  public function testAUrlThatIsNotHttpIsRefused(): void
  {
    $this->submitNew('Script', 'javascript:alert(1)');

    self::assertFalse($this->client->getResponse()->isRedirection(), 'The form is shown again with its error.');
    $this->doctrine()->clear();
    self::assertSame([], $this->doctrine()->getRepository(SocialNetwork::class)->findAll());
  }

  /**
   * submitNew
   * Sends the form of a new social network with its name and its URL, without key.
   *
   * @param string $name
   * @param string $url
   *
   * @return void
   */
  private function submitNew(string $name, string $url): void
  {
    $crawler = $this->client->request('GET', self::SOCIAL_NETWORKS.'/new');
    self::assertResponseIsSuccessful();
    $nameField = $this->field($crawler, 'name');
    $form = $nameField->closest('form')?->form();
    self::assertNotNull($form);
    $form->disableValidation();
    $form->setValues([
      (string) $nameField->attr('name') => $name,
      (string) $this->field($crawler, 'url')->attr('name') => $url,
      (string) $this->field($crawler, 'keyname')->attr('name') => '',
    ]);

    $this->client->submit($form);
  }

  /**
   * field
   * The field of the form whose name ends with "[<name>]".
   *
   * @param Crawler $crawler
   * @param string  $name
   *
   * @return Crawler
   */
  private function field(Crawler $crawler, string $name): Crawler
  {
    $field = $crawler->filter('input[name$="['.$name.']"], textarea[name$="['.$name.']"]');
    self::assertCount(1, $field, $name);

    return $field;
  }
}
