<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Test\Unit\Model\Config\Source;

use Hryvinskyi\CookieConsentMeta\Model\Config\MetaMode;
use Hryvinskyi\CookieConsentMeta\Model\Config\Source\Modes;
use PHPUnit\Framework\TestCase;

/**
 * The mode setting offers the two implementations, gated first, each by the value the settings reader knows and
 * with a label of its own
 */
class ModesTest extends TestCase
{
    public function testItOffersGatedThenAdaptWithALabelEach(): void
    {
        $options = (new Modes())->toOptionArray();

        self::assertSame(['gated', 'adapt'], array_column($options, 'value'));
        $labels = [];
        foreach ($options as $option) {
            self::assertInstanceOf(MetaMode::class, MetaMode::tryFrom($option['value']));
            $labels[] = (string) $option['label'];
        }
        self::assertSame(
            [
                'Gated: the pixel loads only after its category is allowed',
                'Load and adapt: the pixel loads at once and is told the consent',
            ],
            $labels
        );
    }
}
