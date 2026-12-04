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

namespace Leuchtfeuer\Mautic\Tests\Unit\EventListener;

use Leuchtfeuer\Mautic\Domain\Model\Dto\TagSynchronizationError;
use Leuchtfeuer\Mautic\Domain\Repository\TagRepository;
use Leuchtfeuer\Mautic\EventListener\SynchronizeMauticData;
use Leuchtfeuer\Mautic\Service\TagSynchronizationNotifier;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use TYPO3\CMS\Backend\Controller\EditDocumentController;
use TYPO3\CMS\Backend\Controller\Event\AfterFormEnginePageInitializedEvent;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SynchronizeMauticDataTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    private TagRepository&MockObject $tagRepository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tagRepository = $this->createMock(TagRepository::class);
        GeneralUtility::setSingletonInstance(TagRepository::class, $this->tagRepository);
    }

    #[Test]
    public function failedSynchronizationStoresFlashMessageInSessionForRedirect(): void
    {
        $error = new TagSynchronizationError(0, 'mautic.invalid');
        $this->tagRepository->method('synchronizeTags')->willReturn($error);
        $this->registerNotifier()->expects(self::once())->method('addFlashMessage')->with($error, true);

        $this->synchronizeTags();
    }

    #[Test]
    public function successfulSynchronizationShowsNoMessage(): void
    {
        $this->tagRepository->expects(self::once())->method('synchronizeTags')->willReturn(null);

        $this->synchronizeTags();
    }

    private function registerNotifier(): TagSynchronizationNotifier&MockObject
    {
        $notifier = $this->createMock(TagSynchronizationNotifier::class);
        GeneralUtility::addInstance(TagSynchronizationNotifier::class, $notifier);

        return $notifier;
    }

    private function synchronizeTags(): void
    {
        $request = (new ServerRequest('https://typo3.invalid/typo3/record/edit', 'POST'))
            ->withParsedBody(['tx_mautic_domain_model_tag' => ['updateTags' => '1']]);
        $event = new AfterFormEnginePageInitializedEvent($this->createMock(EditDocumentController::class), $request);

        (new SynchronizeMauticData())($event);
    }
}
