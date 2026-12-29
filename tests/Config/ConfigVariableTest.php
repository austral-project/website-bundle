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

use Austral\Contracts\File\FileInterface;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\EntityFileBundle\File\Link\Generator;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\WebsiteBundle\Config\ConfigType;
use Austral\WebsiteBundle\Config\ConfigVariable;
use Austral\WebsiteBundle\EntityManager\ConfigEntityManager;
use Austral\WebsiteBundle\Event\ConfigVariableFunctionEvent;
use Austral\WebsiteBundle\Repository\ConfigRepository;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Config;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\ConfigTranslate;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\ConfigValueByDomain;
use Austral\WebsiteBundle\Tests\Fixtures\Entity\Domain;
use Austral\WebsiteBundle\Tests\Fixtures\FakeLinkResolver;
use Austral\WebsiteBundle\Tests\Fixtures\MemoryLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The variables of the website for the request: every type of Config, the values of the domain (withDomain), the
 * texts (the text of a Config kept as cleaned when written, the other texts escaped), the internal links, the
 * functions, the added variables; one query, at the first use.
 */
#[CoversClass(ConfigVariable::class)]
#[CoversClass(ConfigType::class)]
#[CoversClass(ConfigVariableFunctionEvent::class)]
final class ConfigVariableTest extends TestCase
{
  /**
   * Id of the current domain.
   */
  private const string DOMAIN = 'domain-1';

  /**
   * Language of the URL context.
   */
  private const string LANGUAGE = 'en';

  /**
   * Dispatcher of the events of the variables (functions).
   *
   * @var EventDispatcher
   */
  private EventDispatcher $dispatcher;

  protected function setUp(): void
  {
    $this->dispatcher = new EventDispatcher();
  }

  /**
   * The text of a Config is already cleaned when it is written (#[AustralEntitySanitize('html')]): it is not escaped
   * again (no double encoding), only its line breaks become <br />.
   */
  public function testTheTextOfAConfigIsNotEscapedAgainOnlyItsLineBreaksBecomeBr(): void
  {
    $config = $this->config('phone', ConfigType::Text);
    $config->setContentText("<script>alert('x')</script>\nLine 2 & more");

    $variables = $this->configVariable([$config])->getAllVariables();

    self::assertSame("<script>alert('x')</script><br />\nLine 2 & more", $variables['phone']['value']);
    self::assertSame(ConfigType::VALUE_TEXT, $variables['phone']['type']);
    self::assertSame('Phone', $variables['phone']['label']);
    self::assertSame($config, $variables['phone']['object']);
  }

  public function testACheckbox(): void
  {
    $checked = $this->config('maintenance', ConfigType::Checkbox);
    $checked->setContentBoolean(true);
    $unchecked = $this->config('banner', ConfigType::Checkbox);

    $configVariable = $this->configVariable([$checked, $unchecked]);

    self::assertTrue($configVariable->getValueVariableByKey('maintenance'));
    self::assertFalse($configVariable->getValueVariableByKey('banner'));
    self::assertSame('1', $configVariable->getReplacements()['maintenance']);
    self::assertSame('', $configVariable->getReplacements()['banner']);
  }

  /**
   * An image or a file is the URL of its file, read through the Config (its translation in the language of the URL).
   */
  public function testAnImageAndAFile(): void
  {
    $image = $this->config('logo', ConfigType::Image);
    $image->setImage('logo.png');
    $file = $this->config('brochure', ConfigType::File);
    $file->setFile('brochure.pdf');

    $configVariable = $this->configVariable([$image, $file]);

    self::assertSame('/image/logo/image', $configVariable->getValueVariableByKey('logo'));
    self::assertSame(ConfigType::VALUE_IMAGE, $configVariable->getVariableByKey('logo')['type']);
    self::assertSame('/download/brochure/file', $configVariable->getValueVariableByKey('brochure'));
  }

