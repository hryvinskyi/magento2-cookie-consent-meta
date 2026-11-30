<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Test\Unit\Model\Runtime;

use Hryvinskyi\CookieConsentMeta\Model\Config\MetaSettings;
use Hryvinskyi\CookieConsentMeta\Model\Mode\AdaptMode;
use Hryvinskyi\CookieConsentMeta\Model\Mode\GatedMode;
use Hryvinskyi\CookieConsentMeta\Model\Mode\ModePool;
use Hryvinskyi\CookieConsentMeta\Model\Runtime\MetaSignalPart;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\CategoryCodeGrammarFake;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\ConsentSettingsFake;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\ScopeConfigFake;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The part names its own file, is on the page when consent is managed and the Meta pixel is on in either mode, and
 * its slice is the mode, the category and what the mode adds, read from the asked store's settings alone
 */
class MetaSignalPartTest extends TestCase
{
    public function testItIsTheMetaSignalFileOfThisModule(): void
    {
        $part = $this->part([], []);

        self::assertSame('signal-meta', $part->getCode());
        self::assertSame('Hryvinskyi_CookieConsentMeta::js/runtime/signal-meta.js', $part->getFileId());
    }

    /**
     * @param list<int> $coreOffIn
     * @param array<string, string> $values
     */
    #[DataProvider('activity')]
    public function testItIsOnThePageOnlyWhenTheCoreAndTheAdapterAreOn(
        array $coreOffIn,
        array $values,
        bool $active
    ): void {
        self::assertSame($active, $this->part($coreOffIn, $values)->isActive(3));
    }

    /**
     * @return array<string, array{0: list<int>, 1: array<string, string>, 2: bool}>
     */
    public static function activity(): array
    {
        $on = [MetaSettings::XML_PATH_ENABLED => '1'];
        $adapting = [MetaSettings::XML_PATH_ENABLED => '1', MetaSettings::XML_PATH_MODE => 'adapt'];

        return [
            'both on' => [[], $on, true],
            'both on, the pixel loading with the page' => [[], $adapting, true],
            'the core off for the store, the pixel loading with the page' => [[3], $adapting, false],
            'the adapter off' => [[], [MetaSettings::XML_PATH_ENABLED => '0'], false],
            'the adapter never saved' => [[], [], false],
            'the core off for the store' => [[3], $on, false],
            'the core off for another store' => [[4], $on, true],
        ];
    }

    public function testTheGatedSliceHoldsTheModeAndTheCategoryAlone(): void
    {
        $config = $this->part([], [
            MetaSettings::XML_PATH_MODE => 'gated',
            MetaSettings::XML_PATH_CATEGORY => 'statistics',
            MetaSettings::XML_PATH_LIBRARY => 'https://cdn.shop.example/fbevents.js',
        ])->config(1);

        self::assertSame(['mode' => 'gated', 'category' => 'statistics'], $config);
    }

    public function testTheAdaptSliceAddsTheLibrarysAddress(): void
    {
        $config = $this->part([], [
            MetaSettings::XML_PATH_MODE => 'adapt',
            MetaSettings::XML_PATH_CATEGORY => 'statistics',
            MetaSettings::XML_PATH_LIBRARY => 'https://cdn.shop.example/fbevents.js',
        ])->config(1);

        self::assertSame(
            ['mode' => 'adapt', 'category' => 'statistics', 'library' => 'https://cdn.shop.example/fbevents.js'],
            $config
        );
    }

    public function testTheSliceOfAStoreWithNothingSavedIsGatedInMarketing(): void
    {
        self::assertSame(['mode' => 'gated', 'category' => 'marketing'], $this->part([], [])->config(1));
    }

    public function testTheAdaptSliceOfAStoreWithNoAddressSavedLoadsMetasLibrary(): void
    {
        self::assertSame(
            ['mode' => 'adapt', 'category' => 'marketing', 'library' => MetaSettings::DEFAULT_LIBRARY],
            $this->part([], [MetaSettings::XML_PATH_MODE => 'adapt'])->config(1)
        );
    }

    public function testTheSliceIsReadFromTheAskedStoreViewOnly(): void
    {
        $scopeConfig = new ScopeConfigFake([
            MetaSettings::XML_PATH_ENABLED => '1',
            MetaSettings::XML_PATH_MODE => 'adapt',
        ]);
        $settings = new MetaSettings($scopeConfig, new CategoryCodeGrammarFake());
        $part = new MetaSignalPart(new ConsentSettingsFake(), $settings, $this->modes($settings));

        $part->config(7);

        self::assertNotEmpty($scopeConfig->reads);
        foreach ($scopeConfig->reads as [$path, $scope, $code]) {
            self::assertStringStartsWith(MetaSettings::XML_PATH_PREFIX, $path);
            self::assertSame([ScopeInterface::SCOPE_STORE, 7], [$scope, $code], $path);
        }
    }

    /**
     * @param list<int> $coreOffIn
     * @param array<string, string> $values
     */
    private function part(array $coreOffIn, array $values): MetaSignalPart
    {
        $settings = new MetaSettings(new ScopeConfigFake($values), new CategoryCodeGrammarFake());

        return new MetaSignalPart(new ConsentSettingsFake($coreOffIn), $settings, $this->modes($settings));
    }

    private function modes(MetaSettings $settings): ModePool
    {
        return new ModePool(['gated' => new GatedMode(), 'adapt' => new AdaptMode($settings)]);
    }
}
