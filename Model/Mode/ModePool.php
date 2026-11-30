<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Model\Mode;

use Hryvinskyi\CookieConsentMeta\Model\Config\MetaMode;

/**
 * The ways of the modes, one item of the `modes` argument per mode, keyed by the mode's value
 *
 * The set is checked whole when the pool is built: an item keyed by anything but a mode, an item that is not a way,
 * or a mode without an item fails at once, so a wiring mistake never reaches a page as a pixel nobody gates.
 */
class ModePool implements ModePoolInterface
{
    /**
     * @var array<string, ModeInterface>
     */
    private readonly array $modes;

    /**
     * @param array<array-key,mixed> $modes each mode's value to its way
     * @throws \LogicException the argument is not one way for every mode
     */
    public function __construct(array $modes = [])
    {
        $checked = [];
        foreach ($modes as $value => $mode) {
            if (!is_string($value) || MetaMode::tryFrom($value) === null) {
                throw new \LogicException('The Meta pixel mode "' . $value . '" does not exist.');
            }
            if (!$mode instanceof ModeInterface) {
                throw new \LogicException(
                    'The Meta pixel mode "' . $value . '" is not a ' . ModeInterface::class . '.'
                );
            }
            $checked[$value] = $mode;
        }
        foreach (MetaMode::cases() as $case) {
            if (!isset($checked[$case->value])) {
                throw new \LogicException('No way is declared for the Meta pixel mode "' . $case->value . '".');
            }
        }
        $this->modes = $checked;
    }

    /**
     * @inheritDoc
     */
    public function get(MetaMode $mode): ModeInterface
    {
        return $this->modes[$mode->value]
            ?? throw new \LogicException('No way is declared for the Meta pixel mode "' . $mode->value . '".');
    }
}
