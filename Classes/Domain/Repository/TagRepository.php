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

namespace Leuchtfeuer\Mautic\Domain\Repository;

use Doctrine\DBAL\Exception;
use Leuchtfeuer\Mautic\Domain\Model\Dto\TagSynchronizationError;
use Leuchtfeuer\Mautic\Mautic\AuthorizationFactory;
use Mautic\Api\Tags;
use Mautic\Exception\ContextNotFoundException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

class TagRepository extends AbstractRepository
{
    protected Tags $tagsApi;
    public function __construct(AuthorizationFactory $authorizationFactory, private readonly ConnectionPool $connectionPool)
    {
        parent::__construct($authorizationFactory);
    }

    /**
     * @throws ContextNotFoundException
     */
    #[\Override]
    protected function injectApis(): void
    {
        /** @var Tags $api */
        $api = $this->getApi('tags');
        $this->tagsApi = $api;
    }

    public function synchronizeTags(): ?TagSynchronizationError
    {
        $response = $this->tagsApi->getList('', 0, 999);

        if (!isset($response['tags']) || !empty($response['errors'])) {
            $error = new TagSynchronizationError(
                (int)($response['errors'][0]['code'] ?? 500),
                parse_url($this->authorization->getBaseUrl(), PHP_URL_HOST) ?: ''
            );
            $this->logger->error('Synchronizing tags from Mautic at {host} failed with code {code}', [
                'code' => $error->code,
                'host' => $error->host,
            ]);

            return $error;
        }

        $availableTags = $this->getAvailableTags();
        $this->deleteAllTags();
        $time = time();

        foreach ($response['tags'] as $tag) {
            if (isset($availableTags[$tag['id']])) {
                $this->updateTag($tag, $time);
            } else {
                $this->insertTag($tag, $time);
            }
        }

        return null;
    }

    /**
     * @throws Exception
     */
    public function findTagByTitle(string $title): array
    {
        $queryBuilder = $this->getQueryBuilder();
        $result = $queryBuilder->select('*')
            ->from('tx_mautic_domain_model_tag')->where($queryBuilder->expr()->eq('title', $queryBuilder->createNamedParameter($title, Connection::PARAM_STR)))->executeQuery();
        return $result->fetchAssociative() ?: [];
    }

    protected function updateTag(array $tag, int $time): void
    {
        $queryBuilder = $this->getQueryBuilder();
        $queryBuilder
            ->update('tx_mautic_domain_model_tag')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($tag['id'], Connection::PARAM_INT)))
            ->set('tstamp', $time)
            ->set('title', $tag['tag'])->set('deleted', 0)->executeStatement();
    }

    protected function insertTag(array $tag, int $time): void
    {
        $queryBuilder = $this->getQueryBuilder();
        $queryBuilder
            ->insert('tx_mautic_domain_model_tag')->values([
                'uid' => (int)$tag['id'],
                'crdate' => $time,
                'tstamp' => $time,
                'title' => $tag['tag'],
                'deleted' => 0,
            ])->executeStatement();
    }

    protected function getQueryBuilder(): QueryBuilder
    {
        return $this->connectionPool->getQueryBuilderForTable('tx_mautic_domain_model_tag');
    }

    protected function deleteAllTags(): void
    {
        $this->getQueryBuilder()
            ->update('tx_mautic_domain_model_tag')->set('deleted', 1)->executeStatement();
    }

    protected function getAvailableTags(): array
    {
        $queryBuilder = $this->getQueryBuilder();
        $queryBuilder->getRestrictions()->removeAll();

        $result = $queryBuilder
            ->select('*')->from('tx_mautic_domain_model_tag')->executeQuery();

        $availableTags = [];

        while ($row = $result->fetchAssociative()) {
            $availableTags[$row['uid']] = $row;
        }

        return $availableTags;
    }
}
