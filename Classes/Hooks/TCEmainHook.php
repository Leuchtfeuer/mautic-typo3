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
use TYPO3\CMS\Core\Utility\MathUtility;

class TCEmainHook
{
    private const TABLE = 'tx_mautic_domain_model_tag';

    /**
     * Create new tags in Mautic before TYPO3 writes anything. The TYPO3 record is written only by the
     * synchronization, so it gets Mautic's ID as uid; the DataHandler skips the incoming record.
     *
     * @param array<string, mixed>|null $incomingFieldArray
     */
    public function processDatamap_preProcessFieldArray(?array &$incomingFieldArray, string $table, string|int $id, DataHandler $dataHandler): void
    {
        // Field evaluation (trim, required) runs only after this hook
        $title = trim((string)($incomingFieldArray['title'] ?? ''));
        if ($table !== self::TABLE || MathUtility::canBeInterpretedAsInteger($id) || $title === '') {
            return;
        }

        $incomingFieldArray = null;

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
