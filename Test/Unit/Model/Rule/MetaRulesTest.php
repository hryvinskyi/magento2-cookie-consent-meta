<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Test\Unit\Model\Rule;

use Hryvinskyi\CookieConsent\Api\Data\BlockingRuleDataInterface;
use Hryvinskyi\CookieConsent\Api\Data\RuleSourceDescriptionInterface;
use Hryvinskyi\CookieConsentMeta\Model\Config\MetaSettings;
use Hryvinskyi\CookieConsentMeta\Model\Mode\AdaptMode;
use Hryvinskyi\CookieConsentMeta\Model\Mode\GatedMode;
use Hryvinskyi\CookieConsentMeta\Model\Mode\ModePool;
use Hryvinskyi\CookieConsentMeta\Model\Rule\MetaRules;
use Hryvinskyi\CookieConsentMeta\Model\Rule\MetaRulesDescription;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\BlockingRuleDataFactoryFake;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\CategoryCodeGrammarFake;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\RulePatternFactoryFake;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\RuleSourceDescriptionFactoryFake;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\ScopeConfigFake;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Meta's rules hold the pixel's library and snippet off the page behind the configured category while the Meta
 * pixel is on in the gated mode, and nothing while it is off or loads with the page; the source says so in its own
 * words in each state
 */
class MetaRulesTest extends TestCase
{
    private const SNIPPET = "!function(f,b,e,v,n,t,s)\n  {if(f.fbq)return;n=f.fbq=function(){n.callMethod?\n"
        . "  n.callMethod.apply(n,arguments):n.queue.push(arguments)};\n"
        . "  if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';\n"
        . "  n.queue=[];t=b.createElement(e);t.async=!0;\n"
        . "  t.src=v;s=b.getElementsByTagName(e)[0];\n"
        . "  s.parentNode.insertBefore(t,s)}(window, document,'script',\n"
        . "  'https://connect.facebook.net/en_US/fbevents.js');\n"
        . "  fbq('init', '123456789');\n  fbq('track', 'PageView');";

    public function testItsCodeIsMetaInTheCategoryCodeGrammar(): void
    {
        $code = $this->source([])->getCode();

        self::assertSame('meta', $code);
        self::assertTrue((new CategoryCodeGrammarFake())->isValid($code));
    }

    public function testWithThePixelOnTheLibraryAndTheSnippetAreHeldBackBehindTheConfiguredCategory(): void
    {
        $rules = $this->source(['enabled' => '1', 'category' => 'statistics'])->rules(1);

        self::assertSame(
            [
                ['script_src', 'connect.facebook.net/en_US/fbevents.js', 'statistics', 'Meta pixel library'],
                [
                    'script_inline',
                    "f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';",
                    'statistics',
                    'Meta pixel snippet',
                ],
                ['script_inline', 'fbq(', 'statistics', 'Meta pixel event'],
            ],
            $this->summary($rules)
        );
    }

    public function testTheDefaultCategoryIsMarketingAndABrokenOneReadsAsIt(): void
    {
        $default = $this->source(['enabled' => '1'])->rules(1);
        $broken = $this->source(['enabled' => '1', 'category' => 'Not A Code'])->rules(1);

        self::assertSame(['marketing', 'marketing', 'marketing'], $this->categories($default));
        self::assertSame(['marketing', 'marketing', 'marketing'], $this->categories($broken));
    }

    public function testTheRulesRecogniseTheLibraryAndTheSnippetMetaPublishes(): void
    {
        [$library, $snippet, $event] = $this->source(['enabled' => '1'])->rules(1);

        self::assertTrue($library->getPattern()->matches('https://connect.facebook.net/en_US/fbevents.js'));
        self::assertTrue($library->getPattern()->matches('//connect.facebook.net/en_US/fbevents.js?v=2.9.1'));
        self::assertTrue($snippet->getPattern()->matches(self::SNIPPET));
        self::assertTrue($event->getPattern()->matches(self::SNIPPET));
        $minified = "!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){"
            . "n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};"
            . "if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];"
            . "t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];"
            . "s.parentNode.insertBefore(t,s)}(window,document,'script',"
            . "'https://connect.facebook.net/en_US/fbevents.js');";
        self::assertTrue($snippet->getPattern()->matches($minified), 'a snippet with no call of its own is held');
        self::assertFalse($event->getPattern()->matches($minified));
    }

