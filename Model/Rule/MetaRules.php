<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Model\Rule;

use Hryvinskyi\CookieConsent\Api\BlockingRuleDataFactoryInterface;
use Hryvinskyi\CookieConsent\Api\BlockingRuleSourceDescriptionInterface;
use Hryvinskyi\CookieConsent\Api\BlockingRuleSourceInterface;
use Hryvinskyi\CookieConsent\Api\Data\RuleSourceDescriptionInterface;
use Hryvinskyi\CookieConsent\Api\Data\RuleTarget;
use Hryvinskyi\CookieConsent\Api\RulePatternFactoryInterface;
use Hryvinskyi\CookieConsentMeta\Model\Config\MetaSettingsInterface;
use Hryvinskyi\CookieConsentMeta\Model\Mode\ModePoolInterface;

/**
 * Holds the Meta pixel off the page behind one category, while the Meta pixel is on for the store in a mode that
 * holds it back
 *
 * The pixel's own snippet is an inline script that creates the script element of the pixel's library at run time,
 * so the library's address alone would not hold it back: one rule is the library's address, another is a fragment
 * of the snippet's text, the statements that set up the queue function of the pixel, which no other script
 * contains, and a third is the call of that function, `fbq(`, so that a store's separate inline script that sends
 * an event is held back with the snippet instead of running against a function that does not exist yet. The call
 * is a plain substring: an inline script holding another identifier that ends in the same letters followed by an
 * opening parenthesis is held back too, and waits for the category like the pixel. Every rule gates the category
 * the store names for the pixel. The rule on the library's address is narrowed to that one file, because the host
 * also serves scripts of other Meta features that a rule on the whole host would hold back as well.
 *
 * A mode in which the pixel loads with the page and is told the consent contributes no rule: there the storefront
 * part loads the library itself, and a rule would hold back the store's own snippet and its events.
 *
 * What the source does on a store view, in words a merchant reads, is the description's it is given.
 */
class MetaRules implements BlockingRuleSourceInterface, BlockingRuleSourceDescriptionInterface
{
    public const CODE = 'meta';

    /**
     * The rules: target, pattern, label phrase
     *
     * @var list<array{0: RuleTarget, 1: string, 2: string}>
     */
    public const RULES = [
        [RuleTarget::ScriptSrc, 'connect.facebook.net/en_US/fbevents.js', 'Meta pixel library'],
        [RuleTarget::ScriptInline, 'f._fbq=n;n.push=n;n.loaded=!0;n.version=\'2.0\';', 'Meta pixel snippet'],
        [RuleTarget::ScriptInline, 'fbq(', 'Meta pixel event'],
    ];

    /**
     * @param MetaSettingsInterface $settings
     * @param ModePoolInterface $modes
     * @param RulePatternFactoryInterface $patterns
     * @param BlockingRuleDataFactoryInterface $rules
     * @param BlockingRuleSourceDescriptionInterface $description
     */
    public function __construct(
        private readonly MetaSettingsInterface $settings,
        private readonly ModePoolInterface $modes,
        private readonly RulePatternFactoryInterface $patterns,
        private readonly BlockingRuleDataFactoryInterface $rules,
        private readonly BlockingRuleSourceDescriptionInterface $description
    ) {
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
    public function rules(int $storeId): array
    {
        if (!$this->settings->isEnabled($storeId)
            || !$this->modes->get($this->settings->getMode($storeId))->holdsPixelBack()
        ) {
            return [];
        }

        $categoryCode = $this->settings->getCategory($storeId);
        $rules = [];
        foreach (self::RULES as [$target, $pattern, $label]) {
            $rules[] = $this->rules->create($this->patterns->create($target, $pattern), $categoryCode, $label);
        }

        return $rules;
    }

    /**
     * @inheritDoc
     */
    public function describe(int $storeId): RuleSourceDescriptionInterface
    {
        return $this->description->describe($storeId);
    }
}
