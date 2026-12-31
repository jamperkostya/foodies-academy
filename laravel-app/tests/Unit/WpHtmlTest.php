<?php

namespace Tests\Unit;

use App\Services\PostViews;
use App\Services\Recipes;
use App\Support\WpHtml;
use PHPUnit\Framework\TestCase;

class WpHtmlTest extends TestCase
{
    public function test_classic_editor_text_becomes_paragraphs(): void
    {
        $this->assertSame("<p>Раз<br>\nдва</p>\n<p>Три</p>", WpHtml::render("Раз\nдва\n\nТри"));
        $this->assertSame("<h2>Заголовок</h2>\n<p>Текст</p>", WpHtml::render("<h2>Заголовок</h2>\nТекст"));
        $this->assertSame("<p>Список:</p>\n<ul>\n<li>а</li>\n<li>б</li>\n</ul>", WpHtml::render("Список:\n<ul>\n<li>а</li>\n<li>б</li>\n</ul>"));
    }

    public function test_block_editor_markers_are_removed_and_empty_text_is_empty(): void
    {
        $this->assertSame('<p>Текст</p>', WpHtml::render("<!-- wp:paragraph -->\n<p>Текст</p>\n<!-- /wp:paragraph -->"));
        $this->assertSame('', WpHtml::render("<p> </p>\n<!-- wp:spacer /-->"));
        $this->assertSame('', WpHtml::render(null));
    }

    public function test_net_likes(): void
    {
        $this->assertSame(7, Recipes::netLikes(['pld_like_count' => '10', 'pld_dislike_count' => '3']));
        // A dislike written with a minus is still subtracted once.
        $this->assertSame(7, Recipes::netLikes(['pld_like_count' => '10', 'pld_dislike_count' => '-3']));
        $this->assertSame(-2, Recipes::netLikes(['pld_dislike_count' => '2']));
    }

    public function test_bots(): void
    {
        $this->assertTrue(PostViews::isBot('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'));
        $this->assertTrue(PostViews::isBot('facebookexternalhit/1.1'));
        $this->assertTrue(PostViews::isBot(''));
        $this->assertFalse(PostViews::isBot('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1'));
    }

    public function test_cyrillic_text_stays_whole(): void
    {
        // "х" is D1 85 in UTF-8; \x85 alone is a line break for a non-UTF-8 regex.
        $html = WpHtml::render("Смешать муку и сахар.\n\nПоставить в холодильник.");

        $this->assertSame("<p>Смешать муку и сахар.</p>\n<p>Поставить в холодильник.</p>", $html);
        $this->assertNotFalse(json_encode($html));
    }

    public function test_a_youtube_embed_block_becomes_a_player(): void
    {
        $html = WpHtml::render("<!-- wp:paragraph -->\n<p>До</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:embed {\"url\":\"https://www.youtube.com/watch?v=6fUc_W7kxZc\"} -->\n"
            ."<figure class=\"wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube\"><div class=\"wp-block-embed__wrapper\">\n"
            ."https://www.youtube.com/watch?v=6fUc_W7kxZc&amp;source_ve_path=MTc4NDI0\n</div><figcaption class=\"wp-element-caption\">Поздравление</figcaption></figure>\n<!-- /wp:embed -->\n\n<p>После</p>");

        $this->assertStringContainsString('<figure class="wp-video"><iframe src="https://www.youtube-nocookie.com/embed/6fUc_W7kxZc"', $html);
        $this->assertStringContainsString('<figcaption class="wp-element-caption">Поздравление</figcaption></figure>', $html);
        $this->assertStringStartsWith('<p>До</p>', $html);
        $this->assertStringEndsWith('<p>После</p>', $html);
        $this->assertStringNotContainsString('<p></figure>', $html);
        $this->assertStringContainsString('embed/abcdefghijk"', WpHtml::render('<figure class="wp-block-embed"><div class="wp-block-embed__wrapper">https://youtu.be/abcdefghijk?si=x</div></figure>'));
    }

    public function test_another_embed_becomes_a_link(): void
    {
        $this->assertSame(
            '<p><a href="https://vk.com/video1_2" target="_blank" rel="noopener">https://vk.com/video1_2</a></p>',
            WpHtml::render('<figure class="wp-block-embed is-provider-vk"><div class="wp-block-embed__wrapper">https://vk.com/video1_2</div></figure>'),
        );
    }

    public function test_items_of_a_list_block_stay_in_the_list(): void
    {
        $html = WpHtml::render("<!-- wp:list {\"ordered\":true} -->\n<ol class=\"wp-block-list\"><!-- wp:list-item -->\n<li>Раз</li>\n<!-- /wp:list-item -->\n\n"
            ."<!-- wp:list-item -->\n<li>Два</li>\n<!-- /wp:list-item --></ol>\n<!-- /wp:list -->");

        $this->assertSame("<ol class=\"wp-block-list\">\n<li>Раз</li>\n<li>Два</li>\n</ol>", $html);
    }

    public function test_a_first_level_heading_of_the_text_becomes_second_level(): void
    {
        $this->assertSame("<h2 class=\"wp-block-heading\">Танцы</h2>\n<p>Текст</p>", WpHtml::render("<h1 class=\"wp-block-heading\">Танцы</h1>\nТекст"));
    }
}