  /**
   * A type with several values gives a variable by value: %key.text%, %key.image%...
   */
  public function testTheTypesWithSeveralValues(): void
  {
    $imageText = $this->config('partner', ConfigType::ImageText);
    $imageText->setContentText('Partner');
    $imageText->setImage('partner.png');
    $fileText = $this->config('terms', ConfigType::FileText);
    $fileText->setContentText('Terms');
    $fileText->setFile('terms.pdf');
    $all = $this->config('contact', ConfigType::All);
    $all->setContentText('Contact');
    $all->setContentBoolean(true);
    $all->setInternalLink('App\Entity\Page:contact');

    $variables = $this->configVariable([$imageText, $fileText, $all])->getAllVariables();

    self::assertSame('Partner', $variables['partner.text']['value']);
    self::assertSame('/image/partner/image', $variables['partner.image']['value']);
    self::assertSame('Partner - Image', $variables['partner.image']['label']);
    self::assertSame('Terms', $variables['terms.text']['value']);
    self::assertSame('/download/terms/file', $variables['terms.file']['value']);
    self::assertSame('Contact', $variables['contact.text']['value']);
    self::assertTrue($variables['contact.boolean']['value']);
    self::assertSame('/image/contact/image', $variables['contact.image']['value']);
    self::assertSame('/download/contact/file', $variables['contact.file']['value']);
    self::assertSame('/contact-us', $variables['contact.internal-link']['value']);
    self::assertArrayNotHasKey('partner', $variables);
  }

  /**
   * An internal link is the URL of the object (LinkResolverInterface of seo-bundle), "::" and "_" separators of 3.1
   * included, or the URL of a route without parameter (ROUTE_<route>).
   */
  public function testAnInternalLink(): void
  {
    $configs = [];
    foreach (['link-1' => 'App\Entity\Page:contact', 'link-2' => 'App\Entity\Page::contact', 'link-3' => 'ROUTE_contact_form', 'link-4' => 'ROUTE_unknown', 'link-5' => 'App\Entity\Page:unpublished', 'link-6' => 'nothing'] as $keyname => $link)
    {
      $configs[$keyname] = $this->config($keyname, ConfigType::InternalLink);
      $configs[$keyname]->setInternalLink($link);
    }
    $linkResolver = new FakeLinkResolver(['App\Entity\Page:contact' => '/contact-us']);

    $configVariable = $this->configVariable(array_values($configs), $linkResolver);

    self::assertSame('/contact-us', $configVariable->getValueVariableByKey('link-1'));
    self::assertSame('/contact-us', $configVariable->getValueVariableByKey('link-2'));
    self::assertSame('/contact', $configVariable->getValueVariableByKey('link-3'));
    self::assertNull($configVariable->getValueVariableByKey('link-4'), 'An unknown route.');
    self::assertNull($configVariable->getValueVariableByKey('link-5'), 'An object without published URL.');
    self::assertNull($configVariable->getValueVariableByKey('link-6'));
    self::assertSame(['App\Entity\Page:contact', 'App\Entity\Page:contact', 'App\Entity\Page:unpublished'], $linkResolver->asked);
  }

  /**
   * The value of a function is given by the listener of "austral.event.config.variable.function.<function name>", as
   * it is (HTML allowed).
   */
  public function testAFunction(): void
  {
    $config = $this->config('opening', ConfigType::FunctionName);
    $config->setFunctionName('openingHours');
    $this->dispatcher->addListener(ConfigVariableFunctionEvent::EVENT_AUSTRAL_CONFIG_VARIABLE_FUNCTION_BASE.'.openingHours', static function (ConfigVariableFunctionEvent $event): void {
      $event->setValue('<strong>9h - 18h</strong> '.$event->getConfig()->getKeyname());
    });
    $withoutListener = $this->config('other', ConfigType::FunctionName);
    $withoutListener->setFunctionName('withoutListener');

    $configVariable = $this->configVariable([$config, $withoutListener]);

    self::assertSame('<strong>9h - 18h</strong> opening', $configVariable->getValueVariableByKey('opening'));
    self::assertNull($configVariable->getValueVariableByKey('other'));
  }

  /**
   * withDomain: the values of the current domain, not the ones of the translation.
   */
  public function testTheValuesOfTheCurrentDomain(): void
  {
    $config = $this->config('phone', ConfigType::ImageText, true);
    $config->setContentText('Value of the translation');
    $this->valueByDomain($config, 'other-domain', 'Value of another domain');
    $value = $this->valueByDomain($config, self::DOMAIN, 'Value of the domain');
    $value->setImage('domain.png');
    $empty = $this->config('fax', ConfigType::Text, true);
    $empty->setContentText('Value of the translation');

    $variables = $this->configVariable([$config, $empty])->getAllVariables();

    self::assertSame('Value of the domain', $variables['phone.text']['value']);
    self::assertSame('/image/value-by-domain/image', $variables['phone.image']['value'], 'The file of the value of the domain.');
    self::assertSame($value, $variables['phone.text']['object']);
    self::assertSame('', $variables['fax']['value'], 'No value for the domain: empty.');
  }

