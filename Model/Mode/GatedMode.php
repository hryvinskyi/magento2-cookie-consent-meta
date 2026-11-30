<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Model\Mode;

/**
 * The pixel is held off the page by blocking rules until its category is allowed; the storefront part only tells
 * a pixel that is already there, so its slice needs nothing more
 */
class GatedMode implements ModeInterface
{
    /**
     * @inheritDoc
     */
    public function holdsPixelBack(): bool
    {
        return true;
    }

    /**
     * @inheritDoc
     */
    public function slice(int $storeId): array
    {
        return [];
    }
}
