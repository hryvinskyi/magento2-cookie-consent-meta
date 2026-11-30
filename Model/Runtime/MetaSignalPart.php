<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Model\Runtime;

use Hryvinskyi\CookieConsent\Api\ConsentSettingsInterface;
use Hryvinskyi\CookieConsent\Api\RuntimePartInterface;
use Hryvinskyi\CookieConsentMeta\Model\Config\MetaSettingsInterface;
use Hryvinskyi\CookieConsentMeta\Model\Mode\ModePoolInterface;

/**
 * The runtime part that tells a Meta pixel on the page the visitor's choice, and its settings slice
 *
 * On the page whenever consent is managed and the Meta pixel is on for the store, in either mode. The slice is
 * exactly the keys the part accepts for the store's mode — the mode, the code of the category the pixel belongs to,
 * and what the mode adds (the library's address when the pixel loads with the page) — read from the store's
 * settings alone, so the page cache may share it.
 */
class MetaSignalPart implements RuntimePartInterface
{
    public const CODE = 'signal-meta';
    public const FILE_ID = 'Hryvinskyi_CookieConsentMeta::js/runtime/signal-meta.js';

    /**
     * @param ConsentSettingsInterface $consentSettings
     * @param MetaSettingsInterface $settings
     * @param ModePoolInterface $modes
     */
    public function __construct(
        private readonly ConsentSettingsInterface $consentSettings,
        private readonly MetaSettingsInterface $settings,
        private readonly ModePoolInterface $modes
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getCode(): string
    {
        return self::CODE;
    }

    /**
     * @inheritDoc
     */
    public function getFileId(): string
    {
        return self::FILE_ID;
    }

    /**
     * @inheritDoc
     */
    public function isActive(int $storeId): bool
    {
        return $this->consentSettings->isEnabled($storeId) && $this->settings->isEnabled($storeId);
    }

    /**
     * @inheritDoc
     *
     * @return array<string, string>
     */
    public function config(int $storeId): array
    {
        $mode = $this->settings->getMode($storeId);

        return [
            'mode' => $mode->value,
            'category' => $this->settings->getCategory($storeId),
        ] + $this->modes->get($mode)->slice($storeId);
    }
}