  /**
   * A language domain: a value left empty (or without entry) is the one of its site, in the language of the URL; a
   * checkbox saved for the domain keeps its value.
   */
  public function testALanguageDomainGetsTheValuesOfItsSite(): void
  {
    $own = $this->config('own', ConfigType::Text, true);
    $this->valueByDomain($own, 'site', 'Text of the site');
    $this->valueByDomain($own, self::DOMAIN, 'Text of the language');
    $all = $this->config('all', ConfigType::All, true);
    $site = $this->valueByDomain($all, 'site', 'Text of the site');
    $site->setContentBoolean(true)->setImage('site.png')->setFile('site.pdf')->setInternalLink('App\Entity\Page:contact');
    $empty = $this->valueByDomain($all, self::DOMAIN, '');
    $empty->setFile('language.pdf');
    $missing = $this->config('missing', ConfigType::Text, true);
    $this->valueByDomain($missing, 'site', 'Text of the site');
    $checkbox = $this->config('checkbox', ConfigType::Checkbox, true);
    $this->valueByDomain($checkbox, 'site', '')->setContentBoolean(true);
    $common = $this->config('common', ConfigType::Text, true);
    $common->setContentText('Value of the translation');

    $variables = $this->configVariable([$own, $all, $missing, $checkbox, $common], null, $this->languageDomain())->getAllVariables();

    self::assertSame('Text of the language', $variables['own']['value']);
    self::assertSame('Text of the site', $variables['all.text']['value']);
    self::assertSame($site, $variables['all.text']['object']);
    self::assertSame('/image/value-by-domain/image', $variables['all.image']['value']);
    self::assertSame($site, $variables['all.image']['object']);
    self::assertSame($empty, $variables['all.file']['object'], 'Its own file.');
    self::assertSame('/contact-us', $variables['all.internal-link']['value']);
    self::assertFalse($variables['all.boolean']['value'], 'Not checked for the domain.');
    self::assertSame('Text of the site', $variables['missing']['value']);
    self::assertTrue($variables['checkbox']['value'], 'No entry for the domain.');
    self::assertSame('', $variables['common']['value'], 'Never the common value.');
  }

  /**
   * Another site (its own master) does not get the values of a site.
   */
  public function testAnotherSiteDoesNotGetTheValuesOfASite(): void
  {
    $domain = $this->languageDomain()->setIsTranslate(false);
    $config = $this->config('phone', ConfigType::Text, true);
    $this->valueByDomain($config, 'site', 'Text of the site');

    self::assertSame('', $this->configVariable([$config], null, $domain)->getValueVariableByKey('phone'));
  }

  /**
   * Without domain in the database, domain-bundle gives a virtual domain named "master": the host of the request.
   */
  public function testTheNameOfAVirtualDomainIsTheHost(): void
  {
    $domain = new Domain();
    $domain->setId('master');
    $domain->setName('master')->setIsVirtual(true);

    self::assertSame('www.example.com', $this->configVariable([], null, $domain)->getValueVariableByKey(ConfigVariable::VARIABLE_DOMAIN_NAME));
  }

  /**
   * The name of the domain was not cleaned when it was written: it is escaped.
   */
  public function testTheNameOfTheDomainIsEscaped(): void
  {
    self::assertSame('Site &lt;One&gt;', $this->configVariable([])->getValueVariableByKey(ConfigVariable::VARIABLE_DOMAIN_NAME));
  }

  public function testAConfigWithoutKeyOrWithAnUnknownTypeIsIgnored(): void
  {
    $unknown = $this->config('unknown', ConfigType::Text);
    $unknown->setType('tracking');
    $withoutKey = $this->config('without-key', ConfigType::Text);
    $withoutKey->setKeyname(null);

    $variables = $this->configVariable([$unknown, $withoutKey])->getAllVariables();

    self::assertSame([ConfigVariable::VARIABLE_DOMAIN_NAME], array_keys($variables));
  }

  /**
   * The variables are read at the first use, in one query, and kept until reset() (kernel.reset).
   */
  public function testTheVariablesAreReadOnceUntilTheReset(): void
  {
    $config = $this->config('phone', ConfigType::Text);
    $config->setContentText('01 02 03 04 05');
    $repository = $this->createMock(ConfigRepository::class);
    $repository->expects(self::exactly(2))->method('selectAllWithValues')->willReturn([$config]);
    $configVariable = $this->configVariableWith($repository);

    $configVariable->getAllVariables();
    $configVariable->getValueVariableByKey('phone');
    $configVariable->getVariableByKey('phone');
    self::assertSame('01 02 03 04 05', $configVariable->getReplacements()['phone']);

    $configVariable->reset();
    self::assertSame('01 02 03 04 05', $configVariable->getReplacements()['phone']);
  }

