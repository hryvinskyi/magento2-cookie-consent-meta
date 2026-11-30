<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Model\Config;

use Hryvinskyi\CookieConsent\Api\CategoryCodeGrammarInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Reads the Meta pixel settings of a store view, each value that no form checked replaced by its default
 *
 * A category code outside the category-code grammar reads as `marketing`; a mode that is not one of the two reads
 * as gated, which keeps the pixel off the page until its category is allowed; a library address that is not an
 * absolute `https` URL free of spaces, quotes, angle brackets and backslashes reads as the address Meta's base code
 * loads. Values are trimmed before they are checked.
 */
class MetaSettings implements MetaSettingsInterface
{
    public const XML_PATH_PREFIX = 'hryvinskyi_cookie_consent/meta/';
    public const XML_PATH_ENABLED = self::XML_PATH_PREFIX . 'enabled';
    public const XML_PATH_MODE = self::XML_PATH_PREFIX . 'mode';
    public const XML_PATH_CATEGORY = self::XML_PATH_PREFIX . 'category';
    public const XML_PATH_LIBRARY = self::XML_PATH_PREFIX . 'library';

    public const DEFAULT_CATEGORY = 'marketing';
    public const DEFAULT_LIBRARY = 'https://connect.facebook.net/en_US/fbevents.js';

    /** The storefront part's own test of a library address; a URL that also passes it is one the part accepts */
    private const ADDRESS = '#^https://[^\s"\'<>\\\\]+$#D';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param CategoryCodeGrammarInterface $grammar
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly CategoryCodeGrammarInterface $grammar
    ) {
    }

    /**
     * @inheritDoc
     */
    public function isEnabled(int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @inheritDoc
     */
    public function getMode(int $storeId): MetaMode
    {
        return MetaMode::tryFrom($this->text(self::XML_PATH_MODE, $storeId)) ?? MetaMode::Gated;
    }

    /**
     * @inheritDoc
     */
    public function getCategory(int $storeId): string
    {
        $code = $this->text(self::XML_PATH_CATEGORY, $storeId);

        return $this->grammar->isValid($code) ? $code : self::DEFAULT_CATEGORY;
    }

    /**
     * @inheritDoc
     */
    public function getLibrary(int $storeId): string
    {
        $address = $this->text(self::XML_PATH_LIBRARY, $storeId);
        $isUrl = filter_var($address, FILTER_VALIDATE_URL) !== false;

        return $isUrl && preg_match(self::ADDRESS, $address) === 1 ? $address : self::DEFAULT_LIBRARY;
    }

    /**
     * A text setting of the store view, trimmed; empty when nothing or no text is stored
     *
     * @param string $path
     * @param int $storeId
     * @return string
     */
    private function text(string $path, int $storeId): string
    {
        $value = $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);

        return is_string($value) ? trim($value) : '';
    }
}
