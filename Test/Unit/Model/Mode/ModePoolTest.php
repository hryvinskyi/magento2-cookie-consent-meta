<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Test\Unit\Model\Mode;

use Hryvinskyi\CookieConsentMeta\Model\Config\MetaMode;
use Hryvinskyi\CookieConsentMeta\Model\Config\MetaSettings;
use Hryvinskyi\CookieConsentMeta\Model\Mode\AdaptMode;
use Hryvinskyi\CookieConsentMeta\Model\Mode\GatedMode;
use Hryvinskyi\CookieConsentMeta\Model\Mode\ModeInterface;
use Hryvinskyi\CookieConsentMeta\Model\Mode\ModePool;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\CategoryCodeGrammarFake;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\ScopeConfigFake;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The pool answers the way declared for each mode, and refuses at once a set that is not one way for every mode
 */
class ModePoolTest extends TestCase
{
    public function testItAnswersTheWayDeclaredForEachMode(): void
    {
        $gated = new GatedMode();
        $adapt = new AdaptMode($this->settings());
        $pool = new ModePool(['adapt' => $adapt, 'gated' => $gated]);

        self::assertSame($gated, $pool->get(MetaMode::Gated));
        self::assertSame($adapt, $pool->get(MetaMode::Adapt));
    }

    /**
     * @param array<array-key, mixed> $modes
     */
    #[DataProvider('broken')]
    public function testASetThatIsNotOneWayForEveryModeIsRefused(array $modes, string $message): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage($message);

        new ModePool($modes);
    }

    /**
     * @return array<string, array{0: array<array-key, mixed>, 1: string}>
     */
    public static function broken(): array
    {
        $gated = new GatedMode();
        $adapt = new AdaptMode(
            new MetaSettings(new ScopeConfigFake(), new CategoryCodeGrammarFake())
        );

        return [
            'nothing declared' => [[], 'No way is declared for the Meta pixel mode "gated".'],
            'a mode missing' => [['gated' => $gated], 'No way is declared for the Meta pixel mode "adapt".'],
            'a key that is no mode' => [
                ['gated' => $gated, 'adapt' => $adapt, 'advanced' => $gated],
                'The Meta pixel mode "advanced" does not exist.',
            ],
            'a list instead of a map' => [[$gated, $adapt], 'The Meta pixel mode "0" does not exist.'],
            'an item that is no way' => [
                ['gated' => $gated, 'adapt' => 'adapt'],
                'The Meta pixel mode "adapt" is not a ' . ModeInterface::class . '.',
            ],
        ];
    }

    private function settings(): MetaSettings
    {
        return new MetaSettings(new ScopeConfigFake(), new CategoryCodeGrammarFake());
    }
}