  public function testNothingIsReadWhenTheServiceIsCreated(): void
  {
    $repository = $this->createMock(ConfigRepository::class);
    $repository->expects(self::never())->method('selectAllWithValues');

    $configVariable = $this->configVariableWith($repository);
    $configVariable->addTextVariable('added', 'Value');

    self::assertInstanceOf(ConfigVariable::class, $configVariable);
  }

  /**
   * A text variable added by the application (escaped), before or after the first use; a Config of the same key wins.
   */
  public function testAddTextVariable(): void
  {
    $config = $this->config('phone', ConfigType::Text);
    $config->setContentText('Value of the Config');
    $configVariable = $this->configVariable([$config]);

    $configVariable->addTextVariable('before', '<b>Before</b>');
    $configVariable->addTextVariable('phone', 'Added');
    self::assertSame('&lt;b&gt;Before&lt;/b&gt;', $configVariable->getValueVariableByKey('before'));
    self::assertSame('Value of the Config', $configVariable->getValueVariableByKey('phone'));
    self::assertNull($configVariable->getVariableByKey('before')['object']);

    self::assertArrayNotHasKey('after', $configVariable->getReplacements());
    $configVariable->addTextVariable('after', "After\nthe first use");
    $configVariable->addTextVariable('phone', 'Added again');
    self::assertSame("After<br />\nthe first use", $configVariable->getReplacements()['after']);
    self::assertSame('Value of the Config', $configVariable->getReplacements()['phone']);

    $configVariable->reset();
    self::assertArrayNotHasKey('before', $configVariable->getAllVariables(), 'The added variables are forgotten by reset().');
  }

  /**
   * A variable is exposed outside the pages (the API of api-bundle) only when it says so; the name of the domain always.
   */
  public function testTheVariablesExposed(): void
  {
    $phone = $this->config('phone', ConfigType::Text);
    $phone->setIsExposed(true);
    $key = $this->config('service.key', ConfigType::Text);
    $configVariable = $this->configVariable([$phone, $key]);
    $configVariable->addTextVariable('added', 'Value');
    $configVariable->addTextVariable('added.exposed', 'Value', true);

    self::assertFalse($key->getIsExposed(), 'Not exposed by default.');
    self::assertSame(
      ['added' => false, 'added.exposed' => true, 'phone' => true, 'service.key' => false],
      array_map(static fn (array $variable): bool => $variable['exposed'], array_intersect_key($configVariable->getAllVariables(), ['phone' => 1, 'service.key' => 1, 'added' => 1, 'added.exposed' => 1])),
    );
  }

  /**
   * A variable used in the value of another one is replaced in it once.
   */
  public function testAVariableInTheValueOfAnother(): void
  {
    $site = $this->config('site', ConfigType::Text);
    $site->setContentText('Austral');
    $copyright = $this->config('copyright', ConfigType::Text);
    $copyright->setContentText('%site% - %unknown% - %copyright%');

    $replacements = $this->configVariable([$site, $copyright])->getReplacements();

    self::assertSame('Austral - %unknown% - %site% - %unknown% - %copyright%', $replacements['copyright']);
  }

  /**
   * A failure of PCRE while a variable is replaced in the value of another one: the value is kept as it is and the
   * failure is logged (logger optional). In a process of its own: PHP keeps the compiled patterns (with JIT, which
   * ignores the backtrack limit).
   */
  #[RunInSeparateProcess]
  public function testAFailureOfPcreKeepsTheValue(): void
  {
    $site = $this->config('site', ConfigType::Text);
    $site->setContentText('Austral');
    $copyright = $this->config('copyright', ConfigType::Text);
    $copyright->setContentText('%site% 2026');
    $logger = new MemoryLogger();
    $repository = $this->createStub(ConfigRepository::class);
    $repository->method('selectAllWithValues')->willReturn([$site, $copyright]);
    $configVariable = $this->configVariableWith($repository, null, $logger);
    $configVariable->getAllVariables();

    $replacements = ConfigVariableReplacerTest::withBacktrackLimitOne(static fn (): array => $configVariable->getReplacements());

    self::assertSame('%site% 2026', $replacements['copyright']);
    self::assertSame('Austral', $replacements['site']);
    self::assertCount(1, $logger->messages('error', 'The variables in the value of the variable {key} of the website cannot be replaced'));
  }

