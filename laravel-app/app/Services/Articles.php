<?php

namespace App\Services;

use App\Support\Lang;
use App\Support\SitemapDate;
use App\Support\WpHtml;
use App\Support\YouTubeUrl;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Published WordPress articles of one post type: news (post_type "news") and the blog (ordinary
 * posts). Arrays match the Article type in astro-app/src/types/article.ts.
 *
 * Another language lists the Russian articles that have a published translation into it
 * (Polylang): texts, address, rubric, cover and comments are the translation's; date, author
 * and views the original's.
 */
abstract class Articles
{
    /** WordPress post type. */
    protected const POST_TYPE = '';

    /** Its category taxonomy. */
    protected const CATEGORY = '';

    /** Its WordPress REST base, for Yoast SEO. */
    protected const REST_BASE = '';

    protected ConnectionInterface $db;

    public function __construct()
    {
        $this->db = DB::connection('site');
    }

    /** Newest first. */
    public function getLatest(int $limit = 7): array
    {
        return $this->present($this->query()->orderByDesc('p.post_date')->limit($limit)->get(['p.*']));
    }

    /** Written by one WordPress user, newest first. */
    public function getByAuthor(int $userId): array
    {
        return $this->present($this->query()->where('p.post_author', $userId)->orderByDesc('p.post_date')->get(['p.*']));
    }

    /** Slugs of all of them, for building the pages. */
    public function getSlugs(): array
    {
        $posts = $this->query()->orderByDesc('p.post_date')->get(['p.ID', 'p.post_name']);
        $translated = app(Translations::class)->posts($posts->pluck('ID')->all());

        return $posts->map(fn ($post) => $translated[$post->ID]->post_name ?? $post->post_name)->all();
    }

    /** Every article with its last change, for the sitemap: [{slug, modified}], newest first. */
    public function getSitemap(): array
    {
        $posts = $this->query()->orderByDesc('p.post_date')->get(['p.ID', 'p.post_name', 'p.post_modified_gmt']);
        $translated = app(Translations::class)->posts($posts->pluck('ID')->all());

        return $posts->map(fn ($post) => [
            'slug' => ($translated[$post->ID] ?? $post)->post_name,
            'modified' => SitemapDate::of(($translated[$post->ID] ?? $post)->post_modified_gmt),
        ])->all();
    }

    /** The post a comment on the page $slug goes to: in another language the translation. */
    public function getId(string $slug): ?int
    {
        if (! Lang::isDefault()) {
            return $this->find($slug)['id'] ?? null;
        }
        $id = $this->query()->where('p.post_name', $slug)->value('p.ID');

        return $id ? (int) $id : null;
    }

    /** One article with its HTML, approved comments, SEO text and Yoast fields, or null. */
    public function getBySlug(string $slug): ?array
    {
        $post = Lang::isDefault()
            ? $this->query()->where('p.post_name', $slug)->first(['p.*'])
            : (($found = $this->find($slug)) ? $this->query()->where('p.ID', $found['source'])->first(['p.*']) : null);
        if (! $post) {
            return null;
        }
        $text = $this->texts(collect([$post]))[$post->ID];

        return $this->present(collect([$post]))[0] + [
            'content' => WpHtml::render($text->post_content),
            'comments' => app(Comments::class)->getForPost($text->ID),
            'seoText' => app(SeoText::class)->forPost($text->ID),
            // Yoast's title templates are Russian: another language keeps the article's own title and excerpt.
            'seo' => Lang::isDefault() ? app(Seo::class)->forPost(static::REST_BASE, $post->post_name) : null,
            // Its address in every language it is published in: [ru => slug, en => slug].
            'translations' => app(Translations::class)->slugs((int) $post->ID),
        ];
    }

    /** The published translation of $slug into the current language: [id, source], or null. */
    private function find(string $slug): ?array
    {
        return app(Translations::class)->find(static::POST_TYPE, $slug);
    }

    /**
     * The posts as the current language shows them: Russian post id => the full row of its
     * translation under its public slug, or the post itself.
     */
    private function texts(Collection $posts): Collection
    {
        $translated = app(Translations::class)->posts($posts->pluck('ID')->all());
        $rows = $translated ? $this->db->table('posts')->whereIn('ID', array_map(fn ($row) => $row->ID, $translated))->get()->keyBy('ID') : collect();

        return $posts->mapWithKeys(function ($post) use ($translated, $rows) {
            $row = isset($translated[$post->ID]) ? $rows->get($translated[$post->ID]->ID) : null;
            if ($row) {
                $row = clone $row;
                $row->post_name = $translated[$post->ID]->post_name;
            }

            return [$post->ID => $row ?? $post];
        });
    }

    protected function query(): Builder
    {
        return $this->db->table('posts as p')
            ->where('p.post_type', static::POST_TYPE)
            ->where('p.post_status', 'publish')->tap(fn ($q) => app(Translations::class)->scope($q));
    }

