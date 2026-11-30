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
 * The way each mode puts the Meta pixel under consent
 */
interface ModePoolInterface
{
    /**
     * The way of the given mode
     *
     * @param MetaMode $mode
     * @return ModeInterface
     */
    public function get(MetaMode $mode): ModeInterface;
}
