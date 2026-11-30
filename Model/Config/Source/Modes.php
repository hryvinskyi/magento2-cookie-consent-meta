<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Model\Config\Source;

use Hryvinskyi\CookieConsentMeta\Model\Config\MetaMode;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Phrase;

/**
 * The two ways of putting the Meta pixel under consent as options of the setting, gated first
 */
class Modes implements OptionSourceInterface
{
    /**
     * @inheritDoc
     *
     * @return list<array{value: string, label: Phrase}>
     */
    public function toOptionArray(): array
    {
        $labels = $this->labels();
        $options = [];
        foreach (MetaMode::cases() as $mode) {
            $options[] = ['value' => $mode->value, 'label' => $labels[$mode->value]];
        }

        return $options;
    }

    /**
     * What the person configuring reads for each mode, by the mode's value
     *
     * @return array{gated: Phrase, adapt: Phrase}
     */
    private function labels(): array
    {
        return [
            'gated' => __('Gated: the pixel loads only after its category is allowed'),
            'adapt' => __('Load and adapt: the pixel loads at once and is told the consent'),
        ];
    }
}
