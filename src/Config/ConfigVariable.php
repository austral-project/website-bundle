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

use Austral\Contracts\File\FileInterface;
use Austral\Contracts\Link\LinkResolverInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\EntityFileBundle\File\Link\Generator as FileLinkGenerator;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigInterface;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigTranslateInterface;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigValueInterface;
use Austral\WebsiteBundle\EntityManager\ConfigEntityManager;
use Austral\WebsiteBundle\Event\ConfigVariableFunctionEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Config Variable.
 *
 * The variables of the website for the current request (language and domain of the URL context): the values of the
 * Config entities (one query, at the first use, never when the service is created), "domain.name" and the text
 * variables added by the application (addTextVariable()). The text of a Config, cleaned when it is written, gets only
 * nl2br(); the name of the domain and an added text are escaped (htmlspecialchars() then nl2br()); an
 * image or a file is the URL of its file; an internal link is the URL of the linked object (LinkResolverInterface of
 * seo-bundle) or of a route ("ROUTE_<route>"); a function is the value given by the listener of
 * ConfigVariableFunctionEvent (not escaped). With values by domain, a value left empty on a language domain is the one of
 * its site; "domain.name" is the host of the request without domain in the database. The values are forgotten between two requests (kernel.reset).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ConfigVariable implements ResetInterface
{
  /**
   * Key of the variable of the name of the current domain.
   */
  public const string VARIABLE_DOMAIN_NAME = 'domain.name';

  /**
   * Pattern of a variable in a text: %key%.
   */
  public const string VARIABLE_PATTERN = '/%([A-Za-z0-9_.-]++)%/';

  /**
   * Key of the internal links to a route without parameter.
   */
  public const string LINK_KEY_ROUTE = 'ROUTE';

  /**
   * @var array<string, array{key: string, label: string, type: string, value: string|bool|null, object: object|null, exposed: bool}>|null
   */
  private ?array $variables = null;

  /**
   * @var array<string, array{key: string, label: string, type: string, value: string|bool|null, object: object|null, exposed: bool}>
   */
  private array $added = [];

  /**
   * @var array<string, string>|null
   */
  private ?array $replacements = null;

  /**
   * ConfigVariable constructor
   *
   * @param ConfigEntityManager         $configEntityManager
   * @param EventDispatcherInterface    $eventDispatcher
   * @param DomainsManagement<object>   $domainsManagement
   * @param UrlContextProviderInterface $urlContextProvider
   * @param FileLinkGenerator<object>   $fileLinkGenerator
   * @param UrlGeneratorInterface       $router
   * @param LinkResolverInterface       $linkResolver
   * @param LoggerInterface|null        $logger
   */
  public function __construct(
    private readonly ConfigEntityManager $configEntityManager,
    private readonly EventDispatcherInterface $eventDispatcher,
    private readonly DomainsManagement $domainsManagement,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly FileLinkGenerator $fileLinkGenerator,
    private readonly UrlGeneratorInterface $router,
    private readonly LinkResolverInterface $linkResolver,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * getAllVariables
   * The variables of the request by key: key, label, type of the value (ConfigType::VALUE_*), value, object
   * holding the value (Config or ConfigValueByDomain, null for an added variable) and exposed: whether the value can
   * be given outside the pages (ConfigInterface::getIsExposed(), the name of the domain always).
   *
   * @return array<string, array{key: string, label: string, type: string, value: string|bool|null, object: object|null, exposed: bool}>
   *
   * @throws \Exception
   */
  public function getAllVariables(): array
  {
    return $this->variables ??= $this->load();
  }

  /**
   * getVariableByKey
   *
   * @param string     $key
   * @param mixed|null $default
   *
   * @return mixed The variable (see getAllVariables()), $default when the key is unknown
   *
   * @throws \Exception
   */
  public function getVariableByKey(string $key, mixed $default = null): mixed
  {
    return $this->getAllVariables()[$key] ?? $default;
  }

  /**
   * getValueVariableByKey
   *
   * @param string     $key
   * @param mixed|null $default
   *
   * @return mixed The value of the variable, $default when the key is unknown or the value null
   *
   * @throws \Exception
   */
  public function getValueVariableByKey(string $key, mixed $default = null): mixed
  {
    return $this->getAllVariables()[$key]['value'] ?? $default;
  }

  /**
   * addTextVariable
   * Adds a text variable to the request (escaped as the texts of the Config). A variable of the same key given by a
   * Config wins.
   *
   * @param string $key
   * @param string $value
   * @param bool   $exposed Whether the value can be given outside the pages (the API of api-bundle)
   *
   * @return void
   */
  public function addTextVariable(string $key, string $value, bool $exposed = false): void
  {
    $variable = $this->variable($key, $key, ConfigType::VALUE_TEXT, $this->escape($value), null, $exposed);
    if (null === $this->variables)
    {
      $this->added[$key] = $variable;

      return;
    }
    if (!\array_key_exists($key, $this->variables))
    {
      $this->variables[$key] = $variable;
      $this->replacements = null;
    }
  }

  /**
   * getReplacements
   * The value of each variable as a string, by key: a boolean is "1" or "", a null value is "". A variable used in
   * the value of another one (%key%) is replaced in it once; the value is kept as it is when the replacement fails
   * (preg_replace_callback() error, logged).
   *
   * @return array<string, string>
   *
   * @throws \Exception
   */
  public function getReplacements(): array
  {
    if (null !== $this->replacements)
    {
      return $this->replacements;
    }
    $values = [];
    foreach ($this->getAllVariables() as $key => $variable)
    {
      $value = $variable['value'];
      $values[$key] = \is_bool($value) ? ($value ? '1' : '') : (string) $value;
    }
    $replacements = $values;
    foreach ($values as $key => $value)
    {
      if (str_contains($value, '%'))
      {
        $replaced = preg_replace_callback(self::VARIABLE_PATTERN, static fn (array $matches): string => $values[$matches[1]] ?? $matches[0], $value);
        if (null === $replaced)
        {
          $this->logger?->error('The variables in the value of the variable {key} of the website cannot be replaced: {message}', [
            'key' => $key,
            'message' => preg_last_error_msg(),
          ]);
          continue;
        }
        $replacements[$key] = $replaced;
      }
    }

    return $this->replacements = $replacements;
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->variables = null;
    $this->replacements = null;
    $this->added = [];
  }

  /**
   * load
   * The variables of the current domain and language: the name of the domain, the added variables, then the
   * variables of the Config entities (one query).
   *
   * @return array<string, array{key: string, label: string, type: string, value: string|bool|null, object: object|null, exposed: bool}>
   *
   * @throws \Exception
   */
  private function load(): array
  {
    $context = $this->urlContextProvider->getCurrentContext();
    $language = $context->language;
    $domain = $this->domainsManagement->getCurrentDomain();
    $domainId = $domain?->getId();
    // The site of a language domain
    $siteDomainId = $domain?->getIsTranslate() ? $domain->getMaster()?->getId() : null;

    $variables = [];
    if (null !== $domain)
    {
      $variables[self::VARIABLE_DOMAIN_NAME] = $this->variable(self::VARIABLE_DOMAIN_NAME, self::VARIABLE_DOMAIN_NAME, ConfigType::VALUE_TEXT, $this->escape($domain->getIsVirtual() ? $this->urlContextProvider->getHost($context) : $domain->getName()), null, true);
    }
    $variables = array_merge($variables, $this->added);
    $this->added = [];

    foreach ($this->configEntityManager->getRepository()?->selectAllWithValues() ?? [] as $config)
    {
      $type = ConfigType::tryFrom($config->getType());
      $keyname = $config->getKeyname();
      if (null === $type || null === $keyname || '' === $keyname || !$config instanceof TranslateMasterInterface)
      {
        continue;
      }
      $config->setCurrentLanguage($language);
      $translate = $config->getTranslateCurrent();
      $translate = $translate instanceof ConfigTranslateInterface ? $translate : null;

      // The values of the domain when the variable has values by domain, the ones of the translation otherwise; the
      // files of a translation are read through the variable (its mapping holds the files of the translations)
      if ($config->getWithDomain() && null !== $domainId)
      {
        $values = $translate?->getValueByDomainId($domainId);
        $siteValues = null !== $siteDomainId ? $translate?->getValueByDomainId($siteDomainId) : null;
        $fileHolder = $values;
      }
      else
      {
        $values = $translate;
        $siteValues = null;
        $fileHolder = $config instanceof FileInterface ? $config : null;
      }

      foreach ($type->variables($keyname, (string) $config->getName()) as $key => $definition)
      {
        $fromSite = null !== $siteValues && !$this->hasValue($definition['type'], $values);
        $holder = $fromSite ? $siteValues : $fileHolder;
        $variables[$key] = $this->variable(
          $key,
          $definition['label'],
          $definition['type'],
          $this->value($definition['type'], $config, $fromSite ? $siteValues : $values, $holder),
          $holder ?? $config,
          $config->getIsExposed(),
        );
      }
    }

    return $variables;
  }

  /**
   * hasValue
   * Whether the values of a domain have a value of a type (a checkbox saved for the domain always has one).
   *
   * @param string                    $valueType ConfigType::VALUE_*
   * @param ConfigValueInterface|null $values
   *
   * @return bool
   */
  private function hasValue(string $valueType, ?ConfigValueInterface $values): bool
  {
    return null !== $values && match ($valueType)
    {
      ConfigType::VALUE_TEXT => '' !== trim((string) $values->getContentText()),
      ConfigType::VALUE_IMAGE => '' !== (string) $values->getImage(),
      ConfigType::VALUE_FILE => '' !== (string) $values->getFile(),
      ConfigType::VALUE_INTERNAL_LINK => '' !== trim((string) $values->getInternalLink()),
      default => true,
    };
  }

  /**
   * value
   * The value of a variable of a Config.
   *
   * @param string                     $valueType  ConfigType::VALUE_*
   * @param ConfigInterface            $config
   * @param ConfigValueInterface|null  $values     The values of the translation or of the domain
   * @param FileInterface<object>|null $fileHolder The object holding the files
   *
   * @return string|bool|null
   *
   * @throws \Exception
   */
  private function value(string $valueType, ConfigInterface $config, ?ConfigValueInterface $values, ?FileInterface $fileHolder): string|bool|null
  {
    return match ($valueType)
    {
      ConfigType::VALUE_TEXT => $this->contentText($values?->getContentText()),
      ConfigType::VALUE_BOOLEAN => $values?->getContentBoolean() ?? false,
      ConfigType::VALUE_IMAGE => null !== $fileHolder ? $this->fileLinkGenerator->image($fileHolder, 'image') : null,
      ConfigType::VALUE_FILE => null !== $fileHolder ? $this->fileLinkGenerator->download($fileHolder, 'file') : null,
      ConfigType::VALUE_INTERNAL_LINK => $this->internalLink($values?->getInternalLink()),
      ConfigType::VALUE_FUNCTION => $this->functionValue($config),
      default => null,
    };
  }

  /**
   * functionValue
   * The value given by the listener of "<EVENT_AUSTRAL_CONFIG_VARIABLE_FUNCTION_BASE>.<function name>".
   *
   * @param ConfigInterface $config
   *
   * @return string|null
   */
  private function functionValue(ConfigInterface $config): ?string
  {
    $functionName = $config->getFunctionName();
    if (null === $functionName || '' === $functionName)
    {
      return null;
    }
    $event = new ConfigVariableFunctionEvent($config);
    $this->eventDispatcher->dispatch($event, ConfigVariableFunctionEvent::EVENT_AUSTRAL_CONFIG_VARIABLE_FUNCTION_BASE.".{$functionName}");

    return $event->getValue();
  }

  /**
   * internalLink
   * The URL of an internal link: "<class or key>:<id>" ("::" or "_" as separator too, as in 3.1) resolved by the
   * LinkResolverInterface of seo-bundle (null when the object has no published URL), "ROUTE_<route>" for a route
   * without parameter.
   *
   * @param string|null $internalLink
   *
   * @return string|null
   */
  private function internalLink(?string $internalLink): ?string
  {
    if (null === $internalLink || '' === trim($internalLink))
    {
      return null;
    }
    $internalLink = trim($internalLink);
    $separator = match (true)
    {
      str_contains($internalLink, '::') => '::',
      str_contains($internalLink, ':') => ':',
      str_contains($internalLink, '_') => '_',
      default => null,
    };
    if (null === $separator)
    {
      return null;
    }
    [$key, $id] = explode($separator, $internalLink, 2);
    if ('' === $key || '' === $id)
    {
      return null;
    }
    if (self::LINK_KEY_ROUTE === $key)
    {
      try
      {
        return $this->router->generate($id);
      }
      catch (RoutingException)
      {
        return null;
      }
    }

    return $this->linkResolver->resolve($key, $id)?->url;
  }

  /**
   * contentText
   * The text of a Config: already cleaned when it is written (#[AustralEntitySanitize('html')]), so not escaped again
   * (no double encoding), only its line breaks as <br /> (as 3.1).
   *
   * @param string|null $text
   *
   * @return string
   */
  private function contentText(?string $text): string
  {
    return nl2br((string) $text);
  }

  /**
   * escape
   * A text that was not cleaned (name of the domain, text added by the application) safe in a page: HTML escaped,
   * then the line breaks as <br />.
   *
   * @param string|null $text
   *
   * @return string
   */
  private function escape(?string $text): string
  {
    return nl2br(htmlspecialchars((string) $text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'));
  }

  /**
   * variable
   *
   * @param string           $key
   * @param string           $label
   * @param string           $type
   * @param string|bool|null $value
   * @param object|null      $object
   * @param bool             $exposed
   *
   * @return array{key: string, label: string, type: string, value: string|bool|null, object: object|null, exposed: bool}
   */
  private function variable(string $key, string $label, string $type, string|bool|null $value, ?object $object, bool $exposed): array
  {
    return ['key' => $key, 'label' => $label, 'type' => $type, 'value' => $value, 'object' => $object, 'exposed' => $exposed];
  }
}
