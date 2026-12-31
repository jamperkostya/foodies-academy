<?php

namespace App\Support;

/** HTML of WordPress editors (block or classic) ready for the site; "" when there is no text. */
class WpHtml
{
    public static function render(?string $html): string
    {
        // Block editor markers: <!-- wp:paragraph --> … <!-- /wp:paragraph -->
        $html = trim(preg_replace('/<!--\s*\/?wp:[\s\S]*?-->/u', '', (string) $html));
        // The page has its H1 (the title): a heading of the text one level below.
        $html = preg_replace('~<(/?)h1\b~iu', '<$1h2', $html);
        $html = self::embeds($html);
        if ($html === '' || trim(strip_tags($html, '<img><iframe>')) === '') {
            return '';
        }
        // The classic editor saves bare lines; like wpautop, text between blank lines becomes a
        // paragraph unless it already starts with a block tag (<h2>, <ul>…).
        // A block tag ends a paragraph too: "<h2>…</h2>\nText" is a heading and a paragraph.
        $html = preg_replace('~(</(?:p|div|h[1-6]|ul|ol|table|blockquote|figure)>)~iu', "$1\n\n", $html);
        $html = preg_replace('~(<(?:div|h[1-6]|ul|ol|table|blockquote|figure)\b)~iu', "\n\n$1", $html);
        // The list block leaves blank lines between items (its <!-- wp:list-item --> markers):
        // they stay inside the list instead of turning items into paragraphs.
        $html = preg_replace('~\R\s*\R(\s*</?li\b|\s*</(?:ul|ol)>)~iu', "\n$1", $html);
        // "u": without it \R also matches the byte \x85, which is part of Cyrillic letters ("х").
        $blocks = preg_split('/\R\s*\R/u', $html);
        $html = implode("\n", array_map(function ($block) {
            $block = trim($block);

            return preg_match('/^<(p|div|h[1-6]|ul|ol|table|blockquote|figure|iframe|hr)\b/iu', $block)
                ? $block
                : '<p>'.nl2br($block, false).'</p>';
        }, array_filter($blocks, fn ($block) => trim($block) !== '')));

        return $html;
    }

    /**
     * The embed block saves only the link (WordPress turns it into a player when it shows the
     * page, the site does not ask WordPress): YouTube becomes a player, anything else a link.
     */
    private static function embeds(string $html): string
    {
        return preg_replace_callback(
            '~<figure\b[^>]*\bwp-block-embed\b[^>]*>\s*<div[^>]*wp-block-embed__wrapper[^>]*>\s*(\S+?)\s*</div>\s*(<figcaption\b[\s\S]*?</figcaption>)?\s*</figure>~iu',
            function ($m) {
                $url = html_entity_decode($m[1]);
                $caption = $m[2] ?? '';
                if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/|live/)|youtu\.be/)([\w-]{11})~i', $url, $id)) {
                    return '<figure class="wp-video"><iframe src="https://www.youtube-nocookie.com/embed/'.$id[1].'" title="YouTube"'
                        .' loading="lazy" allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture"'
                        .' referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>'.$caption.'</figure>';
                }
                $url = e($url, false);

                return '<p><a href="'.$url.'" target="_blank" rel="noopener">'.$url.'</a></p>';
            },
            $html,
        );
    }
}