  /**
   * configVariable
   * The variables of some Config (the current domain is DOMAIN, named "Site <One>", the language of the URL "en").
   *
   * @param list<Config>          $configs
   * @param FakeLinkResolver|null $linkResolver The resolver of the internal links, "App\Entity\Page:contact" only when null
   * @param Domain|null           $domain       The current domain, DOMAIN when null
   *
   * @return ConfigVariable
   */
  private function configVariable(array $configs, ?FakeLinkResolver $linkResolver = null, ?Domain $domain = null): ConfigVariable
  {
    $repository = $this->createStub(ConfigRepository::class);
    $repository->method('selectAllWithValues')->willReturn($configs);

    return $this->configVariableWith($repository, $linkResolver, null, $domain);
  }

  /**
   * languageDomain
   * The current domain, a language of the domain "site".
   *
   * @return Domain
   */
  private function languageDomain(): Domain
  {
    $site = new Domain();
    $site->setId('site');
    $site->setIsMaster(true);
    $domain = new Domain();
    $domain->setId(self::DOMAIN);
    $domain->setName('Language');
    $domain->setMaster($site);
    $domain->setIsTranslate(true);

    return $domain;
  }

  /**
   * configVariableWith
   *
   * @param ConfigRepository      $repository
   * @param FakeLinkResolver|null $linkResolver The resolver of the internal links, "App\Entity\Page:contact" only when null
   * @param MemoryLogger|null     $logger
   * @param Domain|null           $domain       The current domain, DOMAIN when null
   *
   * @return ConfigVariable
   */
  private function configVariableWith(ConfigRepository $repository, ?FakeLinkResolver $linkResolver = null, ?MemoryLogger $logger = null, ?Domain $domain = null): ConfigVariable
  {
    $configEntityManager = $this->createStub(ConfigEntityManager::class);
    $configEntityManager->method('getRepository')->willReturn($repository);

    if (null === $domain)
    {
      $domain = new Domain();
      $domain->setId(self::DOMAIN);
      $domain->setName('Site <One>');
    }
    $domainsManagement = $this->createStub(DomainsManagement::class);
    $domainsManagement->method('getCurrentDomain')->willReturn($domain);

    $urlContextProvider = $this->createStub(UrlContextProviderInterface::class);
    $urlContextProvider->method('getCurrentContext')->willReturn(new UrlContext(self::DOMAIN, self::LANGUAGE));
    $urlContextProvider->method('getHost')->willReturn('www.example.com');

    // The URL of a file: its holder (the Config by its key, or a value of a domain) and its field
    $holder = static fn (FileInterface $object): string => $object instanceof Config ? (string) $object->getKeyname() : 'value-by-domain';
    $fileLinkGenerator = $this->createStub(Generator::class);
    $fileLinkGenerator->method('image')->willReturnCallback(static fn (FileInterface $object, string $fieldname): string => "/image/{$holder($object)}/{$fieldname}");
    $fileLinkGenerator->method('download')->willReturnCallback(static fn (FileInterface $object, string $fieldname): string => "/download/{$holder($object)}/{$fieldname}");

    $router = $this->createStub(UrlGeneratorInterface::class);
    $router->method('generate')->willReturnCallback(static function (string $name): string {
      if ('contact_form' !== $name)
      {
        throw new RouteNotFoundException(\sprintf('Unable to generate a URL for the named route "%s".', $name));
      }

      return '/contact';
    });

    return new ConfigVariable($configEntityManager, $this->dispatcher, $domainsManagement, $urlContextProvider, $fileLinkGenerator, $router, $linkResolver ?? new FakeLinkResolver(['App\Entity\Page:contact' => '/contact-us']), $logger);
  }

  /**
   * config
   * A Config with its translation in the language of the URL (not written).
   *
   * @param string     $keyname
   * @param ConfigType $type
   * @param bool       $withDomain
   *
   * @return Config
   */
  private function config(string $keyname, ConfigType $type, bool $withDomain = false): Config
  {
    $config = new Config();
    $config->setCurrentLanguage(self::LANGUAGE);
    $config->setKeyname($keyname)
      ->setName(ucfirst($keyname))
      ->setType($type->value)
      ->setWithDomain($withDomain);

    return $config;
  }

  /**
   * valueByDomain
   * The value of a Config for a domain.
   *
   * @param Config $config
   * @param string $domainId
   * @param string $text
   *
   * @return ConfigValueByDomain
   */
  private function valueByDomain(Config $config, string $domainId, string $text): ConfigValueByDomain
  {
    $translate = $config->getTranslateCurrent() ?? $config->createNewTranslateByLanguage();
    self::assertInstanceOf(ConfigTranslate::class, $translate);
    $value = new ConfigValueByDomain();
    $value->setDomainId($domainId);
    $value->setContentText($text);
    $translate->addValueByDomain($value);

    return $value;
  }
}
