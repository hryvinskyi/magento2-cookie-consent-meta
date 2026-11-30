<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Model\Catalog;

use Hryvinskyi\CookieConsent\Api\Data\StorageKind;
use Hryvinskyi\CookieConsent\Api\KnownTrackerFactoryInterface;
use Hryvinskyi\CookieConsent\Api\KnownTrackerSourceInterface;

/**
 * The first-party cookies the Meta pixel writes on a store's own domain
 *
 * The browser identifier and the ad click identifier the pixel keeps for measuring and attributing advertising,
 * both suggested for `marketing`; neither is required, because the store works without them. Cookies Meta writes
 * on its own domains are not here: a store cannot declare or remove them.
 */
class MetaTrackers implements KnownTrackerSourceInterface
{
    public const CODE = 'meta';
    private const LABEL = 'Meta';
    private const PROVIDER = 'Meta';
    private const PROVIDER_URL = 'https://www.facebook.com/privacy/policy';
    private const MARKETING = 'marketing';

    /**
     * The entries: pattern, storage kind, category code, purpose phrase, retention phrase
     *
     * @var list<array{0: string, 1: StorageKind, 2: string, 3: string, 4: string}>
     */
    private const TRACKERS = [
        [
            '_fbp',
            StorageKind::Cookie,
            self::MARKETING,
            'Identifies the browser, to measure and attribute the advertising of the Meta pixel.',
            'Persistent',
        ],
        [
            '_fbc',
            StorageKind::Cookie,
            self::MARKETING,
            'Keeps the identifier of a click on a Meta ad, to attribute the conversions it leads to.',
            'Persistent',
        ],
    ];

    /**
     * @param KnownTrackerFactoryInterface $factory
     */
    public function __construct(private readonly KnownTrackerFactoryInterface $factory)
    {
    }

    /**
     * @inheritDoc
     */
    public function getCode(): string
    {
        return self::CODE;
    }

    /**
     * @inheritDoc
     */
    public function getLabel(): string
    {
        return self::LABEL;
    }

    /**
     * @inheritDoc
     */
    public function trackers(): array
    {
        $entries = [];
        foreach (self::TRACKERS as [$pattern, $kind, $categoryCode, $purpose, $retention]) {
            $entries[] = $this->factory->create(
                $pattern,
                $kind,
                $categoryCode,
                self::PROVIDER,
                self::PROVIDER_URL,
                $purpose,
                $retention,
                false
            );
        }

        return $entries;
    }
}
