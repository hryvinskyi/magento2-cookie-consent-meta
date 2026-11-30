<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Test\Integration\Storefront;

use Hryvinskyi\CookieConsentMeta\Model\Config\MetaSettings;
use Hryvinskyi\CookieConsentMeta\Test\Integration\Fixture\CacheTypeSwitch;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractController;

/**
 * A storefront page through real dispatch carries the part in its runtime, and its settings document holds the
 * part's slice for the store's settings: in the gated mode the script guard's rules hold the pixel's library back,
 * and while the pixel loads with the page no rule of Meta's is there
 *
 * The consent core's cache type and the full-page cache are switched on and emptied for the test and put back as
 * they were, emptied again.
 */
#[AppArea('frontend')]
#[DbIsolation(true)]
class SignalOnPageTest extends AbstractController
{
    private const CONSENT_CACHE_TYPE = 'hryvinskyi_cookie_consent';
    private const PAGE_CACHE_TYPE = 'full_page';
    private const CONSENT_ENABLED = 'hryvinskyi_cookie_consent/general/enabled';

    /** The core's runtime is an external file by default; this test reads the part in the page itself */
    private const CONSENT_DELIVERY = 'hryvinskyi_cookie_consent/runtime/delivery';
    private const SETTINGS = '#<script[^>]*\bid="hryvinskyi-cookie-consent-config"[^>]*>(.*?)</script>#s';
    private const SCRIPT_GUARD = 'hryvinskyi_cookie_consent/gate/script_guard';
    private const LIBRARY_RULE = 'Meta pixel library';
    private const OWN_LIBRARY = 'https://cdn.shop.example/fbevents.js';

    /**
     * @var CacheTypeSwitch|null
     */
    private ?CacheTypeSwitch $consentCache = null;

    /**
     * @var CacheTypeSwitch|null
     */
    private ?CacheTypeSwitch $pageCache = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->consentCache = new CacheTypeSwitch(self::CONSENT_CACHE_TYPE);
        $this->pageCache = new CacheTypeSwitch(self::PAGE_CACHE_TYPE);
    }

    protected function tearDown(): void
    {
        try {
            $this->pageCache?->restore();
        } finally {
            try {
                $this->consentCache?->restore();
            } finally {
                $this->pageCache = null;
                $this->consentCache = null;
                parent::tearDown();
            }
        }
    }

    #[Config(self::CONSENT_ENABLED, '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(self::CONSENT_DELIVERY, 'inline', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(self::SCRIPT_GUARD, '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(MetaSettings::XML_PATH_CATEGORY, 'statistics', ScopeInterface::SCOPE_STORE, 'default')]
    public function testThePagePrintsThePartAndItsSlice(): void
    {
        $this->dispatch('/');

        $head = $this->head();
        self::assertMatchesRegularExpression('#parts\[([\'"])signal-meta\1\]#', $head);
        $parts = $this->parts($head);

        self::assertSame(['mode' => 'gated', 'category' => 'statistics'], $parts['signal-meta'] ?? null);
        self::assertContains(self::LIBRARY_RULE, $this->guardLabels($parts), 'The gated pixel\'s library is held.');
    }

    #[Config(self::CONSENT_ENABLED, '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(self::CONSENT_DELIVERY, 'inline', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(self::SCRIPT_GUARD, '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(MetaSettings::XML_PATH_MODE, 'adapt', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(MetaSettings::XML_PATH_LIBRARY, self::OWN_LIBRARY, ScopeInterface::SCOPE_STORE, 'default')]
    public function testWhileThePixelLoadsWithThePageThePartCarriesTheLibraryAndNoRuleHoldsItBack(): void
    {
        $this->dispatch('/');

        $head = $this->head();
        self::assertMatchesRegularExpression('#parts\[([\'"])signal-meta\1\]#', $head);
        $parts = $this->parts($head);

        self::assertSame(
            ['mode' => 'adapt', 'category' => 'marketing', 'library' => self::OWN_LIBRARY],
            $parts['signal-meta'] ?? null
        );
        self::assertNotContains(self::LIBRARY_RULE, $this->guardLabels($parts));
    }

    /**
     * The parts' slices of the settings document the head carries
     *
     * @param string $head
     * @return array<array-key, mixed>
     */
    private function parts(string $head): array
    {
        if (preg_match(self::SETTINGS, $head, $match) !== 1) {
            self::fail('The head carries no runtime settings document.');
        }
        $document = json_decode($match[1], true, 64, JSON_THROW_ON_ERROR);
        self::assertIsArray($document);
        self::assertIsArray($document['parts'] ?? null);

        return $document['parts'];
    }

    /**
     * The labels of the address rules the script guard's slice holds; none when the guard is not on the page
     *
     * @param array<array-key, mixed> $parts
     * @return list<string>
     */
    private function guardLabels(array $parts): array
    {
        $slice = $parts['guard-script'] ?? ['rules' => []];
        self::assertIsArray($slice);
        $rules = $slice['rules'] ?? null;
        self::assertIsArray($rules);
        $labels = [];
        foreach ($rules as $rule) {
            self::assertIsArray($rule);
            self::assertIsString($rule['label'] ?? null);
            $labels[] = $rule['label'];
        }

        return $labels;
    }

    /**
     * The head of the page the dispatch answered
     *
     * @return string
     */
    private function head(): string
    {
        $response = $this->getResponse();
        self::assertInstanceOf(HttpResponse::class, $response);
        if (preg_match('#<head[^>]*>(.*)</head>#s', (string) $response->getBody(), $match) !== 1) {
            self::fail('The page has no head.');
        }

        return $match[1];
    }
}
