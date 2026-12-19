<?php

namespace App\Services;

use App\Support\Lang;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Addresses of the old WordPress site that search engines still know, for the site's .htaccess:
 * shortlinks /?p=ID, recipe slugs changed in the admin (WordPress keeps them in _wp_old_slug) and
 * merged ingredients (wp foodies merge-ingredients keeps theirs in foodies_old_slug).
 */
class Redirects
{
    // Post type => its address on the site.
    private const PATHS = ['recipe' => '/recipe/', 'post' => '/blog/'];

    private ConnectionInterface $db;

    public function __construct()
    {
        $this->db = DB::connection('site');
    }

    /** {ids: [{id, to}], slugs: [{from, to}]}, `from` without the leading slash. */
    public function get(): array
    {
        $posts = $this->db->table('posts')
            ->whereIn('post_type', array_keys(self::PATHS))
            ->where('post_status', 'publish')
            // Old addresses are of the Russian site.
            ->whereNotIn('ID', app(Translations::class)->translatedIds())
            ->orderBy('ID')
            ->get(['ID', 'post_type', 'post_name']);

        $ids = $posts->map(fn ($post) => ['id' => (int) $post->ID, 'to' => self::PATHS[$post->post_type].$post->post_name]);

        $recipes = $posts->where('post_type', 'recipe')->pluck('post_name', 'ID');
        $slugs = $this->oldSlugs($recipes, '/recipe/');

        // English recipes: their renames, under /en (the address shows the slug publicSlug() picks).
        $translations = app(Translations::class);
        $english = $this->db->table('posts')->where('post_type', 'recipe')->where('post_status', 'publish')
            ->whereIn('ID', $translations->translatedIds())->pluck('ID')
            ->mapWithKeys(fn ($id) => [(int) $id => $translations->slugs((int) $id)['en'] ?? null])->filter();
        $slugs = $slugs->concat($this->oldSlugs($english, '/en/recipe/'))
            ->concat($this->mergedIngredients(Lang::DEFAULT, 'foodies_old_slug', '/ingredient/'))
            ->concat($this->mergedIngredients('en', 'foodies_old_slug_en', '/en/ingredient/'))
            ->values();

        return ['ids' => $ids->values()->all(), 'slugs' => $slugs->all()];
    }

    /** {from, to} of the addresses of merged ingredients at $path, kept in the term meta $key of the one that stayed. */
    private function mergedIngredients(string $lang, string $key, string $path): Collection
    {
        $current = Lang::current();
        Lang::set($lang);
        try {
            $slugs = collect(app(Ingredients::class)->slugs());
        } finally {
            Lang::set($current);
        }
        $live = $slugs->flip();

        return $this->db->table('termmeta')->where('meta_key', $key)->orderBy('meta_id')->get(['term_id', 'meta_value'])
            ->filter(fn ($row) => $slugs->has($row->term_id) && ! $live->has($row->meta_value))
            ->unique('meta_value')
            ->map(fn ($row) => ['from' => ltrim($path, '/').$row->meta_value, 'to' => $path.$slugs[$row->term_id]])
            ->values();
    }

    /** {from, to} of the old slugs of the recipes ($recipes: id => slug now) at $path. */
    private function oldSlugs(Collection $recipes, string $path): Collection
    {
        $live = $recipes->flip();

        return $this->db->table('postmeta')
            ->where('meta_key', '_wp_old_slug')
            ->whereIn('post_id', $recipes->keys())
            ->orderByDesc('meta_id')
            ->get(['post_id', 'meta_value'])
            // Cyrillic slugs are stored percent-encoded; Apache matches the decoded address.
            ->map(fn ($row) => ['old' => rawurldecode($row->meta_value), 'id' => (int) $row->post_id])
            // WordPress hands an old slug on to a new recipe: the live page keeps its address.
            ->filter(fn ($row) => preg_match('/^[\p{L}0-9_-]+$/u', $row['old']) && ! $live->has($row['old']))
            // The same old slug on several recipes: the newest rename wins.
            ->unique('old')
            ->map(fn ($row) => ['from' => ltrim($path, '/').$row['old'], 'to' => $path.$recipes[$row['id']]])
            ->values();
    }
}
