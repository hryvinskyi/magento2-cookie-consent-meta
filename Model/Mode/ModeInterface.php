<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Model\Mode;

/**
 * What one way of putting the Meta pixel under consent asks of the server
 */
interface ModeInterface
{
    /**
     * Whether blocking rules hold the pixel off the page until its category is allowed
     *
     * @return bool
     */
    public function holdsPixelBack(): bool;

    /**
     * The keys this way adds to the storefront part's slice, beyond the mode and the category
     *
     * Plain text values the part accepts, read from the store's settings alone.
     *
     * @param int $storeId
     * @return array<string, string>
     */
    public function slice(int $storeId): array;
}
