<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Test\Unit\Model\Catalog;

use Hryvinskyi\CookieConsent\Api\Data\KnownTrackerInterface;
use Hryvinskyi\CookieConsent\Api\Data\StorageKind;
use Hryvinskyi\CookieConsentMeta\Model\Catalog\MetaTrackers;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\CategoryCodeGrammarFake;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\KnownTrackerFactoryFake;
use Hryvinskyi\CookieConsentMeta\Test\Unit\Fake\TrackerPatternFactoryFake;
use PHPUnit\Framework\TestCase;

/**
 * Meta's catalogue builds into valid entries through the core's factory: the pixel's two first-party cookies in
 * marketing, none required, every one Meta's with its privacy policy
 */
class MetaTrackersTest extends TestCase
{
    /**
     * @var list<KnownTrackerInterface>
     */
    private array $entries;

    protected function setUp(): void
    {
        $this->entries = (new MetaTrackers(new KnownTrackerFactoryFake()))->trackers();
    }

    public function testItIsTheMetaCatalogue(): void
    {
        $source = new MetaTrackers(new KnownTrackerFactoryFake());

        self::assertSame('meta', $source->getCode());
        self::assertTrue((new CategoryCodeGrammarFake())->isValid($source->getCode()));
        self::assertSame('Meta', $source->getLabel());
    }

    public function testEveryEntryIsBuiltThroughTheFactoryAndSoIsValid(): void
    {
        self::assertNotEmpty($this->entries);
        self::assertTrue(array_is_list($this->entries));
    }

    public function testItHoldsThePixelsBrowserAndClickCookies(): void
    {
        $byKey = [];
        foreach ($this->entries as $entry) {
            $byKey[$entry->getStorageKind()->value . ' ' . $entry->getPattern()] = $entry->getCategoryCode();
        }

        self::assertSame(['cookie _fbp' => 'marketing', 'cookie _fbc' => 'marketing'], $byKey);
    }

    public function testNoEntryIsRequiredAndEveryOneIsMetasWithItsPrivacyPolicy(): void
    {
        foreach ($this->entries as $entry) {
            self::assertFalse($entry->isRequired(), $entry->getPattern());
            self::assertSame('Meta', $entry->getProvider(), $entry->getPattern());
            self::assertSame('https://www.facebook.com/privacy/policy', $entry->getProviderUrl(), $entry->getPattern());
            self::assertNotSame('', $entry->getPurposePhrase(), $entry->getPattern());
            self::assertNotSame('', $entry->getRetentionPhrase(), $entry->getPattern());
        }
    }

    public function testNoTwoEntriesCanMatchTheSameName(): void
    {
        $patterns = new TrackerPatternFactoryFake();
        foreach (['_fbp', '_fbc'] as $name) {
            $matching = array_filter(
                $this->entries,
                static fn (KnownTrackerInterface $entry): bool => $entry->getStorageKind() === StorageKind::Cookie
                    && $patterns->create($entry->getPattern())->matches($name)
            );
            self::assertCount(1, $matching, $name);
        }
    }
}
