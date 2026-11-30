<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Model\Rule;

use Hryvinskyi\CookieConsent\Api\BlockingRuleSourceDescriptionInterface;
use Hryvinskyi\CookieConsent\Api\Data\RuleSourceDescriptionInterface;
use Hryvinskyi\CookieConsent\Api\Data\RuleSourceStatus;
use Hryvinskyi\CookieConsent\Api\RuleSourceDescriptionFactoryInterface;
use Hryvinskyi\CookieConsentMeta\Model\Config\MetaSettingsInterface;
use Hryvinskyi\CookieConsentMeta\Model\Mode\ModePoolInterface;
use Magento\Framework\Phrase;

/**
 * What the Meta pixel's rules do on a store view, in this module's words
 *
 * Off while the Meta pixel is off for the store view. In a mode that holds the pixel back the rules hold it back
 * until the pixel's category; in any other the pixel loads with the page and is told the visitor's choice, and
 * nothing is held back here, which the "How it works" panel says too. The addresses are the rules' patterns in
 * every state.
 */
class MetaRulesDescription implements BlockingRuleSourceDescriptionInterface
{
    /**
     * @param MetaSettingsInterface $settings
     * @param ModePoolInterface $modes
     * @param RuleSourceDescriptionFactoryInterface $descriptions
     */
    public function __construct(
        private readonly MetaSettingsInterface $settings,
        private readonly ModePoolInterface $modes,
        private readonly RuleSourceDescriptionFactoryInterface $descriptions
    ) {
    }

    /**
     * @inheritDoc
     */
    public function describe(int $storeId): RuleSourceDescriptionInterface
    {
        $status = $this->status($storeId);

        return $this->descriptions->create(
            (string) __('Meta pixel'),
            $status,
            $status->holdsBack() ? $this->settings->getCategory($storeId) : '',
            (string) $this->reason($status),
            array_map(static fn (array $rule): string => $rule[1], MetaRules::RULES),
            $this->howItWorks($status)
        );
    }

    /**
     * What the rules do on the store view
     *
     * @param int $storeId
     * @return RuleSourceStatus
     */
    private function status(int $storeId): RuleSourceStatus
    {
        if (!$this->settings->isEnabled($storeId)) {
            return RuleSourceStatus::Off;
        }

        return $this->modes->get($this->settings->getMode($storeId))->holdsPixelBack()
            ? RuleSourceStatus::HeldBack
            : RuleSourceStatus::PassedThrough;
    }

    /**
     * Why the rules do what they do
     *
     * @param RuleSourceStatus $status
     * @return Phrase
     */
    private function reason(RuleSourceStatus $status): Phrase
    {
        return match ($status) {
            RuleSourceStatus::HeldBack => __(
                "The pixel is gated: its snippet, its library and the page's calls of it wait until the visitor"
                . ' allows its category.'
            ),
            RuleSourceStatus::PassedThrough => __(
                "The pixel loads with the page and is told the visitor's choice; it is not held back here."
            ),
            RuleSourceStatus::Off => __('The Meta pixel is switched off for this store view.'),
        };
    }

    /**
     * The sentence for the "How it works" panel; only a pixel that is not held back needs one
     *
     * @param RuleSourceStatus $status
     * @return string
     */
    private function howItWorks(RuleSourceStatus $status): string
    {
        if ($status !== RuleSourceStatus::PassedThrough) {
            return '';
        }

        return (string) __(
            "The Meta pixel is not held back here: it loads with the page and is told the visitor's choice."
        );
    }
}