    #[DataProvider('heldCalls')]
    public function testASeparateInlineScriptThatCallsThePixelIsHeldBackWithTheSnippet(string $text): void
    {
        [, , $event] = $this->source(['enabled' => '1', 'category' => 'statistics'])->rules(1);

        self::assertTrue($event->getPattern()->matches($text), $text);
        self::assertSame('statistics', $event->getCategoryCode());
        self::assertSame('Meta pixel event', $event->getLabel());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function heldCalls(): array
    {
        return [
            'a purchase event' => ["fbq('track', 'Purchase', {value: 12.5, currency: 'EUR'});"],
            'double quotes' => ['fbq("track", "Purchase", {value: 12.5, currency: "EUR"});'],
            'a custom event' => ["fbq('trackCustom', 'Quiz');"],
            'after other statements' => ["var total = 3; fbq('track', 'AddToCart');"],
            'a call in a callback' => ["button.onclick = function () { window.fbq('track', 'Lead'); };"],
            'an identifier that ends in the same letters' => ["myfbq('track', 'Lead');"],
        ];
    }

    #[DataProvider('untouchedScripts')]
    public function testAnInlineScriptWithoutTheCallIsNotHeldBack(string $text): void
    {
        foreach ($this->source(['enabled' => '1'])->rules(1) as $rule) {
            self::assertFalse($rule->getPattern()->matches($text), $rule->getLabel() . ': ' . $text);
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function untouchedScripts(): array
    {
        return [
            'an identifier that merely starts with the letters' => ["window.fbqueue(1); fbqueue('x');"],
            'the letters without a call' => ["var fbq = window.fbq || null;"],
            'a call with a space before the parenthesis' => ["fbq ('track', 'Lead');"],
            'a script of another kind' => ["document.title = 'Shop'; console.log(1);"],
        ];
    }

    public function testTheRulesLeaveOtherScriptsAlone(): void
    {
        [$library, $snippet] = $this->source(['enabled' => '1'])->rules(1);

        $addresses = [
            'https://connect.facebook.net/en_US/sdk.js',
            'https://connect.facebook.net/en_US/all.js',
            'https://www.facebook.com/tr?id=1&ev=PageView',
            'https://tracker.example/pixel.js',
            '/static/version1/frontend/theme/en_US/js/fbevents.js',
        ];
        foreach ($addresses as $address) {
            self::assertFalse($library->getPattern()->matches($address), $address);
        }
        $texts = [
            "window.queue = window.queue || []; function track(){queue.push(arguments);}",
            "var n = {}; n.push = n; n.loaded = true;",
            "if(!f._fbq)f._fbq=n;",
        ];
        foreach ($texts as $text) {
            self::assertFalse($snippet->getPattern()->matches($text), $text);
        }
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('noRules')]
    public function testNoRuleIsReturnedWhileTheMetaPixelIsOff(array $fields): void
    {
        self::assertSame([], $this->source($fields)->rules(1));
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function noRules(): array
    {
        return [
            'saved off' => [['enabled' => '0', 'category' => 'marketing']],
            'nothing saved' => [[]],
            'off in the adapt mode' => [['enabled' => '0', 'mode' => 'adapt']],
        ];
    }

    #[DataProvider('adapting')]
    public function testNoRuleIsReturnedWhileThePixelLoadsWithThePageAndAdapts(string $category): void
    {
        self::assertSame([], $this->source(['enabled' => '1', 'mode' => 'adapt', 'category' => $category])->rules(1));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function adapting(): array
    {
        return [
            'the shipped category' => ['marketing'],
            'a merchant\'s own category' => ['statistics'],
        ];
    }

    #[DataProvider('gating')]
    public function testTheGatedModeAndAModeNoFormCheckedBothHoldThePixelBack(string $mode): void
    {
        self::assertCount(3, $this->source(['enabled' => '1', 'mode' => $mode])->rules(1));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function gating(): array
    {
        return [
            'gated' => ['gated'],
            'another word' => ['advanced'],
            'empty' => [''],
        ];
    }

    public function testInTheGatedModeTheSourceIsHeldBackUntilThePixelsCategory(): void
    {
        $description = $this->source(['enabled' => '1', 'mode' => 'gated', 'category' => 'statistics'])->describe(1);

        self::assertSame(
            [
                'Meta pixel',
                'held_back',
                'statistics',
                "The pixel is gated: its snippet, its library and the page's calls of it wait until the visitor"
                    . ' allows its category.',
                [
                    'connect.facebook.net/en_US/fbevents.js',
                    'f._fbq=n;n.push=n;n.loaded=!0;n.version=\'2.0\';',
                    'fbq(',
                ],
                '',
            ],
            $this->described($description)
        );
    }

    public function testInTheAdaptModeThePixelIsPassedThroughAndHowItWorksSaysSo(): void
    {
        $description = $this->source(['enabled' => '1', 'mode' => 'adapt', 'category' => 'statistics'])->describe(1);

        self::assertSame(
            [
                'Meta pixel',
                'passed_through',
                '',
                "The pixel loads with the page and is told the visitor's choice; it is not held back here.",
            ],
            array_slice($this->described($description), 0, 4)
        );
        self::assertSame(
            "The Meta pixel is not held back here: it loads with the page and is told the visitor's choice.",
            $description->getHowItWorks()
        );
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('noRules')]
    public function testWhileThePixelIsOffTheSourceIsOff(array $fields): void
    {
        $description = $this->source($fields)->describe(1);

        self::assertSame(
            ['Meta pixel', 'off', '', 'The Meta pixel is switched off for this store view.'],
            array_slice($this->described($description), 0, 4)
        );
        self::assertSame('', $description->getHowItWorks());
    }

    /**
     * @param array<string, string> $fields each field of the group to its stored value
     */
    private function source(array $fields): MetaRules
    {
        $values = [];
        foreach ($fields as $field => $value) {
            $values[MetaSettings::XML_PATH_PREFIX . $field] = $value;
        }

        $settings = new MetaSettings(new ScopeConfigFake($values), new CategoryCodeGrammarFake());
        $modes = new ModePool(['gated' => new GatedMode(), 'adapt' => new AdaptMode($settings)]);

        return new MetaRules(
            $settings,
            $modes,
            new RulePatternFactoryFake(),
            new BlockingRuleDataFactoryFake(),
            new MetaRulesDescription($settings, $modes, new RuleSourceDescriptionFactoryFake())
        );
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string, 4: list<string>, 5: string}
     */
    private function described(RuleSourceDescriptionInterface $description): array
    {
        return [
            $description->getLabel(),
            $description->getStatus()->value,
            $description->getCategoryCode(),
            $description->getReason(),
            $description->getAddresses(),
            $description->getHowItWorks(),
        ];
    }

    /**
     * @param list<BlockingRuleDataInterface> $rules
     * @return list<array{0: string, 1: string, 2: string, 3: string}>
     */
    private function summary(array $rules): array
    {
        return array_map(
            static fn (BlockingRuleDataInterface $rule): array => [
                $rule->getPattern()->getTarget()->value,
                $rule->getPattern()->getValue(),
                $rule->getCategoryCode(),
                $rule->getLabel(),
            ],
            $rules
        );
    }

    /**
     * @param list<BlockingRuleDataInterface> $rules
     * @return list<string>
     */
    private function categories(array $rules): array
    {
        return array_map(static fn (BlockingRuleDataInterface $rule): string => $rule->getCategoryCode(), $rules);
    }
}
