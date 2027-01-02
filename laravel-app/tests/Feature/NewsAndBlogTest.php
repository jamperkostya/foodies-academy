<?php

namespace Tests\Feature;

use Tests\SiteTestCase;

class NewsAndBlogTest extends SiteTestCase
{
    public function test_news_and_blog_are_separate_post_types(): void
    {
        $author = $this->user('oleg', 'Олег');
        $news = $this->makePost('news', 'festival', ['post_title' => 'Фестиваль', 'post_author' => $author, 'post_date' => '2026-10-01 10:00:00']);
        $this->term('news_category', 'events', 'События', [$news]);
        $post = $this->makePost('post', 'mango', ['post_title' => 'Как сушить манго', 'post_author' => $author, 'post_content' => "Первый абзац\n\nВторой"]);
        $this->term('category', 'novosti', 'Новости', [$post]);

        $this->getJson('/api/news')->assertJsonPath('data.*.slug', ['festival'])->assertJsonPath('data.0.category', 'События');
        $this->getJson('/api/blog')->assertJsonPath('data.*.slug', ['mango'])->assertJsonPath('data.0.category', 'Новости');
        $this->getJson('/api/news/mango')->assertNotFound();
        $this->getJson('/api/blog/festival')->assertNotFound();

        $this->getJson('/api/blog/mango')
            ->assertJsonPath('data.content', "<p>Первый абзац</p>\n<p>Второй</p>")
            ->assertJsonPath('data.author', ['slug' => 'oleg', 'name' => 'Олег'])
            ->assertJsonPath('data.excerpt', 'Первый абзац Второй');
        $this->getJson('/api/news/festival')->assertJsonPath('data.dateText', '1 октября 2026');
        $this->getJson('/api/blog/slugs')->assertJsonPath('data', ['mango']);
    }

    public function test_post_cover_falls_back_to_a_text_image_then_the_video(): void
    {
        $photo = $this->makePost('attachment', 'grill');
        $this->meta($photo, '_wp_attachment_metadata', serialize(['file' => '2020/12/grill.jpg']));
        $this->makePost('post', 'featured', ['post_date' => '2026-01-04 10:00:00'], ['_thumbnail_id' => (string) $photo]);
        $this->makePost('post', 'in-text', [
            'post_date' => '2026-01-03 10:00:00',
            // An outside image first: hotlinked pictures of other sites are not used as covers.
            'post_content' => '<img src="https://other.site/a.jpg" alt=""/><img src="x" class="wp-image-'.$photo.'"/>',
        ]);
        $this->makePost('post', 'with-video', ['post_date' => '2026-01-02 10:00:00'], ['link_to_video' => 'https://www.youtube.com/watch?v=GV3LIDEYkiU']);
        $this->makePost('post', 'nothing', ['post_date' => '2026-01-01 10:00:00']);

        $cover = rtrim(config('services.academy.uploads_url'), '/').'/2020/12/grill.jpg';
        $this->getJson('/api/blog')->assertJsonPath('data.*.image', [$cover, $cover, 'https://i.ytimg.com/vi/GV3LIDEYkiU/hqdefault.jpg', '']);
    }

    public function test_post_has_a_full_size_cover_and_exact_dates(): void
    {
        $photo = $this->makePost('attachment', 'dinner');
        $this->meta($photo, '_wp_attachment_metadata', serialize([
            'file' => '2026/12/dinner.jpg',
            'sizes' => ['medium' => ['file' => 'dinner-601x338.jpg']],
        ]));
        $this->makePost('news', 'edited', [
            'post_date' => '2026-12-01 13:00:00',
            'post_date_gmt' => '2026-12-01 10:00:00',
            'post_modified_gmt' => '2026-12-05 08:30:00',
        ], ['_thumbnail_id' => (string) $photo]);
        // Never edited, imported without GMT times: the local date stands in.
        $this->makePost('news', 'imported', ['post_date' => '2026-11-01 12:00:00', 'post_date_gmt' => '0000-00-00 00:00:00', 'post_modified_gmt' => '0000-00-00 00:00:00']);

        $uploads = rtrim(config('services.academy.uploads_url'), '/');
        $this->getJson('/api/news/edited')
            ->assertJsonPath('data.image', $uploads.'/2026/12/dinner-601x338.jpg')
            ->assertJsonPath('data.imageLarge', $uploads.'/2026/12/dinner.jpg')
            ->assertJsonPath('data.publishedAt', '2026-12-01T10:00:00+00:00')
            ->assertJsonPath('data.updatedAt', '2026-12-05T08:30:00+00:00');
        $this->getJson('/api/news/imported')
            ->assertJsonPath('data.imageLarge', '')
            ->assertJsonPath('data.publishedAt', '2026-11-01T12:00:00+00:00')
            ->assertJsonPath('data.updatedAt', '2026-11-01T12:00:00+00:00');
    }

    public function test_comments_on_news_and_blog_wait_for_moderation(): void
    {
        $post = $this->makePost('post', 'mango');
        $news = $this->makePost('news', 'festival');

        $this->postJson('/api/blog/mango/comments', ['name' => 'Анна', 'text' => 'Полезно!'])->assertCreated();
        $this->postJson('/api/news/festival/comments', ['name' => 'Анна', 'text' => 'Приду!'])->assertCreated();
        $this->postJson('/api/news/mango/comments', ['name' => 'Анна', 'text' => 'Приду!'])->assertNotFound();

        $this->assertSame(['0', '0'], $this->site()->table('comments')->whereIn('comment_post_ID', [$post, $news])->pluck('comment_approved')->all());
    }

