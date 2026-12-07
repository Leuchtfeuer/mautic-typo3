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

final class WithFormExtensionTest extends FunctionalTestCase
{
    private const HOOK_ID = 1489959059;

    protected array $coreExtensionsToLoad = ['form'];

    protected array $testExtensionsToLoad = ['marketing_automation', 'mautic'];

    #[Test]
    public function formIntegrationServicesAreRegistered(): void
    {
        self::assertInstanceOf(MauticFormHook::class, $this->getContainer()->get(MauticFormHook::class));
        self::assertTrue($this->getContainer()->has(MauticContactFinisher::class));
    }

    #[Test]
    public function formHooksAreRegistered(): void
    {
        foreach (['beforeFormSave', 'beforeFormDuplicate', 'beforeFormDelete'] as $hook) {
            self::assertSame(
                MauticFormHook::class,
                $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['ext/form'][$hook][self::HOOK_ID]
            );
        }
    }
}
