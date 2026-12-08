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

namespace Leuchtfeuer\Mautic\Tests\Unit\Hooks;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Leuchtfeuer\Mautic\Domain\Model\Dto\TagSynchronizationError;
use Leuchtfeuer\Mautic\Domain\Model\Dto\YamlConfiguration;
use Leuchtfeuer\Mautic\Domain\Repository\TagRepository;
use Leuchtfeuer\Mautic\Hooks\TCEmainHook;
use Leuchtfeuer\Mautic\Http\MauticHttpClient;
use Leuchtfeuer\Mautic\Service\TagSynchronizationNotifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TCEmainHookTest extends UnitTestCase
{
    private const TRACKING_URL = 'https://mautic.invalid/mtracking.gif?tags=Newsletter';

    protected bool $resetSingletonInstances = true;

    private RequestFactory&MockObject $requestFactory;

    private TagRepository&MockObject $tagRepository;

    private MauticHttpClient $mauticHttpClient;

    protected function setUp(): void
    {
        parent::setUp();
        $configuration = $this->createMock(YamlConfiguration::class);
        $configuration->method('getBaseUrl')->willReturn('https://mautic.invalid');
        $configuration->method('getTimeout')->willReturn(5);
        GeneralUtility::setSingletonInstance(YamlConfiguration::class, $configuration);
        $this->requestFactory = $this->createMock(RequestFactory::class);
        $this->mauticHttpClient = new MauticHttpClient($this->requestFactory, $configuration);
        $this->mauticHttpClient->setLogger(new NullLogger());
        $this->tagRepository = $this->createMock(TagRepository::class);
        GeneralUtility::setSingletonInstance(TagRepository::class, $this->tagRepository);
    }

    #[Test]
    public function newTagIsCreatedInMauticViaClientWithTimeout(): void
    {
        $this->registerMauticHttpClient();
        $this->requestFactory->expects(self::once())->method('request')
            ->with(self::TRACKING_URL, 'GET', ['timeout' => 5, 'connect_timeout' => 5])
            ->willReturn(new Response(200));
        $this->tagRepository->method('findTagByTitle')->willReturn(['uid' => 42]);

        $this->runHook();
    }

    #[Test]
    public function failedTrackingRequestSkipsRecordAndReportsIt(): void
    {
        $this->registerMauticHttpClient();
        $this->requestFactory->method('request')
            ->willThrowException(new ConnectException('Connection timed out', new Request('GET', self::TRACKING_URL)));
        $this->tagRepository->expects(self::never())->method('synchronizeTags');
        $this->registerNotifier()->expects(self::once())->method('addFlashMessage')
            ->with(new TagSynchronizationError(0, 'mautic.invalid'), true, 'Newsletter');

        [$fieldArray] = $this->runHook();

        self::assertNull($fieldArray);
    }

    #[Test]
    public function failedSynchronizationSkipsRecordAndReportsSynchronizationError(): void
    {
        $this->registerMauticHttpClient();
        $this->requestFactory->method('request')->willReturn(new Response(200));
        $error = new TagSynchronizationError(401, 'mautic.invalid');
        $this->tagRepository->method('synchronizeTags')->willReturn($error);
        $this->registerNotifier()->expects(self::once())->method('addFlashMessage')->with($error, true);

        [$fieldArray] = $this->runHook();

        self::assertNull($fieldArray);
    }

    #[Test]
    public function tagMissingInMauticSkipsRecordAndReportsIt(): void
    {
        $this->registerMauticHttpClient();
        $this->requestFactory->method('request')->willReturn(new Response(200));
        $this->tagRepository->method('synchronizeTags')->willReturn(null);
        $this->tagRepository->method('findTagByTitle')->willReturn([]);
        $notifier = $this->registerNotifier();
        $notifier->expects(self::once())->method('addTagMissingInMauticMessage')->with('Newsletter');
        $notifier->expects(self::never())->method('addFlashMessage');

        [$fieldArray, $dataHandler] = $this->runHook();

        self::assertNull($fieldArray);
        self::assertArrayNotHasKey('NEW1', $dataHandler->substNEWwithIDs);
        self::assertArrayNotHasKey('NEW1', $dataHandler->substNEWwithIDs_table);
    }

    #[Test]
    public function syncedTagSkipsRecordAndPointsNewIdToMauticId(): void
    {
        $this->registerMauticHttpClient();
        $this->requestFactory->method('request')->willReturn(new Response(200));
        $this->tagRepository->method('synchronizeTags')->willReturn(null);
        $this->tagRepository->method('findTagByTitle')->willReturn(['uid' => 7]);

        [$fieldArray, $dataHandler] = $this->runHook();

        self::assertNull($fieldArray);
        self::assertSame(7, $dataHandler->substNEWwithIDs['NEW1']);
        self::assertSame('tx_mautic_domain_model_tag', $dataHandler->substNEWwithIDs_table['NEW1']);
    }

    #[Test]
    public function existingRecordIsNotTouched(): void
    {
        [$fieldArray] = $this->runHook(id: 42);

        self::assertSame(['title' => 'Newsletter'], $fieldArray);
    }

    #[Test]
    public function otherTableIsNotTouched(): void
    {
        [$fieldArray] = $this->runHook(table: 'pages');

        self::assertSame(['title' => 'Newsletter'], $fieldArray);
    }

    #[Test]
    public function newTagWithoutTitleIsNotTouched(): void
    {
        [$fieldArray] = $this->runHook(fields: ['title' => '']);

        self::assertSame(['title' => ''], $fieldArray);
    }

    #[Test]
    public function titleIsTrimmedBeforeCreatingAndFindingTheTag(): void
    {
        $this->registerMauticHttpClient();
        $this->requestFactory->expects(self::once())->method('request')
            ->with(self::TRACKING_URL)->willReturn(new Response(200));
        $this->tagRepository->method('synchronizeTags')->willReturn(null);
        $this->tagRepository->expects(self::once())->method('findTagByTitle')->with('Newsletter')->willReturn(['uid' => 7]);

        [, $dataHandler] = $this->runHook(fields: ['title' => ' Newsletter ']);

        self::assertSame(7, $dataHandler->substNEWwithIDs['NEW1']);
    }

    #[Test]
    public function newTagWithBlankTitleIsNotTouched(): void
    {
        [$fieldArray] = $this->runHook(fields: ['title' => '   ']);

        self::assertSame(['title' => '   '], $fieldArray);
    }

    #[Test]
    public function titleIsUrlEncodedForTrackingRequest(): void
    {
        $this->registerMauticHttpClient();
        $this->requestFactory->expects(self::once())->method('request')
            ->with('https://mautic.invalid/mtracking.gif?tags=News%20%26%20Letter%20%2B%20Co')
            ->willReturn(new Response(200));
        $this->tagRepository->method('synchronizeTags')->willReturn(null);
        $this->tagRepository->expects(self::once())->method('findTagByTitle')->with('News & Letter + Co')->willReturn(['uid' => 7]);

        $this->runHook(fields: ['title' => 'News & Letter + Co']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidTitles(): array
    {
        return [
            'comma' => ['News, Letter'],
            'hash' => ['News #1'],
            'leading minus' => ['-Newsletter'],
            'leading minus after trim' => [' -Newsletter'],
        ];
    }

    #[Test]
    #[DataProvider('invalidTitles')]
    public function invalidTitleIsRejectedWithoutContactingMautic(string $title): void
    {
        $this->tagRepository->expects(self::never())->method('synchronizeTags');
        $this->registerNotifier()->expects(self::once())->method('addInvalidTagTitleMessage')->with(trim($title));

        [$fieldArray] = $this->runHook(fields: ['title' => $title]);

        self::assertNull($fieldArray);
    }

    #[Test]
    public function minusInsideTitleIsAllowed(): void
    {
        $this->registerMauticHttpClient();
        $this->requestFactory->expects(self::once())->method('request')
            ->with('https://mautic.invalid/mtracking.gif?tags=News-Letter')
            ->willReturn(new Response(200));
        $this->tagRepository->method('synchronizeTags')->willReturn(null);
        $this->tagRepository->method('findTagByTitle')->willReturn(['uid' => 7]);

        [$fieldArray] = $this->runHook(fields: ['title' => 'News-Letter']);

        self::assertNull($fieldArray);
    }

    private function registerMauticHttpClient(): void
    {
        GeneralUtility::addInstance(MauticHttpClient::class, $this->mauticHttpClient);
    }

    private function registerNotifier(): TagSynchronizationNotifier&MockObject
    {
        $notifier = $this->createMock(TagSynchronizationNotifier::class);
        GeneralUtility::addInstance(TagSynchronizationNotifier::class, $notifier);

        return $notifier;
    }

    /**
     * @param array<string, mixed> $fields
     * @return array{0: ?array<string, mixed>, 1: DataHandler}
     */
    private function runHook(string $table = 'tx_mautic_domain_model_tag', string|int $id = 'NEW1', array $fields = ['title' => 'Newsletter']): array
    {
        $dataHandler = $this->createMock(DataHandler::class);
        $incomingFieldArray = $fields;
        (new TCEmainHook())->processDatamap_preProcessFieldArray($incomingFieldArray, $table, $id, $dataHandler);

        return [$incomingFieldArray, $dataHandler];
    }
}
