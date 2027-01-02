<?php

namespace App\Services;

use App\Support\Lang;
use App\Support\WpHtml;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Recipe authors: WordPress users who have published Russian recipes (posts.post_author). */
class Authors
{
    /** The profile's English fields (usermeta keys). */
    public const ENGLISH_FIELDS = ['bio' => 'foodies_description_en', 'title' => 'foodies_seo_title_en', 'description' => 'foodies_seo_description_en'];

    /** Yoast's "Contact info" fields of the profile (usermeta): links to the author's own accounts. */
    public const PROFILE_LINKS = ['facebook', 'instagram', 'linkedin', 'myspace', 'pinterest', 'soundcloud', 'tumblr', 'twitter', 'youtube', 'wikipedia'];

    private ConnectionInterface $db;

    public function __construct(private Recipes $recipes)
    {
        $this->db = DB::connection('site');
    }

    /** Every author with recipes, the most recipes first. */
    public function getAll(): array
    {
        $counts = $this->recipesQuery()
            ->groupBy('p.post_author')
            ->selectRaw('COUNT(*) as recipes')
            ->addSelect('p.post_author')
            ->orderByDesc('recipes')
            ->pluck('recipes', 'post_author');

        $users = $this->db->table('users')->whereIn('ID', $counts->keys())->get()->keyBy('ID');
        $avatars = $this->avatars($counts->keys()->all());

        // Recipes can outlive their author's account: skip authors whose user is gone.
        return $counts->filter(fn ($recipes, $id) => $users->has($id))
            ->map(fn ($recipes, $id) => $this->card($users[$id], (int) $recipes, $avatars[$id] ?? ''))
            ->values()->all();
    }

    /** One author with one page of their recipes (most viewed first) and all their news, or null. */
    public function getBySlug(string $slug, int $page = 1, int $perPage = 24): ?array
    {
        $user = $this->db->table('users')->where('user_nicename', $slug)->first();
        if (! $user) {
            return null;
        }
        $recipes = $this->recipesQuery()->where('p.post_author', $user->ID)
            ->leftJoin('post_views_realtime as v', function ($join) {
                $join->on('v.post_id', '=', 'p.ID')
                    ->where('v.view_type', 'normal')
                    ->where('v.output_type', 'content');
            })
            ->orderByDesc('v.post_views_total');
        $list = $this->recipes->paginate($recipes, $page, $perPage);
        if ($list['total'] === 0) {
            return null;
        }

        // Average of the recipes' own ratings, ignoring unrated ones.
        $ratings = $this->db->table('postmeta')
            ->whereIn('post_id', $this->recipesQuery()->where('p.post_author', $user->ID)->pluck('p.ID'))
            ->where('meta_key', 'recipe_rating')
            ->pluck('meta_value')
            ->map(fn ($value) => (float) $value)
            ->filter();

        $visitors = app(AuthorRatings::class)->get((int) $user->ID);

        // HTML: the profile's bio has the visual editor; older bios are plain lines. Users have no
        // Polylang translations, so the English bio and SEO fields are the profile's own (foodies-user-profile.php).
        $profile = $this->db->table('usermeta')->where('user_id', $user->ID)
            ->whereIn('meta_key', ['description', ...array_values(self::ENGLISH_FIELDS), ...self::PROFILE_LINKS])->pluck('meta_value', 'meta_key');
        $bio = WpHtml::render($profile[Lang::isDefault() ? 'description' : self::ENGLISH_FIELDS['bio']] ?? '');

        // array_merge, not +: "recipes" is the count in the card and the page of recipes here.
        return array_merge($this->card($user, $list['total'], $this->avatars([$user->ID])[$user->ID] ?? ''), [
            'bio' => $bio,
            'since' => (int) substr($user->user_registered, 0, 4),
            'links' => $this->profileLinks($user->user_url, $profile),
            // Visitors' stars; until someone rates the author, the average of their recipes' ratings.
            'rating' => $visitors['average'] ?? ($ratings->isEmpty() ? null : round($ratings->avg(), 1)),
            'ratingCount' => $visitors['count'],
            'news' => app(News::class)->getByAuthor((int) $user->ID),
            'posts' => app(Blog::class)->getByAuthor((int) $user->ID),
            'seo' => Lang::isDefault() ? app(Seo::class)->forUser($user->user_nicename) : $this->englishSeo($profile),
        ], $list);
    }

    /** The author's own pages: the profile's website and Yoast's social links (Twitter is a username there). */
    private function profileLinks(string $website, $profile): array
    {
        $links = [$website, ...array_map(fn ($field) => trim($profile[$field] ?? ''), self::PROFILE_LINKS)];
        $twitter = array_search('twitter', self::PROFILE_LINKS, true) + 1;
        if ($links[$twitter] !== '' && ! str_starts_with($links[$twitter], 'http')) {
            $links[$twitter] = 'https://x.com/'.ltrim($links[$twitter], '@');
        }

        return array_values(array_unique(array_filter($links, fn ($url) => preg_match('~^https?://[^\s/]+\.[^\s]+$~i', $url))));
    }

    /** Head tags in Seo's shape from the profile's English title and description, or null without a title. */
    private function englishSeo($profile): ?array
    {
        $text = fn (string $field) => trim(html_entity_decode(strip_tags($profile[self::ENGLISH_FIELDS[$field]] ?? ''), ENT_QUOTES | ENT_HTML5)) ?: null;
        if (! $title = $text('title')) {
            return null;
        }
        $description = $text('description');

        return [
            'title' => $title, 'description' => $description, 'index' => true, 'follow' => true,
            'og' => ['title' => $title, 'description' => $description, 'type' => 'profile', 'image' => null, 'publishedTime' => null, 'modifiedTime' => null, 'siteName' => 'Foodies Academy'],
            'twitter' => ['card' => 'summary_large_image', 'title' => $title, 'description' => $description, 'image' => null],
        ];
    }

    /** WordPress user id of an author with published recipes, or null. */
    public function getId(string $slug): ?int
    {
        $id = $this->db->table('users')->where('user_nicename', $slug)->value('ID');

        return $id && $this->recipesQuery()->where('p.post_author', $id)->exists() ? (int) $id : null;
    }

    /** Published Russian recipes, without a select. */
    private function recipesQuery(): Builder
    {
        return $this->db->table('posts as p')
            ->where('p.post_type', 'recipe')
            ->where('p.post_status', 'publish')->tap(fn ($q) => app(Translations::class)->scope($q));
    }

    /** user_id => avatar URL ("artit_user_avatar" is an attachment id). */
    private function avatars(array $userIds): array
    {
        $ids = $this->db->table('usermeta')
            ->whereIn('user_id', $userIds)
            ->where('meta_key', 'artit_user_avatar')
            ->pluck('meta_value', 'user_id')
            ->map(fn ($id) => (int) $id)
            ->filter();
        $urls = app(Attachments::class)->urls($ids->values()->all());

        return $ids->map(fn ($id) => $urls[$id] ?? '')->filter()->all();
    }

    private function card(object $user, int $recipes, string $avatar): array
    {
        return [
            'id' => (int) $user->ID,
            'slug' => $user->user_nicename,
            // Russian names in Latin letters on the other languages' pages.
            'name' => Lang::isDefault() ? html_entity_decode($user->display_name, ENT_QUOTES | ENT_HTML5) : Str::transliterate(html_entity_decode($user->display_name, ENT_QUOTES | ENT_HTML5)),
            'avatar' => $avatar,
            'recipes' => $recipes,
        ];
    }
}
