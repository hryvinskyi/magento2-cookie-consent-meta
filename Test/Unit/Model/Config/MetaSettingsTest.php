<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Test\Unit\Model\Config;

use Hryvinskyi\CookieConsentMeta\Model\Config\MetaMode;
use Hryvinskyi\CookieConsentMeta\Model\Config\MetaSettings;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\CategoryCodeGrammarFake;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\ScopeConfigFake;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The settings reader answers what was saved when a form would have accepted it, and the setting's default for
 * anything else
 */
class MetaSettingsTest extends TestCase
{
    public function testSavedValuesAreReadAsSaved(): void
    {
        $settings = $this->settings([
            'enabled' => '1',
            'mode' => 'adapt',
            'category' => 'statistics',
            'library' => 'https://cdn.shop.example/meta/fbevents.js?v=2',
        ]);

        self::assertTrue($settings->isEnabled(1));
        self::assertSame(MetaMode::Adapt, $settings->getMode(1));
        self::assertSame('statistics', $settings->getCategory(1));
        self::assertSame('https://cdn.shop.example/meta/fbevents.js?v=2', $settings->getLibrary(1));
    }

    public function testNothingSavedReadsAsOffGatedInMarketingWithMetasLibrary(): void
    {
        $settings = $this->settings([]);

        self::assertFalse($settings->isEnabled(1));
        self::assertSame(MetaMode::Gated, $settings->getMode(1));
        self::assertSame('marketing', $settings->getCategory(1));
        self::assertSame('https://connect.facebook.net/en_US/fbevents.js', $settings->getLibrary(1));
    }

    public function testBothModesAreReadAndTrimmed(): void
    {
        self::assertSame(MetaMode::Gated, $this->settings(['mode' => 'gated'])->getMode(1));
        self::assertSame(MetaMode::Adapt, $this->settings(['mode' => " adapt\n"])->getMode(1));
    }

    #[DataProvider('notModes')]
    public function testAModeThatIsNotOneOfTheTwoReadsAsGated(mixed $stored): void
    {
        self::assertSame(MetaMode::Gated, $this->settings(['mode' => $stored])->getMode(1));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function notModes(): array
    {
        return [
            'empty' => [''],
            'another word' => ['advanced'],
            'upper case' => ['ADAPT'],
            'not text' => [['adapt']],
            'a number' => [1],
            'a flag' => [true],
        ];
    }

    public function testALibraryAddressIsTrimmed(): void
    {
        self::assertSame(
            'https://cdn.shop.example/fbevents.js',
            $this->settings(['library' => "  https://cdn.shop.example/fbevents.js\n"])->getLibrary(1)
        );
    }

    #[DataProvider('notLibraryAddresses')]
    public function testALibraryAddressThatIsNotAPlainHttpsUrlReadsAsMetasOwn(mixed $stored): void
    {
        self::assertSame(
            MetaSettings::DEFAULT_LIBRARY,
            $this->settings(['library' => $stored])->getLibrary(1)
        );
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function notLibraryAddresses(): array
    {
        return [
            'empty' => [''],
            'plain http' => ['http://connect.facebook.net/en_US/fbevents.js'],
            'no scheme' => ['//connect.facebook.net/en_US/fbevents.js'],
            'a path' => ['/js/fbevents.js'],
            'another scheme' => ['javascript:alert(1)'],
            'a data address' => ['data:text/javascript,alert(1)'],
            'no host' => ['https://'],
            'a space inside' => ['https://cdn.shop.example/fb events.js'],
            'a double quote' => ['https://cdn.shop.example/a.js"onload="x'],
            'a single quote' => ["https://cdn.shop.example/a.js'x"],
            'an angle bracket' => ['https://cdn.shop.example/a.js<script>'],
            'a backslash' => ['https://cdn.shop.example\\a.js'],
            'a character outside ASCII' => ["https://cdn.shop.example/\u{00A0}a.js"],
            'a line break inside' => ["https://cdn.shop.example/\na.js"],
            'not text' => [['https://cdn.shop.example/a.js']],
            'a number' => [7],
        ];
    }

    public function testTheSwitchIsOffWhenSavedOff(): void
    {
        self::assertFalse($this->settings(['enabled' => '0'])->isEnabled(1));
    }

    #[DataProvider('notCategoryCodes')]
    public function testACategoryThatIsNotACategoryCodeReadsAsMarketing(mixed $stored): void
    {
        self::assertSame('marketing', $this->settings(['category' => $stored])->getCategory(1));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function notCategoryCodes(): array
    {
        return [
            'empty' => [''],
            'only spaces' => ['   '],
            'upper case' => ['Marketing'],
            'a leading digit' => ['1marketing'],
            'a space inside' => ['market ing'],
            'a hyphen' => ['ad-storage'],
            'too long' => [str_repeat('a', 33)],
            'not text' => [['statistics']],
            'a number' => [7],
            'a flag' => [true],
            'a line break after' => ["statistics\nx"],
        ];
    }

    public function testACategoryCodeIsTrimmedAndOneTheStoreMayNotHaveIsKept(): void
    {
        self::assertSame('statistics', $this->settings(['category' => "  statistics\n"])->getCategory(1));
        self::assertSame('gone', $this->settings(['category' => 'gone'])->getCategory(1));
    }

    public function testEveryReadIsOfTheAskedStoreView(): void
    {
        $scopeConfig = new ScopeConfigFake(['hryvinskyi_cookie_consent/meta/enabled' => '1']);
        $settings = new MetaSettings($scopeConfig, new CategoryCodeGrammarFake());

        $settings->isEnabled(7);
        $settings->getMode(7);
        $settings->getCategory(7);
        $settings->getLibrary(7);

        self::assertCount(4, $scopeConfig->reads);
        foreach ($scopeConfig->reads as [$path, $scope, $code]) {
            self::assertStringStartsWith(MetaSettings::XML_PATH_PREFIX, $path);
            self::assertSame([ScopeInterface::SCOPE_STORE, 7], [$scope, $code], $path);
        }
    }

    /**
     * @param array<string, mixed> $fields each field of the group to its stored value
     */
    private function settings(array $fields): MetaSettings
    {
        $values = [];
        foreach ($fields as $field => $value) {
            $values[MetaSettings::XML_PATH_PREFIX . $field] = $value;
        }

        return new MetaSettings(new ScopeConfigFake($values), new CategoryCodeGrammarFake());
    }
}
