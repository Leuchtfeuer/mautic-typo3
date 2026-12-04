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

namespace Leuchtfeuer\Mautic\Tests\Unit\Domain\Repository;

use Leuchtfeuer\Mautic\Domain\Model\Dto\TagSynchronizationError;
use Leuchtfeuer\Mautic\Domain\Repository\TagRepository;
use Leuchtfeuer\Mautic\Mautic\OAuth;
use Mautic\Api\Tags;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TagRepositoryTest extends UnitTestCase
{
    #[Test]
    public function unreachableMauticChangesNothingAndReturnsError(): void
    {
        $subject = $this->createSubject(['errors' => [['code' => 0, 'message' => 'cURL error 28: Connection timed out']]]);

        $error = $subject->synchronizeTags();

        self::assertSame([], $subject->calls);
        self::assertEquals(new TagSynchronizationError(0, 'mautic.invalid'), $error);
    }

    #[Test]
    public function errorsAlongsideTagsChangeNothing(): void
    {
        $subject = $this->createSubject([
            'tags' => [['id' => 1, 'tag' => 'A']],
            'errors' => [['code' => 500, 'message' => 'x']],
        ]);

        $error = $subject->synchronizeTags();

        self::assertSame([], $subject->calls);
        self::assertSame(500, $error?->code);
    }

    #[Test]
    public function missingTagsWithoutErrorsChangesNothing(): void
    {
        $subject = $this->createSubject([]);

        $error = $subject->synchronizeTags();

        self::assertSame([], $subject->calls);
        self::assertSame(500, $error?->code);
    }

    #[Test]
    public function failureIsLoggedWithCodeAndHostOnly(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(
            self::logicalNot(self::stringContains('secret body')),
            ['code' => 401, 'host' => 'mautic.invalid'],
        );
        $subject = $this->createSubject(['errors' => [['code' => 401, 'message' => 'secret body']]]);
        $subject->setLogger($logger);

        $subject->synchronizeTags();
    }

    #[Test]
    public function emptySuccessfulListDeletesAllTags(): void
    {
        $subject = $this->createSubject(['tags' => []]);

        self::assertNull($subject->synchronizeTags());
        self::assertSame(['deleteAllTags'], $subject->calls);
    }

    #[Test]
    public function knownTagsAreUpdatedAndNewTagsInserted(): void
    {
        $subject = $this->createSubject(
            ['tags' => [['id' => 1, 'tag' => 'A'], ['id' => 2, 'tag' => 'B']]],
            [1 => ['uid' => 1, 'title' => 'A']],
        );

        self::assertNull($subject->synchronizeTags());
        self::assertSame(['deleteAllTags', 'updateTag:1', 'insertTag:2'], $subject->calls);
    }

    /**
     * @param array<string, mixed> $response
     * @param array<int, array<string, mixed>> $availableTags
     */
    private function createSubject(array $response, array $availableTags = []): TagRepository
    {
        $tagsApi = $this->createMock(Tags::class);
        $tagsApi->method('getList')->with('', 0, 999)->willReturn($response);
        $authorization = $this->createMock(OAuth::class);
        $authorization->method('getBaseUrl')->willReturn('https://mautic.invalid');

        $subject = new class ($tagsApi, $authorization, $availableTags) extends TagRepository {
            /**
             * @var list<string>
             */
            public array $calls = [];

            /**
             * @param array<int, array<string, mixed>> $availableTags
             */
            public function __construct(Tags $tagsApi, OAuth $authorization, private readonly array $availableTags)
            {
                $this->tagsApi = $tagsApi;
                $this->authorization = $authorization;
            }

            protected function getAvailableTags(): array
            {
                return $this->availableTags;
            }

            protected function deleteAllTags(): void
            {
                $this->calls[] = 'deleteAllTags';
            }

            protected function updateTag(array $tag, int $time): void
            {
                $this->calls[] = 'updateTag:' . $tag['id'];
            }

            protected function insertTag(array $tag, int $time): void
            {
                $this->calls[] = 'insertTag:' . $tag['id'];
            }
        };
        $subject->setLogger(new NullLogger());

        return $subject;
    }
}