    /** post_id => [taxonomy => [names]] for the category and tags of the posts. */
    private function terms(array $ids): Collection
    {
        return $this->db->table('term_relationships as r')
            ->join('term_taxonomy as tt', 'tt.term_taxonomy_id', '=', 'r.term_taxonomy_id')
            ->join('terms as t', 't.term_id', '=', 'tt.term_id')
            ->whereIn('r.object_id', $ids)
            ->whereIn('tt.taxonomy', [static::CATEGORY, 'post_tag'])
            ->orderBy('r.term_order')
            ->get(['r.object_id', 'tt.taxonomy', 't.name'])
            ->groupBy(['object_id', 'taxonomy'])
            ->map(fn ($byTaxonomy) => $byTaxonomy->map(fn ($rows) => $rows
                ->map(fn ($row) => html_entity_decode($row->name, ENT_QUOTES | ENT_HTML5))
                ->all())->all());
    }

    protected function present(Collection $posts): array
    {
        if ($posts->isEmpty()) {
            return [];
        }
        $ids = $posts->pluck('ID')->all();
        $texts = $this->texts($posts);
        // The rubric and tags of the translation: Polylang gives it terms of its own language.
        $terms = $this->terms($texts->pluck('ID')->all());
        $meta = $this->db->table('postmeta')
            ->whereIn('post_id', array_unique([...$ids, ...$texts->pluck('ID')->all()]))
            ->whereIn('meta_key', ['_thumbnail_id', 'link_to_video'])
            ->get(['post_id', 'meta_key', 'meta_value'])
            ->groupBy('post_id')
            ->map(fn ($rows) => $rows->pluck('meta_value', 'meta_key'));
        // The cover: the featured image (the translation's, else the original's), or else the first image
        // of the text from the site's own media library (many old posts have no featured image).
        $thumbs = $posts->mapWithKeys(fn ($post) => [
            $post->ID => (int) ($meta[$texts[$post->ID]->ID]['_thumbnail_id'] ?? 0)
                ?: (int) ($meta[$post->ID]['_thumbnail_id'] ?? 0)
                ?: (preg_match('/wp-image-(\d+)/', $texts[$post->ID]->post_content, $m) ? (int) $m[1] : 0),
        ]);
        $images = app(Attachments::class)->urls($thumbs->filter()->values()->all());
        // Full-size covers for structured data and link previews: Google Discover wants 1200px+.
        $originals = app(Attachments::class)->urls($thumbs->filter()->values()->all(), true);
        $users = $this->db->table('users')->whereIn('ID', $posts->pluck('post_author'))->get(['ID', 'user_nicename', 'display_name'])->keyBy('ID');
        $views = app(PostViews::class)->totals($ids);

        return $posts->map(function ($post) use ($texts, $terms, $meta, $thumbs, $images, $originals, $users, $views) {
            $user = $users->get($post->post_author);
            $text = $texts[$post->ID];
            $image = $images[$thumbs[$post->ID]] ?? $this->videoCover((string) ($meta[$post->ID]['link_to_video'] ?? ''));
            $published = $this->gmt($post->post_date_gmt) ?? Carbon::parse($post->post_date);

            return [
                'id' => (int) $post->ID,
                'slug' => $text->post_name,
                'title' => html_entity_decode($text->post_title, ENT_QUOTES | ENT_HTML5),
                'excerpt' => $this->excerpt($text),
                'category' => $terms[$text->ID][static::CATEGORY][0] ?? '',
                'tags' => $terms[$text->ID]['post_tag'] ?? [],
                'image' => $image,
                'imageLarge' => $originals[$thumbs[$post->ID]] ?? $image,
                'date' => substr($post->post_date, 0, 10),
                'publishedAt' => $published->toIso8601String(),
                // The text's own edit time: an English news item changes apart from the original.
                'updatedAt' => max($published, $this->gmt($text->post_modified_gmt) ?? $published)->toIso8601String(),
                'dateText' => Carbon::parse($post->post_date)->locale(Lang::current())->translatedFormat(Lang::text('j F Y', 'F j, Y')),
                'author' => [
                    'slug' => $user->user_nicename ?? '',
                    'name' => $user ? html_entity_decode($user->display_name, ENT_QUOTES | ENT_HTML5) : 'Foodies Academy',
                ],
                // About 180 words a minute.
                'readTime' => max(1, (int) round(count(preg_split('/\s+/u', trim(strip_tags($text->post_content)), -1, PREG_SPLIT_NO_EMPTY)) / 180)),
                'commentCount' => (int) $text->comment_count,
                'views' => $views[$post->ID] ?? 0,
            ];
        })->values()->all();
    }

    /** A WordPress GMT time, null for the "0000-00-00 00:00:00" of drafts and old imports. */
    private function gmt(?string $time): ?Carbon
    {
        return $time && ! str_starts_with($time, '0000') ? Carbon::parse($time, 'UTC') : null;
    }

    /** Preview of the post's YouTube video ("link_to_video"), "" without one. */
    private function videoCover(string $url): string
    {
        $id = YouTubeUrl::id($url);

        return $id ? "https://i.ytimg.com/vi/$id/hqdefault.jpg" : '';
    }

    /** The post's own excerpt, or the start of its text (~160 characters, cut at a word). */
    private function excerpt(object $post): string
    {
        $text = trim($post->post_excerpt) ?: preg_replace('/<!--[\s\S]*?-->/', '', $post->post_content);
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5)));
        if (mb_strlen($text) <= 160) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, mb_strrpos(mb_substr($text, 0, 160), ' ') ?: 160), ' ,.;:—-').'…';
    }
}
