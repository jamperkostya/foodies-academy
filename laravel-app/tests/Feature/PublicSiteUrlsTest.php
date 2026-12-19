<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\SiteTestCase;

class PublicSiteUrlsTest extends SiteTestCase
{
    public function test_yoast_pictures_are_on_the_site(): void
    {
        $this->recipe('biltong');
        Http::fake(['wordpress.test/wp-json/wp/v2/recipe*' => Http::response([['yoast_head_json' => [
            'og_image' => [['url' => 'https://wp.foodies.academy/wp-content/uploads/2019/03/biltong.jpg']],
            'twitter_image' => 'https://wp.foodies.academy/wp-content/uploads/2019/03/biltong.jpg',
        ]]])]);

        $this->getJson('/api/recipes/biltong')
            ->assertJsonPath('data.seo.og.image.url', 'https://foodies.academy/wp-content/uploads/2019/03/biltong.jpg')
            ->assertJsonPath('data.seo.twitter.image', 'https://foodies.academy/wp-content/uploads/2019/03/biltong.jpg');
    }

    public function test_links_and_pictures_of_texts_are_on_the_site(): void
    {
        Route::middleware('api')->get('/api/test-urls', fn () => response()->json([
            'text' => '<a href="https://wp.foodies.academy/recipe/borscht">Борщ</a><img src="http://wp.dev.foodies.academy/wp-content/uploads/a.jpg">',
            'admin' => 'https://wp.foodies.academy/wp-admin/profile.php',
            'other' => 'https://api.foodies.academy/api/recipes',
        ]));

        $this->getJson('/api/test-urls')->assertExactJson([
            'text' => '<a href="https://foodies.academy/recipe/borscht">Борщ</a><img src="https://foodies.academy/wp-content/uploads/a.jpg">',
            'admin' => 'https://wp.foodies.academy/wp-admin/profile.php',
            'other' => 'https://api.foodies.academy/api/recipes',
        ]);
    }
}
