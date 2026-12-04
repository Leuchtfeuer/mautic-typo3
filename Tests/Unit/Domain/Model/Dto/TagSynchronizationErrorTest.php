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

namespace Leuchtfeuer\Mautic\Tests\Unit\Domain\Model\Dto;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Leuchtfeuer\Mautic\Domain\Model\Dto\TagSynchronizationError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TagSynchronizationErrorTest extends UnitTestCase
{
    /**
     * @return array<string, array{int, string}>
     */
    public static function messageKeyDataProvider(): array
    {
        return [
            'unreachable' => [0, 'tags.error.unreachable'],
            'unauthorized' => [401, 'tags.error.unauthorized'],
            'forbidden' => [403, 'tags.error.forbidden'],
            'server error' => [500, 'tags.error.httpStatus'],
            'not found' => [404, 'tags.error.httpStatus'],
        ];
    }

    #[Test]
    #[DataProvider('messageKeyDataProvider')]
    public function messageKeyDependsOnCode(int $code, string $expectedKey): void
    {
        self::assertSame($expectedKey, (new TagSynchronizationError($code, 'mautic.invalid'))->getMessageKey());
    }

    #[Test]
    public function connectExceptionYieldsCodeZero(): void
    {
        $exception = new ConnectException('Connection timed out', new Request('GET', 'https://mautic.invalid/mtracking.gif'));

        $error = TagSynchronizationError::fromException($exception, 'mautic.invalid');

        self::assertSame(0, $error->code);
        self::assertSame('mautic.invalid', $error->host);
    }

    #[Test]
    public function requestExceptionYieldsResponseStatus(): void
    {
        $exception = RequestException::create(new Request('GET', 'https://mautic.invalid/mtracking.gif'), new Response(403));

        self::assertSame(403, TagSynchronizationError::fromException($exception, 'mautic.invalid')->code);
    }
}
