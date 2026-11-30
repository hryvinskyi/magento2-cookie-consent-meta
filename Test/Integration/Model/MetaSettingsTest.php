<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Test\Integration\Model;

use Hryvinskyi\CookieConsentMeta\Model\Config\MetaMode;
use Hryvinskyi\CookieConsentMeta\Model\Config\MetaSettings;
use Hryvinskyi\CookieConsentMeta\Model\Config\MetaSettingsInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * The container's settings reader is this module's, reads the shipped defaults of a store view (the gated mode and
 * Meta's library address among them), and reads a store view's own value over them
 */
class MetaSettingsTest extends TestCase
{
    private const OWN_LIBRARY = 'https://cdn.shop.example/fbevents.js';
    private const PLAIN_HTTP_LIBRARY = 'http://cdn.shop.example/fbevents.js';

    public function testTheShippedDefaultsAreTheDocumentedOnes(): void
    {
        $settings = $this->settings();
        $storeId = $this->storeId();

        self::assertInstanceOf(MetaSettings::class, $settings);
        self::assertTrue($settings->isEnabled($storeId));
        self::assertSame(MetaMode::Gated, $settings->getMode($storeId));
        self::assertSame('marketing', $settings->getCategory($storeId));
        self::assertSame('https://connect.facebook.net/en_US/fbevents.js', $settings->getLibrary($storeId));
    }

    #[Config(MetaSettings::XML_PATH_MODE, 'adapt', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(MetaSettings::XML_PATH_LIBRARY, self::OWN_LIBRARY, ScopeInterface::SCOPE_STORE, 'default')]
    public function testAStoreViewsOwnModeAndLibraryAreRead(): void
    {
        $settings = $this->settings();
        $storeId = $this->storeId();

        self::assertSame(MetaMode::Adapt, $settings->getMode($storeId));
        self::assertSame(self::OWN_LIBRARY, $settings->getLibrary($storeId));
    }

    #[Config(MetaSettings::XML_PATH_MODE, 'advanced', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(MetaSettings::XML_PATH_LIBRARY, self::PLAIN_HTTP_LIBRARY, ScopeInterface::SCOPE_STORE, 'default')]
    public function testAnUnknownModeReadsAsGatedAndAPlainHttpLibraryAsMetasOwn(): void
    {
        $settings = $this->settings();
        $storeId = $this->storeId();

        self::assertSame(MetaMode::Gated, $settings->getMode($storeId));
        self::assertSame(MetaSettings::DEFAULT_LIBRARY, $settings->getLibrary($storeId));
    }

    #[Config(MetaSettings::XML_PATH_CATEGORY, 'statistics', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAStoreViewsOwnCategoryIsRead(): void
    {
        self::assertSame('statistics', $this->settings()->getCategory($this->storeId()));
    }

    #[Config(MetaSettings::XML_PATH_CATEGORY, 'Not A Code', ScopeInterface::SCOPE_STORE, 'default')]
    public function testABrokenCategoryFallsBackToMarketing(): void
    {
        self::assertSame('marketing', $this->settings()->getCategory($this->storeId()));
    }

    #[Config(MetaSettings::XML_PATH_ENABLED, '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAStoreViewCanSwitchThePixelOff(): void
    {
        self::assertFalse($this->settings()->isEnabled($this->storeId()));
    }

    private function settings(): MetaSettingsInterface
    {
        $settings = Bootstrap::getObjectManager()->get(MetaSettingsInterface::class);
        self::assertInstanceOf(MetaSettingsInterface::class, $settings);

        return $settings;
    }

    private function storeId(): int
    {
        $storeManager = Bootstrap::getObjectManager()->get(StoreManagerInterface::class);
        self::assertInstanceOf(StoreManagerInterface::class, $storeManager);

        return (int) $storeManager->getDefaultStoreView()?->getId();
    }
}
