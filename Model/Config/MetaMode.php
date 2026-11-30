<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Model\Config;

/**
 * How a store puts the Meta pixel under consent
 *
 * Gated: the storefront holds the pixel's snippet, its library and the page's calls of the pixel back until the
 * visitor allows the pixel's category. Adapt: the storefront loads the pixel's library with the page, ahead of the
 * store's own snippet, and tells the pixel the consent before the snippet initialises it.
 */
enum MetaMode: string
{
    case Gated = 'gated';
    case Adapt = 'adapt';
}
