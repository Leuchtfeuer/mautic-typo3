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
     * Create new tags in Mautic before TYPO3 writes anything. The DataHandler calls this hook only after its
     * access checks and field evaluation. The TYPO3 record is written only by the synchronization, so it gets
     * Mautic's ID as uid; the DataHandler skips the incoming record.
     *
     * @param array<string, mixed> $fieldArray
     */
    public function processDatamap_postProcessFieldArray(string $status, string $table, string|int $id, array &$fieldArray, DataHandler $dataHandler): void
    {
        $title = (string)($fieldArray['title'] ?? '');
        if ($table !== self::TABLE || $status !== 'new' || $title === '') {
            return;
        }

        // An empty field array skips the insert, as DataHandler::insertDB() needs a pid. Unlike null, it does not
        // break processDatamap_afterDatabaseOperations hooks that require an array, e.g. the core's CreateSiteConfiguration.
        $fieldArray = [];

        // Mautic splits tags at commas and removes tags starting with "-"; "#" is excluded as well
        if (strpbrk($title, ',#') !== false || str_starts_with($title, '-')) {
            GeneralUtility::makeInstance(TagSynchronizationNotifier::class)->addInvalidTagTitleMessage($title);
            return;
        }

        // Dirty way to create tags in Mautic
        $config = GeneralUtility::makeInstance(YamlConfiguration::class);
        // @extensionScannerIgnoreLine
        $baseUrl = $config->getBaseUrl();
        try {
            GeneralUtility::makeInstance(MauticHttpClient::class)->request(sprintf('%s/mtracking.gif?tags=%s', $baseUrl, rawurlencode($title)));
        } catch (GuzzleException $exception) {
            $host = parse_url($baseUrl, PHP_URL_HOST) ?: '';
            GeneralUtility::makeInstance(TagSynchronizationNotifier::class)
                ->addFlashMessage(TagSynchronizationError::fromException($exception, $host), true, $title);
            return;
        }

        // Synchronize tags to write the new tag with Mautic's ID as uid
        $tagRepository = GeneralUtility::makeInstance(TagRepository::class);
        $error = $tagRepository->synchronizeTags();
        if ($error instanceof TagSynchronizationError) {
            GeneralUtility::makeInstance(TagSynchronizationNotifier::class)->addFlashMessage($error, true);
            return;
        }

        $newTag = $tagRepository->findTagByTitle($title);
        if ($newTag === []) {
            GeneralUtility::makeInstance(TagSynchronizationNotifier::class)->addTagMissingInMauticMessage($title);
            return;
        }

        // Open the edit form of the synchronized record, whose uid is Mautic's ID
        // (see issue https://github.com/mautic/mautic-typo3/issues/82). EditDocumentController resolves new
        // records only via substNEWwithIDs_table, which the DataHandler fills on insert only.
        $dataHandler->substNEWwithIDs[$id] = $newTag['uid'];
        $dataHandler->substNEWwithIDs_table[$id] = self::TABLE;
    }
}
