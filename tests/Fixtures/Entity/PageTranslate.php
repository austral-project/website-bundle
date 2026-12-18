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

namespace Austral\WebsiteBundle\Tests\Fixtures\Entity;

use Austral\WebsiteBundle\Entity\PageTranslate as BasePageTranslate;
use Austral\WebsiteBundle\Repository\PageTranslateRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Translation of a page of the test application, as in the skeleton of the recipe.
 *
 * @extends BasePageTranslate<object>
 */
#[ORM\Table(name: 'austral_website_page_translate')]
#[ORM\Entity(repositoryClass: PageTranslateRepository::class)]
#[ORM\HasLifecycleCallbacks]
class PageTranslate extends BasePageTranslate
{
}
