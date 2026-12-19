<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Recipes similar to a given one by their ingredients. The ingredient terms are typed by hand, so
 * one product has several ("Свёкла" and "Свекла красная"): they are compared by product, and a rare
 * product (herring) counts for more than one found everywhere (salt).
 */
class SimilarRecipes
{
    /** Recipes of the same dish type go first among equally close ones. */
    private const SAME_COURSE = 1.5;

    /** Other names of a product: its key => the key it is compared by. */
    private const SYNONYMS = ['селедк' => 'сельд'];

    /** The part of a plant comes before its name: "Корень имбиря" is ginger, not celery root. */
    private const PARTS = ['корень', 'листья', 'лист', 'семена'];

    public function __construct(private Translations $translations) {}

    /** Ids of the most similar published recipes, closest first; newest first when equal. */
    public function ids(int $postId, int $limit = 10): Collection
    {
        $rows = DB::connection('site')->table('term_relationships as r')
            ->join('term_taxonomy as tt', 'tt.term_taxonomy_id', '=', 'r.term_taxonomy_id')
            ->join('terms as t', 't.term_id', '=', 'tt.term_id')
            ->join('posts as p', 'p.ID', '=', 'r.object_id')
            ->whereIn('tt.taxonomy', ['ingredient', 'course'])
            ->where('p.post_type', 'recipe')
            ->where('p.post_status', 'publish')
            ->tap(fn ($q) => $this->translations->scope($q))
            ->orderByDesc('p.post_date')
            ->get(['p.ID', 'tt.taxonomy', 't.term_id', 't.name']);

        $products = [];
        $courses = [];
        $keys = [];
        foreach ($rows as $row) {
            if ($row->taxonomy === 'course') {
                $courses[$row->ID][$row->term_id] = true;
            } else {
                $products[$row->ID][$keys[$row->name] ??= self::product($row->name)] = true;
            }
        }
        $own = $products[$postId] ?? [];
        $usedIn = array_count_values(array_merge(...array_map('array_keys', array_values($products))));

        return collect($products)
            ->except($postId)
            ->map(function ($theirs, $id) use ($own, $products, $usedIn, $courses, $postId) {
                $score = 0;
                foreach (array_intersect_key($theirs, $own) as $product => $_) {
                    $score += log(1 + count($products) / $usedIn[$product]);
                }

                return array_intersect_key($courses[$id] ?? [], $courses[$postId] ?? []) ? $score * self::SAME_COURSE : $score;
            })
            ->filter()
            ->sortDesc()
            ->take($limit)
            ->keys();
    }

    /** "Свекла красная", "Свёкла" → "свекл": the first word that isn't an adjective, without its ending. */
    public static function product(string $name): string
    {
        $name = str_replace('ё', 'е', mb_strtolower(html_entity_decode($name, ENT_QUOTES | ENT_HTML5)));
        $words = preg_split('/[^\p{L}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
        $word = collect($words)->first(fn ($word) => mb_strlen($word) > 2 && ! in_array($word, self::PARTS, true) && ! preg_match('/(ый|ий|ой|ая|яя|ое|ее|ые|ие)$/u', $word)) ?? $words[0] ?? $name;
        $key = preg_replace('/[аеиоуыэюяьй]+$/u', '', $word) ?: $word;

        return self::SYNONYMS[$key] ?? $key;
    }
}
