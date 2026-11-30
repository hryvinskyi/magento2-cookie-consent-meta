<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Test\Integration\Model;

use Hryvinskyi\CookieConsent\Api\Data\KnownTrackerInterface;
use Hryvinskyi\CookieConsent\Api\Data\TrackerInterface;
use Hryvinskyi\CookieConsent\Api\KnownTrackersInterface;
use Hryvinskyi\CookieConsent\Api\PolicyChangeInterface;
use Hryvinskyi\CookieConsent\Api\TrackerRepositoryInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Meta's catalogue is in the container's catalogue pool: the store is offered the pixel's cookies through the real
 * factory, and declaring them makes them reviewed catalogue trackers in the suggested category
 *
 * The declarations are rolled back with the test's transaction, and the policy changes they announced are flushed
 * so that none waits in the shared instance for a later test.
 */
#[DbIsolation(true)]
class MetaTrackersTest extends TestCase
{
    private const EXPECTED = [
        'cookie _fbp' => 'marketing',
        'cookie _fbc' => 'marketing',
    ];

    /**
     * @var ObjectManagerInterface
     */
    private ObjectManagerInterface $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
    }

    protected function tearDown(): void
    {
        $change = $this->objectManager->get(PolicyChangeInterface::class);
        self::assertInstanceOf(PolicyChangeInterface::class, $change);
        $change->flush();
    }

    public function testMetasTrackersAreOfferedInTheCataloguesOrder(): void
    {
        self::assertSame(self::EXPECTED, $this->categoriesByKey($this->meta($this->useCase()->undeclared())));
    }

    public function testDeclaringThemMakesThemReviewedCatalogueTrackers(): void
    {
        $useCase = $this->useCase();
        $entries = $this->meta($useCase->undeclared());

        $result = $useCase->declare($entries);

        self::assertSame($entries, $result->getDeclared());
        self::assertSame([], $result->getSkipped());
        self::assertSame([], $this->meta($useCase->undeclared()));

        $repository = $this->objectManager->get(TrackerRepositoryInterface::class);
        self::assertInstanceOf(TrackerRepositoryInterface::class, $repository);
        foreach ($entries as $entry) {
            $tracker = $repository->find($entry->getStorageKind(), $entry->getPattern());
            self::assertNotNull($tracker, $entry->getPattern());
            self::assertSame($entry->getCategoryCode(), $tracker->getCategoryCode(), $entry->getPattern());
            self::assertSame('Meta', $tracker->getProvider());
            self::assertSame('https://www.facebook.com/privacy/policy', $tracker->getProviderUrl());
            self::assertSame(TrackerInterface::ORIGIN_CATALOG, $tracker->getOrigin());
            self::assertTrue($tracker->isReviewed());
            self::assertFalse($tracker->isRequired());
            self::assertSame($entry->getPurposePhrase(), $tracker->getPurposePhrase());
            self::assertSame($entry->getRetentionPhrase(), $tracker->getRetentionPhrase());
        }
    }

    private function useCase(): KnownTrackersInterface
    {
        $useCase = $this->objectManager->get(KnownTrackersInterface::class);
        self::assertInstanceOf(KnownTrackersInterface::class, $useCase);

        return $useCase;
    }

    /**
     * The entries Meta's catalogue contributed
     *
     * @param list<KnownTrackerInterface> $entries
     * @return list<KnownTrackerInterface>
     */
    private function meta(array $entries): array
    {
        return array_values(array_filter(
            $entries,
            static fn (KnownTrackerInterface $entry): bool => $entry->getProvider() === 'Meta'
        ));
    }

    /**
     * @param list<KnownTrackerInterface> $entries
     * @return array<string, string>
     */
    private function categoriesByKey(array $entries): array
    {
        $byKey = [];
        foreach ($entries as $entry) {
            $byKey[$entry->getStorageKind()->value . ' ' . $entry->getPattern()] = $entry->getCategoryCode();
        }

        return $byKey;
    }
}
