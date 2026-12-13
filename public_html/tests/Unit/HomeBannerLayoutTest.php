<?php

namespace Tests\Unit;

use App\Services\HomeBannerLayout;
use PHPUnit\Framework\TestCase;

class HomeBannerLayoutTest extends TestCase
{
    private function row(string ...$links): array
    {
        return ['label' => 'Offers', 'items' => array_map(fn ($link) => ['src' => 'x.jpg', 'link' => $link], $links)];
    }

    public function test_general_rows_go_one_per_gap_between_sections_that_render(): void
    {
        $plan = HomeBannerLayout::plan(
            [$this->row('/a'), $this->row('/b'), $this->row('/c')],
            ['best_selling', 'newest', 'recommended', 'brands'],
            []
        );

        $this->assertSame(['best_selling', 'newest', 'recommended'], array_keys($plan['after']));
        foreach ($plan['after'] as $rows) {
            $this->assertCount(1, $rows);
        }
    }

    public function test_a_banner_for_a_category_row_moves_directly_above_that_row(): void
    {
        $plan = HomeBannerLayout::plan(
            [$this->row('/category/shoes', '/shop/acme'), $this->row('https://example.com/category/Home%20Care')],
            ['newest', 'category:7', 'category:9', 'brands'],
            [7 => 'shoes', 9 => 'Home Care']
        );

        $this->assertSame('/category/shoes', $plan['categories'][7][0]['link']);
        $this->assertCount(1, $plan['categories'][9]);
        // both category rows carry a banner, so the gaps above them stay free
        $this->assertArrayNotHasKey('newest', $plan['after']);
        $this->assertSame('/shop/acme', $plan['after']['category:9'][0]['items'][0]['link']);
    }

    public function test_the_top_of_the_page_is_used_before_two_rows_are_stacked(): void
    {
        $plan = HomeBannerLayout::plan([$this->row('/a'), $this->row('/b')], ['newest'], []);

        $this->assertSame('/a', $plan['after'][HomeBannerLayout::TOP][0]['items'][0]['link']);
        $this->assertSame('/b', $plan['after']['newest'][0]['items'][0]['link']);
    }

    public function test_no_sections_still_shows_every_row(): void
    {
        $plan = HomeBannerLayout::plan([$this->row('/a')], [], []);

        $this->assertCount(1, $plan['after'][HomeBannerLayout::TOP]);
    }

    public function test_category_rows_offer_gaps_so_banners_do_not_stack(): void
    {
        $plan = HomeBannerLayout::plan(
            [$this->row('/a'), $this->row('/b'), $this->row('/c')],
            ['category:1', 'category:2', 'brands'],
            [1 => 'one', 2 => 'two']
        );

        $this->assertSame(['category:1', 'category:2', 'brands'], array_keys($plan['after']));
    }
}
