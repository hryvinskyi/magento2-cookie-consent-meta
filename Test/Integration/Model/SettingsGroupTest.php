<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CookieConsentMeta\Test\Integration\Model;

use Hryvinskyi\CookieConsent\Api\CategoryRepositoryInterface;
use Hryvinskyi\CookieConsent\Api\Data\CategoryInterface;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Config\Model\Config\Structure\Element\Group;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * The Meta group is in the consent section of the configuration structure with its four fields, the mode select
 * offers the two modes, and the category select offers the store's categories by code
 */
#[AppArea('adminhtml')]
class SettingsGroupTest extends TestCase
{
    private const GROUP = 'hryvinskyi_cookie_consent/meta';

    public function testTheGroupHoldsEveryField(): void
    {
        $group = $this->structure()->getElement(self::GROUP);
        self::assertInstanceOf(Group::class, $group);

        $fields = [];
        foreach ($group->getChildren() as $child) {
            $fields[] = $child->getId();
        }

        self::assertSame(['enabled', 'mode', 'category', 'library'], $fields);
    }

    public function testTheModeSelectOffersGatedThenAdapt(): void
    {
        $element = $this->structure()->getElement(self::GROUP . '/mode');
        self::assertInstanceOf(Field::class, $element);

        self::assertSame(['gated', 'adapt'], array_column($element->getOptions(), 'value'));
    }

    #[DbIsolation(true)]
    public function testTheCategorySelectOffersTheStoresCategoriesByCode(): void
    {
        $element = $this->structure()->getElement(self::GROUP . '/category');
        self::assertInstanceOf(Field::class, $element);

        $categories = Bootstrap::getObjectManager()->get(CategoryRepositoryInterface::class);
        self::assertInstanceOf(CategoryRepositoryInterface::class, $categories);
        $codes = array_map(
            static fn (CategoryInterface $category): string => $category->getCode(),
            $categories->getList()
        );

        self::assertNotEmpty($codes);
        self::assertSame($codes, array_column($element->getOptions(), 'value'));
    }

    private function structure(): Structure
    {
        $structure = Bootstrap::getObjectManager()->get(Structure::class);
        self::assertInstanceOf(Structure::class, $structure);

        return $structure;
    }
}
