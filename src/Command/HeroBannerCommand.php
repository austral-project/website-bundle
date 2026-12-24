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

namespace Austral\WebsiteBundle\Command;

use Austral\WebsiteBundle\Hero\HeroBanner;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Austral Hero Banner Command.
 *
 * Creates the container "hero-banner" of the pages in the components of content-block-bundle
 * (austral:website:hero-banner). It can be run at each deployment: a container that exists is never changed.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class HeroBannerCommand extends Command
{
  /**
   * HeroBannerCommand constructor
   *
   * @param HeroBanner $heroBanner
   */
  public function __construct(private readonly HeroBanner $heroBanner)
  {
    parent::__construct();
  }

  /**
   * configure
   *
   * @return void
   */
  protected function configure(): void
  {
    $this->setDescription('Creates the container "'.HeroBanner::KEYNAME.'" of the pages when it does not exist');
  }

  /**
   * execute
   *
   * @param InputInterface  $input
   * @param OutputInterface $output
   *
   * @return int
   */
  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    $io = new SymfonyStyle($input, $output);
    if ($this->heroBanner->create())
    {
      $io->success('The container "'.HeroBanner::KEYNAME.'" was created.');
    }
    else
    {
      $io->note('The container "'.HeroBanner::KEYNAME.'" exists: nothing was changed.');
    }

    return Command::SUCCESS;
  }
}
