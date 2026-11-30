<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Test\Integration\Wizard;

use Hryvinskyi\AdminSetupWizard\Api\SettingDescriptorsInterface;
use Hryvinskyi\AdminSetupWizard\Api\WizardContributionInterface;
use Hryvinskyi\AdminSetupWizard\Model\Config\SettingLocks;
use Hryvinskyi\AdminSetupWizard\Model\Saving\ChangePlanner;
use Hryvinskyi\AdminSetupWizard\Model\Saving\WizardSaver;
use Hryvinskyi\AdminSetupWizard\Model\Session\WizardSession;
use Hryvinskyi\AdminSetupWizard\Model\Setting\ScopedValuesReader;
use Hryvinskyi\AdminSetupWizard\Model\Setting\WizardState;
use Hryvinskyi\AdminSetupWizard\Model\Wizard\WizardAccess;
use Hryvinskyi\CookieConsent\Api\Data\BlockingRuleDataInterface;
use Hryvinskyi\CookieConsent\Api\RuntimeScriptInterface;
use Hryvinskyi\CookieConsent\Model\Rule\ManagedRows;
use Hryvinskyi\CookieConsent\Model\Rule\RuleCollector;
use Hryvinskyi\CookieConsent\Model\Wizard\ConsentWizardData;
use Hryvinskyi\CookieConsent\Model\Wizard\ContributedRuleSwitches;
use Hryvinskyi\CookieConsent\Model\Wizard\RuleSourceCodes;
use Hryvinskyi\CookieConsent\Model\Wizard\Section\RowsSection;
use Hryvinskyi\CookieConsent\Model\Wizard\SettingFlags;
use Hryvinskyi\CookieConsent\Test\Integration\Fixture\AsksAsTheWizard;
use Hryvinskyi\CookieConsentMeta\Model\Config\MetaSettings;
use Hryvinskyi\CookieConsentMeta\Model\Rule\MetaRules;
use Hryvinskyi\CookieConsentMeta\Test\Integration\Fixture\CacheTypeSwitch;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * The Meta pixel's row of the consent wizard's Blocking step through the real container: the wizard's data carries
 * the row and the settings it edits, and saving those settings through the wizard package's endpoint changes what
 * the Meta rule source holds back and leaves the runtime part in place
 *
 * Every write is rolled back with the test's transaction, the configuration is read again, and the consent core's
 * cache type is emptied for each test and put back as it was.
 */
#[AppArea('adminhtml'), AppIsolation(true), DbIsolation(true)]
class MetaWizardRowTest extends AbstractBackendController
{
    use AsksAsTheWizard;

    private const SAVE = 'backend/hryvinskyi_setup_wizard/wizard/save/id/cookie_consent';
    private const CONSENT_CACHE_TYPE = 'hryvinskyi_cookie_consent';
    private const CONSENT_ENABLED = 'hryvinskyi_cookie_consent/general/enabled';
    private const PART = '#parts\[([\'"])signal-meta\1\]#';

    /**
     * Services that hold the wizard's settings, the rule source pool or the row pool
     */
    private const HOLDERS = [
        WizardAccess::class,
        ChangePlanner::class,
        WizardSaver::class,
        WizardState::class,
        WizardSession::class,
        ScopedValuesReader::class,
        SettingLocks::class,
        RuleSourceCodes::class,
        SettingFlags::class,
        ManagedRows::class,
        RowsSection::class,
        ConsentWizardData::class,
        ContributedRuleSwitches::class,
        RuleCollector::class,
    ];

    /**
     * @var string
     */
    protected $resource = 'Hryvinskyi_CookieConsent::setup';

    /**
     * @var string
     */
    protected $uri = self::SAVE;

    /**
     * @var string
     */
    protected $httpMethod = HttpRequest::METHOD_POST;

