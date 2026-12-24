<?php

namespace Tests\Feature;

use Tests\SiteTestCase;

/** Last changes of articles, videos and lifehacks for the sitemaps' lastmod. */
class SitemapDatesTest extends SiteTestCase
{
    public function test_sitemaps_list_each_post_with_its_last_change(): void
    {
        $this->makePost('news', 'festival', ['post_date' => '2026-10-01 10:00:00', 'post_modified_gmt' => '2026-12-20 08:30:00']);
        $this->makePost('post', 'mango', ['post_date' => '2026-09-01 10:00:00']);
        $this->makePost('video', 'tom-yam', ['post_modified_gmt' => '2026-11-05 12:00:00']);
        $this->makePost('lifehack', 'onion', ['post_modified_gmt' => '0000-00-00 00:00:00']);
        $this->makePost('lifehack', 'draft', ['post_status' => 'draft']);

        $this->getJson('/api/news/sitemap')->assertExactJson(['data' => [['slug' => 'festival', 'modified' => '2026-12-20T08:30:00+00:00']]]);
        $this->getJson('/api/blog/sitemap')->assertExactJson(['data' => [['slug' => 'mango', 'modified' => '2026-09-01T10:00:00+00:00']]]);
        $this->getJson('/api/videos/sitemap')->assertExactJson(['data' => [['slug' => 'tom-yam', 'modified' => '2026-11-05T12:00:00+00:00']]]);
        // An old row without a date has no lastmod; drafts are not listed.
        $this->getJson('/api/lifehacks/sitemap')->assertExactJson(['data' => [['slug' => 'onion', 'modified' => null]]]);
    }
}
