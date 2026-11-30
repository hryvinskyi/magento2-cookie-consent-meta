<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Model\Config;

/**
 * The Meta pixel settings of a store view
 *
 * A value can reach the configuration without passing the settings form (the command line, a deployment file,
 * another scope), so nothing read here is trusted: each answer is one the storefront part accepts, whatever was
 * stored. A category code is only checked against the category-code grammar; a code the store no longer has is
 * answered as it is, and the storefront denies what is mapped to it.
 */
interface MetaSettingsInterface
{
    /**
     * Whether the store puts the Meta pixel under consent and tells it the choice
     *
     * @param int $storeId
     * @return bool
     */
    public function isEnabled(int $storeId): bool;

    /**
     * Whether the pixel waits for its category (gated) or loads with the page and adapts to the consent (adapt)
     *
     * @param int $storeId
     * @return MetaMode
     */
    public function getMode(int $storeId): MetaMode;

    /**
     * The code of the category the Meta pixel belongs to
     *
     * @param int $storeId
     * @return string
     */
    public function getCategory(int $storeId): string;

    /**
     * The `https` address the storefront loads the pixel's library from when the pixel loads with the page
     *
     * @param int $storeId
     * @return string
     */
    public function getLibrary(int $storeId): string;
}