    /**
     * @var CacheTypeSwitch|null
     */
    private ?CacheTypeSwitch $consentCache = null;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->consentCache = new CacheTypeSwitch(self::CONSENT_CACHE_TYPE);
        $this->dropHolders();
        $this->askAsTheBrowser(HttpRequest::METHOD_POST, ['changes' => []]);
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->consentCache?->restore();
        $this->consentCache = null;
        $this->dropHolders();
        $this->reinitConfig();
        parent::tearDown();
    }

    #[Config(MetaSettings::XML_PATH_ENABLED, '1')]
    public function testTheWizardCarriesTheRowAndTheSettingsItEdits(): void
    {
        $row = $this->row();

        self::assertSame(
            [
                'source' => MetaRules::CODE,
                'provider' => 'Meta',
                'kind' => 'script',
                'addresses' => ['connect.facebook.net'],
                'switchSetting' => 'meta_mode',
                'onValue' => 'gated',
                'offValue' => 'adapt',
                'categorySetting' => 'meta_category',
                'switchFallback' => null,
                'categoryFallback' => null,
                'enabled' => ['meta_enabled'],
                'readOnly' => false,
                'readOnlyReason' => null,
            ],
            array_intersect_key($row, array_flip([
                'source', 'provider', 'kind', 'addresses', 'switchSetting', 'onValue', 'offValue',
                'categorySetting', 'switchFallback', 'categoryFallback', 'enabled', 'readOnly', 'readOnlyReason',
            ]))
        );
        self::assertSame('Meta pixel', $row['title']);
        self::assertNotSame('', $row['offNote']);
        self::assertSame(
            [
                'meta_enabled' => MetaSettings::XML_PATH_ENABLED,
                'meta_mode' => MetaSettings::XML_PATH_MODE,
                'meta_category' => MetaSettings::XML_PATH_CATEGORY,
            ],
            $this->paths(['meta_enabled', 'meta_mode', 'meta_category'])
        );
    }

    #[Config(MetaSettings::XML_PATH_ENABLED, '1')]
    public function testTheSwitchMovesThePixelBetweenHeldBackAndToldTheChoice(): void
    {
        $this->saveSettings(['meta_mode' => 'adapt']);

        self::assertSame([], $this->contributedCategories(), 'switched off, the pixel loads and nothing is held back');
        self::assertMatchesRegularExpression(self::PART, $this->script(), 'the pixel is still told the choice');

        $this->saveSettings(['meta_mode' => 'gated']);

        self::assertSame(['marketing'], $this->contributedCategories());
        self::assertMatchesRegularExpression(self::PART, $this->script());
    }

    #[Config(MetaSettings::XML_PATH_ENABLED, '1')]
    public function testTheCategorySelectMovesTheContributedRules(): void
    {
        $this->saveSettings(['meta_mode' => 'gated', 'meta_category' => 'statistics']);

        self::assertSame(['statistics'], $this->contributedCategories());
    }

    #[Config(MetaSettings::XML_PATH_ENABLED, '0')]
    #[Config(MetaSettings::XML_PATH_ENABLED, '0', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config(MetaSettings::XML_PATH_MODE, 'gated', ScopeInterface::SCOPE_STORE, 'default')]
    public function testWithTheModuleSwitchedOffTheRowIsReadOnlyAndTheSourceContributesNothing(): void
    {
        $row = $this->row();

        self::assertSame(
            [true, RowsSection::READ_ONLY_SWITCHED_OFF],
            [$row['readOnly'] ?? null, $row['readOnlyReason'] ?? null]
        );
        self::assertSame([], $this->contributedCategories());
    }

    /**
     * The Meta row of the wizard's `rows` data
     *
     * @return array<mixed>
     */
    private function row(): array
    {
        $data = $this->testObjectManager()->get(ConsentWizardData::class);
        self::assertInstanceOf(WizardContributionInterface::class, $data);
        $row = $this->at($data->getExtensionData(), 'cookie_consent', RowsSection::KEY, MetaRules::CODE);
        self::assertIsArray($row, 'the row is in the wizard\'s data');

        return $row;
    }

    /**
     * The configuration path of each of the consent wizard's settings named
     *
     * @param list<string> $keys
     * @return array<string, string>
     */
    private function paths(array $keys): array
    {
        $descriptors = $this->testObjectManager()->get(SettingDescriptorsInterface::class);
        self::assertInstanceOf(SettingDescriptorsInterface::class, $descriptors);
        $paths = [];
        foreach ($keys as $key) {
            $paths[$key] = $descriptors->get(ContributedRuleSwitches::WIZARD_ID, $key)->getPath();
        }

        return $paths;
    }

    /**
     * Save settings at the default scope through the wizard package's endpoint
     *
     * @param array<string, mixed> $values setting key to value
     * @return void
     */
    private function saveSettings(array $values): void
    {
        $changes = [];
        foreach ($values as $key => $value) {
            $changes[] = ['scope' => 'default', 'key' => $key, 'op' => 'set', 'value' => $value];
        }
        $answer = $this->post(self::SAVE, ['changes' => $changes]);
        self::assertIsArray($answer['results'] ?? null);
        self::assertSame(
            array_fill(0, count($changes), 'saved'),
            array_column($answer['results'], 'status'),
            (string) json_encode($answer['results'])
        );
        $this->reinitConfig();
        $this->dropHolders();
    }

    /**
     * The categories the Meta source's rules wait for on the default store view, one per rule
     *
     * @return list<string>
     */
    private function contributedCategories(): array
    {
        $collector = $this->testObjectManager()->get(RuleCollector::class);
        self::assertInstanceOf(RuleCollector::class, $collector);
        $categories = [];
        foreach ($collector->collect($this->storeViewId()) as $rule) {
            self::assertInstanceOf(BlockingRuleDataInterface::class, $rule);
            if (str_starts_with($rule->getLabel(), 'Meta pixel')) {
                $categories[$rule->getCategoryCode()] = $rule->getCategoryCode();
            }
        }

        return array_values($categories);
    }

    /**
     * The default store view's runtime script, with consent managed there, through an assembler of its own
     *
     * @return string
     */
    private function script(): string
    {
        $config = $this->testObjectManager()->get(MutableScopeConfigInterface::class);
        self::assertInstanceOf(MutableScopeConfigInterface::class, $config);
        $config->setValue(self::CONSENT_ENABLED, '1', ScopeInterface::SCOPE_STORE, 'default');
        $assembler = $this->testObjectManager()->create(RuntimeScriptInterface::class);
        self::assertInstanceOf(RuntimeScriptInterface::class, $assembler);

        return $assembler->forStore($this->storeViewId());
    }

    /**
     * Drop every service that holds what a save changes
     *
     * @return void
     */
    private function dropHolders(): void
    {
        foreach (self::HOLDERS as $holder) {
            $this->testObjectManager()->removeSharedInstance($holder);
        }
    }

    /**
     * Read the configuration again
     *
     * @return void
     */
    private function reinitConfig(): void
    {
        $config = $this->testObjectManager()->get(ReinitableConfigInterface::class);
        self::assertInstanceOf(ReinitableConfigInterface::class, $config);
        $config->reinit();
    }
}
