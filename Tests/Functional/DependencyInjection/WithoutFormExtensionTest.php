<?php

declare(strict_types=1);

/*
 * This file is part of the "Mautic" extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * (c) Leuchtfeuer Digital Marketing <dev@leuchtfeuer.com>
 */

namespace Leuchtfeuer\Mautic\Tests\Functional\DependencyInjection;

use Leuchtfeuer\Mautic\Domain\Finishers\MauticContactFinisher;
use Leuchtfeuer\Mautic\Hooks\MauticFormHook;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class WithoutFormExtensionTest extends FunctionalTestCase
{
    private const HOOK_ID = 1489959059;

    protected array $testExtensionsToLoad = ['marketing_automation', 'mautic'];

    #[Test]
    public function containerBuildsWithoutFormIntegrationServices(): void
    {
        self::assertFalse($this->getContainer()->has(MauticFormHook::class));
        self::assertFalse($this->getContainer()->has(MauticContactFinisher::class));
    }

    #[Test]
    public function formHooksAreNotRegistered(): void
    {
        foreach (['beforeFormSave', 'beforeFormDuplicate', 'beforeFormDelete'] as $hook) {
            self::assertArrayNotHasKey(
                self::HOOK_ID,
                $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['ext/form'][$hook] ?? []
            );
        }
    }
}
