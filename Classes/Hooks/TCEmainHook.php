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

namespace Leuchtfeuer\Mautic\Hooks;

use GuzzleHttp\Exception\GuzzleException;
use Leuchtfeuer\Mautic\Domain\Model\Dto\TagSynchronizationError;
use Leuchtfeuer\Mautic\Domain\Model\Dto\YamlConfiguration;
use Leuchtfeuer\Mautic\Domain\Repository\TagRepository;
use Leuchtfeuer\Mautic\Http\MauticHttpClient;
use Leuchtfeuer\Mautic\Service\TagSynchronizationNotifier;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class TCEmainHook
{
    private const TABLE = 'tx_mautic_domain_model_tag';

    /**
     * Create tags in Mautic and synchronize them with TYPO3 to receive proper IDs
     */
    public function processDatamap_afterDatabaseOperations(string $status, string $table, string $id, array $fields, DataHandler &$dataHandler): void
    {
        if ($status !== 'new' || $table !== self::TABLE || empty($fields['title'])) {
            return;
        }

        $title = (string)$fields['title'];

        // Dirty way to create tags in Mautic
        $config = GeneralUtility::makeInstance(YamlConfiguration::class);
        // @extensionScannerIgnoreLine
        $baseUrl = $config->getBaseUrl();
        try {
            GeneralUtility::makeInstance(MauticHttpClient::class)->request(sprintf('%s/mtracking.gif?tags=%s', $baseUrl, $title));
        } catch (GuzzleException $exception) {
            $this->deleteTagRecord((int)$dataHandler->substNEWwithIDs[$id]);
            $host = parse_url($baseUrl, PHP_URL_HOST) ?: '';
            GeneralUtility::makeInstance(TagSynchronizationNotifier::class)
                ->addFlashMessage(TagSynchronizationError::fromException($exception, $host), true, $title);
            return;
        }

        // Synchronize tags to receive proper ids
        $tagRepository = GeneralUtility::makeInstance(TagRepository::class);
        $error = $tagRepository->synchronizeTags();
        if ($error instanceof TagSynchronizationError) {
            $this->deleteTagRecord((int)$dataHandler->substNEWwithIDs[$id]);
            GeneralUtility::makeInstance(TagSynchronizationNotifier::class)->addTagPossiblyCreatedMessage($error, $title);
            return;
        }

        // update record UID to display edit-form after syncing the new tag with Mautic to avoid error in case the
        // AUTO_INCREMENT value of table 'tx_mautic_domain_model_tag' is different from Mautic's 'lead_tags' table
        // (see issue https://github.com/mautic/mautic-typo3/issues/82)
        $newTag = $tagRepository->findTagByTitle($title);
        if ($newTag === []) {
            GeneralUtility::makeInstance(TagSynchronizationNotifier::class)->addTagMissingInMauticMessage($title);
            return;
        }

        if ($newTag['uid'] !== $dataHandler->substNEWwithIDs[$id]) {
            $dataHandler->substNEWwithIDs[$id] = $newTag['uid'];
        }
    }

    private function deleteTagRecord(int $uid): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], [self::TABLE => [$uid => ['delete' => 1]]]);
        $dataHandler->process_cmdmap();
    }
}
