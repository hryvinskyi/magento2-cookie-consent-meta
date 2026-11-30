<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Test\Integration\Model;

use Hryvinskyi\CookieConsent\Api\ContributedRulesInterface;
use Hryvinskyi\CookieConsent\Api\Data\ContributedRuleRowInterface;
use Hryvinskyi\CookieConsentMeta\Model\Config\MetaSettings;
use Hryvinskyi\CookieConsentMeta\Model\Rule\MetaRules;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * The consent core's contributed rules, through the real container, show the Meta pixel's source as it describes
 * itself
 */
#[AppArea('adminhtml')]
class MetaRowTest extends TestCase
{
    #[Config(MetaSettings::XML_PATH_CATEGORY, 'statistics', ScopeInterface::SCOPE_STORE, 'default')]
    public function testTheGatedModeIsShownAsHeldBackInThePixelsCategory(): void
    {
        self::assertContains(['Meta pixel', 'held_back', 'statistics'], array_map(
            static fn (ContributedRuleRowInterface $row): array => [
                $row->getLabel(),
                $row->getStatus()->value,
                $row->getCategoryCode(),
            ],
            $this->metaRows()
        ));
    }

    #[Config(MetaSettings::XML_PATH_MODE, 'adapt', ScopeInterface::SCOPE_STORE, 'default')]
    public function testTheAdaptModeIsShownAsPassedThrough(): void
    {
        $passed = array_values(array_filter(
            $this->metaRows(),
            static fn (ContributedRuleRowInterface $row): bool => $row->getStatus()->value === 'passed_through'
        ));

        self::assertNotEmpty($passed);
        self::assertSame('', $passed[0]->getCategoryCode());
        self::assertContains('connect.facebook.net/en_US/fbevents.js', $passed[0]->getAddresses());
        self::assertNotSame('', $passed[0]->getHowItWorks());
    }

    /**
     * @return list<ContributedRuleRowInterface>
     */
    private function metaRows(): array
    {
        $contributed = Bootstrap::getObjectManager()->create(ContributedRulesInterface::class);
        self::assertInstanceOf(ContributedRulesInterface::class, $contributed);

        return array_values(array_filter(
            $contributed->describeAll(),
            static fn (ContributedRuleRowInterface $row): bool => $row->getSourceCode() === MetaRules::CODE
        ));
    }
}
