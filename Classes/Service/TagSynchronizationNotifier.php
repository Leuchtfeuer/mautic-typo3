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

namespace Leuchtfeuer\Mautic\Service;

use Leuchtfeuer\Mautic\Domain\Model\Dto\TagSynchronizationError;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

class TagSynchronizationNotifier
{
    private const LANGUAGE_FILE = 'LLL:EXT:mautic/Resources/Private/Language/locallang_mod.xlf:';

    public function __construct(
        private readonly FlashMessageService $flashMessageService,
        private readonly LanguageServiceFactory $languageServiceFactory,
    ) {}

    public function getTitle(): string
    {
        return $this->translate('tags.error.title');
    }

    public function getMessage(TagSynchronizationError $error): string
    {
        return sprintf($this->translate($error->getMessageKey()), $error->host, $error->code);
    }

    public function getMessageWithoutHost(): string
    {
        return $this->translate('tags.error.notSynchronized');
    }

    public function addFlashMessage(TagSynchronizationError $error, bool $storeInSession, string $notCreatedTagTitle = ''): void
    {
        if ($notCreatedTagTitle === '') {
            $this->enqueue($this->getMessage($error), $this->getTitle(), $storeInSession);
            return;
        }

        $this->enqueue(
            sprintf($this->translate('tags.notCreated'), $notCreatedTagTitle) . ' ' . $this->getMessage($error),
            $this->translate('tags.notCreated.title'),
            $storeInSession
        );
    }

    public function addTagPossiblyCreatedMessage(TagSynchronizationError $error, string $tagTitle): void
    {
        $this->enqueue(
            sprintf($this->translate('tags.possiblyCreated'), $tagTitle) . ' ' . $this->getMessage($error),
            $this->getTitle(),
            true
        );
    }

    public function addTagMissingInMauticMessage(string $tagTitle): void
    {
        $this->enqueue(
            sprintf($this->translate('tags.missingInMautic'), $tagTitle),
            $this->translate('tags.notCreated.title'),
            true
        );
    }

    private function enqueue(string $message, string $title, bool $storeInSession): void
    {
        $this->flashMessageService->getMessageQueueByIdentifier()->enqueue(
            new FlashMessage($message, $title, ContextualFeedbackSeverity::ERROR, $storeInSession)
        );
    }

    private function translate(string $key): string
    {
        return $this->getLanguageService()->sL(self::LANGUAGE_FILE . $key);
    }

    private function getLanguageService(): LanguageService
    {
        return $this->languageServiceFactory->createFromUserPreferences($GLOBALS['BE_USER'] ?? null);
    }
}
