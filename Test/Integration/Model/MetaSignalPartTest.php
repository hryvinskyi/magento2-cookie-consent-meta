<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Test\Integration\Model;

use Hryvinskyi\CookieConsent\Api\RuntimeScriptInterface;
use Hryvinskyi\CookieConsentMeta\Model\Config\MetaSettings;
use Hryvinskyi\CookieConsentMeta\Model\Runtime\MetaSignalPart;
use Hryvinskyi\CookieConsentMeta\Test\Integration\Fixture\CacheTypeSwitch;
use Magento\Framework\View\ConfigInterface as ViewConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * The part is in the container's part pool: a store's runtime script carries it while consent is managed and the
 * Meta pixel is on, in either mode, and leaves it out while the Meta pixel is off
 *
 * The part's file stays out of the storefront theme's JavaScript bundles: the consent runtime file holds the part, so
 * a bundled copy would only be downloaded a second time.
 *
 * The consent core's cache type is switched on and emptied for each test and put back as it was, emptied again,
 * and each test assembles through an assembler of its own.
 */
#[AppArea('frontend')]
#[DbIsolation(true)]
class MetaSignalPartTest extends TestCase
{
    private const CONSENT_CACHE_TYPE = 'hryvinskyi_cookie_consent';
    private const CONSENT_ENABLED = 'hryvinskyi_cookie_consent/general/enabled';
    private const PART = '#parts\[([\'"])signal-meta\1\]#';

    /**
     * @var CacheTypeSwitch|null
     */
    private ?CacheTypeSwitch $consentCache = null;

    protected function setUp(): void
    {
        $this->consentCache = new CacheTypeSwitch(self::CONSENT_CACHE_TYPE);
    }

    protected function tearDown(): void
    {
        $this->consentCache?->restore();
        $this->consentCache = null;
    }

    #[Config(self::CONSENT_ENABLED, '1', ScopeInterface::SCOPE_STORE, 'default')]
    public function testTheRuntimeCarriesThePartWhileThePixelIsOn(): void
    {
        self::assertMatchesRegularExpression(self::PART, $this->script());
    }

    #[Config(self::CONSENT_ENABLED, '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(MetaSettings::XML_PATH_MODE, 'adapt', ScopeInterface::SCOPE_STORE, 'default')]
    public function testTheRuntimeCarriesThePartWhileThePixelLoadsWithThePage(): void
    {
        self::assertMatchesRegularExpression(self::PART, $this->script());
    }

    #[Config(self::CONSENT_ENABLED, '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(MetaSettings::XML_PATH_ENABLED, '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testTheRuntimeLeavesThePartOutWhileThePixelIsOff(): void
    {
        $script = $this->script();

        self::assertNotSame('', $script, 'The runtime is assembled without the part.');
        self::assertDoesNotMatchRegularExpression(self::PART, $script);
    }

    /**
     * The storefront theme's view configuration, which the platform's bundler reads, has an exclusion that covers
     * the part's file, as a file or through a directory that holds it
     */
    public function testThePartsFileIsKeptOutOfTheStorefrontThemesJavaScriptBundles(): void
    {
        $themes = Bootstrap::getObjectManager()->get(ViewConfigInterface::class);
        self::assertInstanceOf(ViewConfigInterface::class, $themes);
        $view = $themes->getViewConfig();
        $fileId = MetaSignalPart::FILE_ID;

        $excluded = in_array($fileId, $view->getExcludedFiles(), true);
        foreach ($view->getExcludedDir() as $directory) {
            $excluded = $excluded || (is_string($directory) && str_starts_with($fileId, $directory . '/'));
        }

        self::assertTrue($excluded, 'No bundle exclusion of the storefront theme covers ' . $fileId . '.');
    }

    /**
     * The default store view's runtime script, through an assembler of its own
     */
    private function script(): string
    {
        $objectManager = Bootstrap::getObjectManager();
        $assembler = $objectManager->create(RuntimeScriptInterface::class);
        self::assertInstanceOf(RuntimeScriptInterface::class, $assembler);
        $storeManager = $objectManager->get(StoreManagerInterface::class);
        self::assertInstanceOf(StoreManagerInterface::class, $storeManager);

        return $assembler->forStore((int) $storeManager->getDefaultStoreView()?->getId());
    }
}
