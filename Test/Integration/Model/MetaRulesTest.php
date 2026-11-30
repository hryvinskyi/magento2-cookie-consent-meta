<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Test\Integration\Model;

use Hryvinskyi\CookieConsent\Api\Data\RuleMatchInterface;
use Hryvinskyi\CookieConsent\Api\RuleSetInterface;
use Hryvinskyi\CookieConsent\Api\StoreRuleSetInterface;
use Hryvinskyi\CookieConsentMeta\Model\Config\MetaSettings;
use Hryvinskyi\CookieConsentMeta\Test\Integration\Fixture\CacheTypeSwitch;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Meta's rule source is in the container's rule pool: a store's rule set holds the pixel's library and snippet off
 * the page behind the configured category while the Meta pixel is on in the gated mode, and does not know them
 * while it is off or loads with the page and adapts
 *
 * The consent core's cache type is switched on and emptied for each test and put back as it was, emptied again,
 * and each test reads through a rule set of its own, so no test answers from rules another setting built.
 */
#[AppArea('frontend')]
#[DbIsolation(true)]
class MetaRulesTest extends TestCase
{
    private const CONSENT_CACHE_TYPE = 'hryvinskyi_cookie_consent';
    private const LIBRARY = 'https://connect.facebook.net/en_US/fbevents.js';
    private const SDK = 'https://connect.facebook.net/en_US/sdk.js';
    private const EVENT = "fbq('track', 'Purchase', {value: 12.5, currency: 'EUR'});";
    private const LABELS = ['Meta pixel library', 'Meta pixel snippet', 'Meta pixel event'];
    private const BARE_SNIPPET = "!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?"
        . "n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;"
        . "n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;"
        . "s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script',"
        . "'https://connect.facebook.net/en_US/fbevents.js');";
    private const SNIPPET = "!function(f,b,e,v,n,t,s)\n  {if(f.fbq)return;n=f.fbq=function(){n.callMethod?\n"
        . "  n.callMethod.apply(n,arguments):n.queue.push(arguments)};\n"
        . "  if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';\n"
        . "  n.queue=[];t=b.createElement(e);t.async=!0;\n"
        . "  t.src=v;s=b.getElementsByTagName(e)[0];\n"
        . "  s.parentNode.insertBefore(t,s)}(window, document,'script',\n"
        . "  'https://connect.facebook.net/en_US/fbevents.js');\n"
        . "  fbq('init', '123456789');\n  fbq('track', 'PageView');";

    /**
     * @var CacheTypeSwitch|null
     */
    private ?CacheTypeSwitch $consentCache = null;

    protected function setUp(): void
    {
        $this->consentCache = new CacheTypeSwitch(self::CONSENT_CACHE_TYPE);
    }

    protected function tearDown(): void
    {
        $this->consentCache?->restore();
        $this->consentCache = null;
    }

    public function testThePixelIsHeldBackBehindMarketingByDefault(): void
    {
        $ruleSet = $this->ruleSet();
        $library = $ruleSet->forScript(self::LIBRARY);
        $snippet = $ruleSet->forInlineScript(self::SNIPPET);
        $event = $ruleSet->forInlineScript(self::EVENT);

        self::assertNotNull($library);
        self::assertSame(['marketing', 'Meta pixel library'], [$library->getCategoryCode(), $library->getLabel()]);
        self::assertNotNull($snippet);
        self::assertSame('marketing', $snippet->getCategoryCode());
        self::assertContains($snippet->getLabel(), self::LABELS, 'The documented snippet is held by one of the rules.');
        self::assertNotNull($event);
        self::assertSame(['marketing', 'Meta pixel event'], [$event->getCategoryCode(), $event->getLabel()]);
        self::assertNotContains($this->labelOf($ruleSet->forScript(self::SDK)), self::LABELS);
        self::assertNotContains($this->labelOf($ruleSet->forInlineScript("document.title = 'Shop';")), self::LABELS);
    }

    public function testASnippetWithNoCallOfItsOwnIsStillHeldBack(): void
    {
        $snippet = $this->ruleSet()->forInlineScript(self::BARE_SNIPPET);

        self::assertNotNull($snippet);
        self::assertSame(['marketing', 'Meta pixel snippet'], [$snippet->getCategoryCode(), $snippet->getLabel()]);
    }

    #[Config(MetaSettings::XML_PATH_CATEGORY, 'statistics', ScopeInterface::SCOPE_STORE, 'default')]
    public function testThePixelIsHeldBackBehindTheConfiguredCategory(): void
    {
        $ruleSet = $this->ruleSet();

        foreach ([
            $ruleSet->forScript(self::LIBRARY),
            $ruleSet->forInlineScript(self::SNIPPET),
            $ruleSet->forInlineScript(self::EVENT),
        ] as $match) {
            self::assertNotNull($match);
            self::assertSame('statistics', $match->getCategoryCode());
        }
    }

    #[Config(MetaSettings::XML_PATH_ENABLED, '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testWithThePixelSwitchedOffNothingOfMetasIsHeldBack(): void
    {
        $ruleSet = $this->ruleSet();

        self::assertNotContains($this->labelOf($ruleSet->forScript(self::LIBRARY)), self::LABELS);
        self::assertNotContains($this->labelOf($ruleSet->forInlineScript(self::SNIPPET)), self::LABELS);
        self::assertNotContains($this->labelOf($ruleSet->forInlineScript(self::EVENT)), self::LABELS);
    }

    #[Config(MetaSettings::XML_PATH_MODE, 'adapt', ScopeInterface::SCOPE_STORE, 'default')]
    public function testWhileThePixelLoadsWithThePageNothingOfMetasIsHeldBack(): void
    {
        $ruleSet = $this->ruleSet();

        self::assertNotContains($this->labelOf($ruleSet->forScript(self::LIBRARY)), self::LABELS);
        self::assertNotContains($this->labelOf($ruleSet->forInlineScript(self::SNIPPET)), self::LABELS);
        self::assertNotContains($this->labelOf($ruleSet->forInlineScript(self::EVENT)), self::LABELS);
        self::assertNotContains($this->labelOf($ruleSet->forInlineScript(self::BARE_SNIPPET)), self::LABELS);
    }

    /**
     * The label of a match, empty when nothing matched
     *
     * The rule pool holds other modules' sources, so a test asks only whether a match is Meta's own.
     */
    private function labelOf(?RuleMatchInterface $match): string
    {
        return $match === null ? '' : $match->getLabel();
    }

    /**
     * The default store view's rule set, through a reader of its own
     */
    private function ruleSet(): RuleSetInterface
    {
        $objectManager = Bootstrap::getObjectManager();
        $reader = $objectManager->create(StoreRuleSetInterface::class);
        self::assertInstanceOf(StoreRuleSetInterface::class, $reader);
        $storeManager = $objectManager->get(StoreManagerInterface::class);
        self::assertInstanceOf(StoreManagerInterface::class, $storeManager);

        return $reader->forStore((int) $storeManager->getDefaultStoreView()?->getId());
    }
}
