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

namespace Leuchtfeuer\Mautic\Tests\Unit\Driver;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Leuchtfeuer\Mautic\Domain\Model\Dto\YamlConfiguration;
use Leuchtfeuer\Mautic\Domain\Repository\AssetRepository;
use Leuchtfeuer\Mautic\Driver\AssetDriver;
use Leuchtfeuer\Mautic\Http\MauticHttpClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class AssetDriverTest extends UnitTestCase
{
    private const DOWNLOAD_URL = 'https://mautic.invalid/asset/1:flyer';

    protected bool $resetSingletonInstances = true;

    private RequestFactory&MockObject $requestFactory;

    private AssetDriver $subject;

    private MauticHttpClient $client;

    private string $temporaryFile;

    private int $timeout = 5;

    protected function setUp(): void
    {
        parent::setUp();
        $configuration = $this->createMock(YamlConfiguration::class);
        $configuration->method('getTimeout')->willReturnCallback(fn(): int => $this->timeout);
        GeneralUtility::setSingletonInstance(YamlConfiguration::class, $configuration);
        $this->requestFactory = $this->createMock(RequestFactory::class);
        $this->client = new MauticHttpClient($this->requestFactory, $configuration);
        $this->client->setLogger(new NullLogger());
        GeneralUtility::addInstance(MauticHttpClient::class, $this->client);

        $assetRepository = $this->createMock(AssetRepository::class);
        $assetRepository->method('list')->willReturn([
            ['id' => 1, 'title' => 'flyer', 'extension' => 'pdf', 'downloadUrl' => self::DOWNLOAD_URL],
        ]);
        GeneralUtility::setSingletonInstance(AssetRepository::class, $assetRepository);

        $this->temporaryFile = sys_get_temp_dir() . '/' . uniqid('mautic-asset-test-', true);
        $this->subject = new class ($this->temporaryFile) extends AssetDriver {
            public function __construct(private readonly string $temporaryFile)
            {
                parent::__construct();
            }

            protected function getTemporaryPathForFile(string $fileIdentifier): string
            {
                return $this->temporaryFile;
            }
        };
        $this->subject->setLogger(new NullLogger());
    }

    protected function tearDown(): void
    {
        unset($this->subject);
        if (is_file($this->temporaryFile)) {
            unlink($this->temporaryFile);
        }
        parent::tearDown();
    }

    #[Test]
    public function assetIsStreamedIntoTemporaryFileWithStallAbort(): void
    {
        $this->requestFactory->expects(self::once())->method('request')
            ->with(self::DOWNLOAD_URL, 'GET', [
                'connect_timeout' => 5,
                'timeout' => 0,
                'curl' => [CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => 5],
                'sink' => $this->temporaryFile,
            ])
            ->willReturnCallback($this->writeToSink('pdf content'));

        $path = $this->subject->getFileForLocalProcessing('/flyer.pdf');

        self::assertSame($this->temporaryFile, $path);
        self::assertStringEqualsFile($path, 'pdf content');
    }

    #[Test]
    public function timeoutZeroDownloadsWithSinkOnly(): void
    {
        $this->timeout = 0;
        $this->requestFactory->expects(self::once())->method('request')
            ->with(self::DOWNLOAD_URL, 'GET', ['sink' => $this->temporaryFile])
            ->willReturnCallback($this->writeToSink('pdf content'));

        self::assertStringEqualsFile($this->subject->getFileForLocalProcessing('/flyer.pdf'), 'pdf content');
    }

    #[Test]
    public function partialFileIsRemovedWhenDownloadFails(): void
    {
        $this->requestFactory->method('request')->willReturnCallback(
            static function (string $uri, string $method, array $options): never {
                file_put_contents($options['sink'], 'partial');
                throw new ConnectException('Operation too slow', new Request($method, $uri));
            }
        );

        try {
            $this->subject->getFileForLocalProcessing('/flyer.pdf');
            self::fail('RuntimeException expected');
        } catch (\RuntimeException $exception) {
            self::assertSame(1555571766, $exception->getCode());
        }
        self::assertFileDoesNotExist($this->temporaryFile);
    }

    #[Test]
    public function failedDownloadIsRetriedOnNextCall(): void
    {
        $calls = 0;
        $this->requestFactory->expects(self::exactly(2))->method('request')->willReturnCallback(
            static function (string $uri, string $method, array $options) use (&$calls): Response {
                if (++$calls === 1) {
                    file_put_contents($options['sink'], 'partial');
                    throw RequestException::create(new Request($method, $uri), new Response(500));
                }
                file_put_contents($options['sink'], 'pdf content');
                return new Response(200);
            }
        );

        try {
            $this->subject->getFileForLocalProcessing('/flyer.pdf');
        } catch (\RuntimeException) {
        }
        GeneralUtility::addInstance(MauticHttpClient::class, $this->client);

        self::assertStringEqualsFile($this->subject->getFileForLocalProcessing('/flyer.pdf'), 'pdf content');
    }

    #[Test]
    public function httpErrorIsLoggedAndThrowsRuntimeExceptionWithCause(): void
    {
        $requestException = RequestException::create(new Request('GET', self::DOWNLOAD_URL), new Response(404));
        $this->requestFactory->method('request')->willThrowException($requestException);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');
        $this->subject->setLogger($logger);

        try {
            $this->subject->getFileForLocalProcessing('/flyer.pdf');
            self::fail('RuntimeException expected');
        } catch (\RuntimeException $exception) {
            self::assertSame(1555571766, $exception->getCode());
            self::assertSame($requestException, $exception->getPrevious());
        }
    }

    #[Test]
    public function failedDownloadThrowsRuntimeExceptionWithCauseWithoutLoggingTwice(): void
    {
        $connectException = new ConnectException('Connection timed out', new Request('GET', self::DOWNLOAD_URL));
        $this->requestFactory->method('request')->willThrowException($connectException);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');
        $this->subject->setLogger($logger);

        try {
            $this->subject->getFileForLocalProcessing('/flyer.pdf');
            self::fail('RuntimeException expected');
        } catch (\RuntimeException $exception) {
            self::assertSame(1555571766, $exception->getCode());
            self::assertSame($connectException, $exception->getPrevious());
        }
    }

    private function writeToSink(string $content): \Closure
    {
        return static function (string $uri, string $method, array $options) use ($content): Response {
            file_put_contents($options['sink'], $content);
            return new Response(200);
        };
    }
}
