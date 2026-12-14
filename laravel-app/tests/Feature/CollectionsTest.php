<?php

namespace Tests\Feature;

use Tests\SiteTestCase;

class CollectionsTest extends SiteTestCase
{
    public function test_the_new_year_collection_shows_picked_recipes_in_their_order(): void
    {
        $this->recipe('holodets', ['ID' => 996]);
        $this->recipe('olive', ['ID' => 999]);
        $this->recipe('seledka-pod-shuboj', ['ID' => 27967]);
        $this->recipe('tort-dobosh', ['ID' => 5430, 'post_status' => 'draft']);
        $this->recipe('borshh');
        $this->travelTo('2026-12-14');

        $collection = $this->getJson('/api/collections/novogodniy-stol')->assertOk()->json('data');

        $this->assertSame(['seledka-pod-shuboj', 'olive', 'holodets'], array_column($collection['recipes'], 'slug'));
        $this->assertSame(3, $collection['total']);
        $this->assertStringContainsString('2027', $collection['heading']);
        $this->assertStringContainsString('2027', $collection['description']);
    }

    public function test_the_new_year_stays_the_same_in_january(): void
    {
        $this->recipe('olive', ['ID' => 999]);
        $this->travelTo('2027-01-31');

        $this->assertStringContainsString('2027', $this->getJson('/api/collections/novogodniy-stol')->json('data.heading'));
    }

    public function test_the_new_year_collection_leads_the_list_only_in_season(): void
    {
        $this->recipe('olive', ['ID' => 999]);
        $this->term('ingredient', 'kurica', 'Курица', [$this->recipe('kurica-v-duhovke')]);

        $this->travelTo('2026-12-14');
        $this->assertSame(['novogodniy-stol', 's-kuricey'], array_column($this->getJson('/api/collections')->json('data'), 'slug'));

        $this->travelTo('2027-03-01');
        $this->assertSame(['s-kuricey', 'novogodniy-stol'], array_column($this->getJson('/api/collections')->json('data'), 'slug'));
    }

    public function test_the_english_new_year_collection_has_only_translated_recipes(): void
    {
        $olive = $this->recipe('olive', ['ID' => 999]);
        $this->recipe('holodets', ['ID' => 996]);
        $this->translate($olive, $this->recipe('olivier-salad'));
        $this->travelTo('2026-12-14');

        $collection = $this->getJson('/api/collections/novogodniy-stol?lang=en')->assertOk()->json('data');

        $this->assertSame(['olivier-salad'], array_column($collection['recipes'], 'slug'));
        $this->assertStringStartsWith('New Year 2027', $collection['heading']);
    }

    public function test_the_new_year_collection_has_a_text_in_both_languages(): void
    {
        $olive = $this->recipe('olive', ['ID' => 999]);
        $this->translate($olive, $this->recipe('olivier-salad'));
        $this->travelTo('2026-12-14');

        $russian = $this->getJson('/api/collections/novogodniy-stol')->json('data.seoText');
        $english = $this->getJson('/api/collections/novogodniy-stol?lang=en')->json('data.seoText');

        $this->assertStringContainsString('на Новый год 2027', $russian);
        $this->assertStringContainsString('New Year 2027', $english);
        $this->assertStringNotContainsString('{year}', $russian.$english);
        $this->assertStringNotContainsString('href="/recipe/', $english);
    }

    public function test_an_ingredient_collection_has_no_texts_of_its_own(): void
    {
        $this->term('ingredient', 'kurica', 'Курица', [$this->recipe('kurica-v-duhovke')]);

        $collection = $this->getJson('/api/collections/s-kuricey')->assertOk()->json('data');

        $this->assertSame(['kurica-v-duhovke'], array_column($collection['recipes'], 'slug'));
        $this->assertNull($collection['heading']);
        $this->assertNull($collection['description']);
        $this->assertNull($collection['seoText']);
    }
}
