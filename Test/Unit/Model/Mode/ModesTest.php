<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Test\Unit\Model\Mode;

use Hryvinskyi\CookieConsentMeta\Model\Config\MetaSettings;
use Hryvinskyi\CookieConsentMeta\Model\Mode\AdaptMode;
use Hryvinskyi\CookieConsentMeta\Model\Mode\GatedMode;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\CategoryCodeGrammarFake;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\ScopeConfigFake;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;

/**
 * Gated holds the pixel back and adds nothing to the slice; adapt holds nothing back and adds the library's
 * address, read from the asked store view
 */
class ModesTest extends TestCase
{
    public function testGatedHoldsThePixelBackAndAddsNothing(): void
    {
        $mode = new GatedMode();

        self::assertTrue($mode->holdsPixelBack());
        self::assertSame([], $mode->slice(1));
    }

    public function testAdaptHoldsNothingBackAndAddsTheStoreViewsLibraryAddress(): void
    {
        $scopeConfig = new ScopeConfigFake([
            MetaSettings::XML_PATH_LIBRARY => 'https://cdn.shop.example/fbevents.js',
        ]);
        $mode = new AdaptMode(new MetaSettings($scopeConfig, new CategoryCodeGrammarFake()));

        self::assertFalse($mode->holdsPixelBack());
        self::assertSame(['library' => 'https://cdn.shop.example/fbevents.js'], $mode->slice(7));
        self::assertSame([[MetaSettings::XML_PATH_LIBRARY, ScopeInterface::SCOPE_STORE, 7]], $scopeConfig->reads);
    }

    public function testAdaptAddsMetasOwnAddressWhenNoneIsSaved(): void
    {
        $mode = new AdaptMode(new MetaSettings(new ScopeConfigFake(), new CategoryCodeGrammarFake()));

        self::assertSame(['library' => 'https://connect.facebook.net/en_US/fbevents.js'], $mode->slice(1));
    }
}
