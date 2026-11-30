<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Model\Mode;

use Hryvinskyi\CookieConsentMeta\Model\Config\MetaSettingsInterface;

/**
 * The pixel loads with the page and adapts to the consent: no rule holds it back, and the storefront part loads the
 * pixel's library itself, from the address the store's settings name, ahead of the store's own snippet
 */
class AdaptMode implements ModeInterface
{
    /**
     * @param MetaSettingsInterface $settings
     */
    public function __construct(private readonly MetaSettingsInterface $settings)
    {
    }

    /**
     * @inheritDoc
     */
    public function holdsPixelBack(): bool
    {
        return false;
    }

    /**
     * @inheritDoc
     */
    public function slice(int $storeId): array
    {
        return ['library' => $this->settings->getLibrary($storeId)];
    }
}
