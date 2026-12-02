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

namespace Leuchtfeuer\Mautic\Domain\Model\Dto;

use GuzzleHttp\Exception\RequestException;

final readonly class TagSynchronizationError
{
    public function __construct(public int $code, public string $host) {}

    public static function fromException(\Throwable $exception, string $host): self
    {
        $response = $exception instanceof RequestException ? $exception->getResponse() : null;

        return new self($response?->getStatusCode() ?? 0, $host);
    }

    public function getMessageKey(): string
    {
        return match ($this->code) {
            0 => 'tags.error.unreachable',
            401 => 'tags.error.unauthorized',
            403 => 'tags.error.forbidden',
            default => 'tags.error.httpStatus',
        };
    }
}
