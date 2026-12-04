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

namespace Leuchtfeuer\Mautic\Tests\Unit\Service;

use Leuchtfeuer\Mautic\Domain\Model\Dto\TagSynchronizationError;
use Leuchtfeuer\Mautic\Service\TagSynchronizationNotifier;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageQueue;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TagSynchronizationNotifierTest extends UnitTestCase
{
    private const TEXTS = [
        'tags.error.title' => 'Tags not synchronized',
        'tags.error.unreachable' => 'Mautic at %1$s is not reachable. Run "Synchronize Tags" again later.',
        'tags.error.unauthorized' => 'Mautic denied access. Authorize the API connection again in the Mautic module.',
        'tags.error.forbidden' => 'The Mautic API user is not permitted to access tags. Grant the permission in Mautic.',
        'tags.error.httpStatus' => 'Mautic responded with HTTP %2$d. See the TYPO3 log for details.',
        'tags.notCreated.title' => 'Tag not created',
        'tags.notCreated' => 'Tag "%s" was not created.',
        'tags.error.notSynchronized' => 'The connection to Mautic works, but the tags could not be synchronized. Click "Synchronize Tags" at the tags field in the page properties.',
        'tags.possiblyCreated' => 'Tag "%s" was possibly created in Mautic, but could not be synchronized and was removed from TYPO3. It appears after the next successful synchronization.',
        'tags.missingInMautic' => 'The tag "%s" could not be created in Mautic. Create it directly in Mautic, then click "Synchronize Tags" at the tags field in the page properties.',
    ];

    /**
     * @var list<FlashMessage>
     */
    private array $enqueuedMessages = [];

    private TagSynchronizationNotifier $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $languageService = $this->createMock(LanguageService::class);
        $languageService->method('sL')->willReturnCallback(
            static fn(string $label): string => self::TEXTS[substr($label, strrpos($label, ':') + 1)] ?? $label
        );
        $languageServiceFactory = $this->createMock(LanguageServiceFactory::class);
        $languageServiceFactory->method('createFromUserPreferences')->willReturn($languageService);

        $queue = $this->createMock(FlashMessageQueue::class);
        $queue->method('enqueue')->willReturnCallback(function (FlashMessage $message): void {
            $this->enqueuedMessages[] = $message;
        });
        $flashMessageService = $this->createMock(FlashMessageService::class);
        $flashMessageService->method('getMessageQueueByIdentifier')->willReturn($queue);

        $this->subject = new TagSynchronizationNotifier($flashMessageService, $languageServiceFactory);
    }

    #[Test]
    public function unreachableMessageNamesHost(): void
    {
        self::assertStringContainsString(
            'mautic.invalid',
            $this->subject->getMessage(new TagSynchronizationError(0, 'mautic.invalid'))
        );
    }

    #[Test]
    public function httpStatusMessageNamesCode(): void
    {
        self::assertStringContainsString(
            'HTTP 500',
            $this->subject->getMessage(new TagSynchronizationError(500, 'mautic.invalid'))
        );
    }

    #[Test]
    public function messageWithoutHostNamesNeitherHostNorCode(): void
    {
        $message = $this->subject->getMessageWithoutHost();

        self::assertStringStartsWith('The connection to Mautic works, but the tags could not be synchronized.', $message);
        self::assertStringNotContainsString('mautic.invalid', $message);
    }

    #[Test]
    public function flashMessageIsErrorAndRespectsSessionFlag(): void
    {
        $this->subject->addFlashMessage(new TagSynchronizationError(0, 'mautic.invalid'), true);

        self::assertCount(1, $this->enqueuedMessages);
        $message = $this->enqueuedMessages[0];
        self::assertSame(ContextualFeedbackSeverity::ERROR, $message->getSeverity());
        self::assertSame('Tags not synchronized', $message->getTitle());
        self::assertTrue($message->isSessionMessage());
    }

    #[Test]
    public function notCreatedTagTitlePrefixesMessage(): void
    {
        $this->subject->addFlashMessage(new TagSynchronizationError(0, 'mautic.invalid'), false, 'Newsletter');

        $message = $this->enqueuedMessages[0];
        self::assertStringStartsWith('Tag "Newsletter" was not created. Mautic at mautic.invalid', $message->getMessage());
        self::assertSame('Tag not created', $message->getTitle());
        self::assertFalse($message->isSessionMessage());
    }

    #[Test]
    public function possiblyCreatedMessageNamesTagAndReasonAndIsStoredInSession(): void
    {
        $this->subject->addTagPossiblyCreatedMessage(new TagSynchronizationError(0, 'mautic.invalid'), 'Newsletter');

        $message = $this->enqueuedMessages[0];
        self::assertSame('Tags not synchronized', $message->getTitle());
        self::assertStringStartsWith('Tag "Newsletter" was possibly created in Mautic', $message->getMessage());
        self::assertStringContainsString('Mautic at mautic.invalid is not reachable.', $message->getMessage());
        self::assertSame(ContextualFeedbackSeverity::ERROR, $message->getSeverity());
        self::assertTrue($message->isSessionMessage());
    }

    #[Test]
    public function missingInMauticMessageIsStoredInSession(): void
    {
        $this->subject->addTagMissingInMauticMessage('Newsletter');

        $message = $this->enqueuedMessages[0];
        self::assertSame('Tag not created', $message->getTitle());
        self::assertStringContainsString('"Newsletter"', $message->getMessage());
        self::assertSame(ContextualFeedbackSeverity::ERROR, $message->getSeverity());
        self::assertTrue($message->isSessionMessage());
    }
}