    public function test_author_page_lists_news_and_blog_posts(): void
    {
        $author = $this->user('oleg', 'Олег');
        $this->recipe('borscht', ['post_author' => $author]);
        $this->makePost('news', 'festival', ['post_author' => $author]);
        $this->makePost('post', 'mango', ['post_author' => $author]);

        $this->getJson('/api/authors/oleg')
            ->assertJsonPath('data.news.*.slug', ['festival'])
            ->assertJsonPath('data.posts.*.slug', ['mango']);
    }

    public function test_author_page_has_the_profiles_website_and_social_links(): void
    {
        $author = $this->user('oleg', 'Олег');
        $this->site()->table('users')->where('ID', $author)->update(['user_url' => 'https://oleg.example']);
        $this->recipe('borscht', ['post_author' => $author]);
        $this->site()->table('usermeta')->insert([
            ['user_id' => $author, 'meta_key' => 'instagram', 'meta_value' => 'https://www.instagram.com/oleg/'],
            ['user_id' => $author, 'meta_key' => 'twitter', 'meta_value' => '@oleg'],
            ['user_id' => $author, 'meta_key' => 'facebook', 'meta_value' => 'not a link'],
            ['user_id' => $author, 'meta_key' => 'youtube', 'meta_value' => ''],
        ]);

        $this->getJson('/api/authors/oleg')->assertJsonPath('data.links', ['https://oleg.example', 'https://www.instagram.com/oleg/', 'https://x.com/oleg']);
    }

    public function test_author_bio_is_html_with_paragraphs(): void
    {
        $author = $this->user('oleg', 'Олег');
        $this->recipe('borscht', ['post_author' => $author]);
        // Older bios are plain lines; the visual editor saves HTML, which passes as is.
        $this->site()->table('usermeta')->insert(['user_id' => $author, 'meta_key' => 'description', 'meta_value' => "Повар.\n\nПишу о <strong>кухне</strong>."]);

        $this->getJson('/api/authors/oleg')
            ->assertJsonPath('data.bio', "<p>Повар.</p>\n<p>Пишу о <strong>кухне</strong>.</p>");
    }

    public function test_content_without_wpml_rows_is_on_the_site(): void
    {
        // Made in the docker WordPress, which has no WPML: no icl_translations rows at all.
        $this->recipe('new-recipe');

        $this->getJson('/api/recipes/slugs')->assertJsonPath('data', ['new-recipe']);
        $this->getJson('/api/stats')->assertJsonPath('data.recipes', 1);
    }

    public function test_english_news_is_the_translation(): void
    {
        $author = $this->user('kostya', 'Константин');
        $photo = $this->makePost('attachment', 'site');
        $this->meta($photo, '_wp_attachment_metadata', serialize(['file' => '2026/12/site.jpg']));
        $ru = $this->makePost('news', 'novyj-sajt', ['post_title' => 'Новый сайт', 'post_content' => 'Мы обновились', 'post_author' => $author, 'post_date' => '2026-12-01 10:00:00'], ['_thumbnail_id' => (string) $photo]);
        $en = $this->makePost('news', 'new-website', ['post_title' => 'New website', 'post_content' => 'We have a new site', 'post_author' => $author, 'post_date' => '2026-12-02 10:00:00']);
        $this->translate($ru, $en);
        $this->term('news_category', 'sobytiya', 'События', [$ru]);
        $this->term('news_category', 'events', 'Events', [$en]);
        $this->makePost('news', 'tolko-po-russki', ['post_title' => 'Только по-русски']);
        $this->comment($ru, 'Анна');
        $this->comment($en, 'Ann');

        $this->getJson('/api/news?lang=en')
            ->assertJsonPath('data.*.slug', ['new-website'])
            ->assertJsonPath('data.0.title', 'New website')
            ->assertJsonPath('data.0.excerpt', 'We have a new site')
            ->assertJsonPath('data.0.category', 'Events')
            ->assertJsonPath('data.0.dateText', 'December 1, 2026')
            // The original's cover when the translation has none.
            ->assertJsonPath('data.0.image', 'https://uploads.test/2026/12/site.jpg');
        $this->getJson('/api/news/slugs?lang=en')->assertExactJson(['data' => ['new-website']]);
        $this->getJson('/api/news/new-website?lang=en')
            ->assertJsonPath('data.content', '<p>We have a new site</p>')
            ->assertJsonPath('data.comments.*.name', ['Ann'])
            ->assertJsonPath('data.seo', null)
            ->assertJsonPath('data.translations', ['ru' => 'novyj-sajt', 'en' => 'new-website']);
        $this->getJson('/api/news/novyj-sajt?lang=en')->assertNotFound();
        $this->getJson('/api/news/new-website')->assertNotFound();
        $this->getJson('/api/news')->assertJsonPath('data.*.slug', ['novyj-sajt', 'tolko-po-russki']);

        $this->postJson('/api/news/new-website/comments?lang=en', ['name' => 'Bob', 'text' => 'Nice one'])->assertCreated();
        $this->assertSame(1, $this->site()->table('comments')->where('comment_post_ID', $en)->where('comment_author', 'Bob')->count());
    }
}
