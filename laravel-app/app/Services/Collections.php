<?php

namespace App\Services;

use App\Support\Lang;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Recipe collections ("С курицей", "С мясом"…): recipes with any of the listed ingredients,
 * or hand-picked ones ("На Новый год").
 * Ingredients are listed by exact name, because a name search mixes things up:
 * "кур" also finds "Яйцо куриное", "паст" finds "Томатная паста".
 */
class Collections
{
    private const COLLECTIONS = [
        // Picked by ID (an address may change), shown in this order. {year} is the coming one.
        // Its texts are about the whole menu: "горячее на Новый год" is the blog article's query.
        'novogodniy-stol' => [
            'title' => 'На Новый год',
            'title_en' => 'For New Year',
            'heading' => 'Новогодний стол {year}: меню, салаты и закуски с фото',
            'heading_en' => 'New Year {year} Menu: Salads, Starters and Mains',
            'description' => 'Что приготовить на Новый год {year}: меню на 6 человек и план на два дня. Оливье, сельдь под шубой, холодец, закуски и торты — пошагово с фото.',
            'description_en' => 'What to cook for New Year {year}: Olivier salad, cold starters, roast duck and turkey, and cakes. Step-by-step recipes with photos.',
            'months' => [11, 12, 1], // first in the list, and so on the home page
            'recipes' => [
                27967, 999, 17535, 27521, 12706, // salads: herring under a fur coat (the card's cover), Olivier, Caesar, shrimp cocktail, beet and herring
                996, 5045, 30394, 3757, 20908, 27938, 23342, 159, 14968, 21181, 3854, 1594, 13701, // starters: aspics (incl. borscht aspic and Ukrainian drahli), forshmak, herring, mock caviar, tartare, shrimp, cold meats, pâté, vitello tonnato
                1134, 882, 21273, 767, 12333, 2944, // mains: ducks, turkeys, pork knuckle, salmon
                12365, 5430, 13339, // cakes: Black Forest, Dobos, Santiago
            ],
        ],
        's-kuricey' => [
            'title' => 'С курицей',
            'title_en' => 'With Chicken',
            'ingredients' => ['Курица', 'Куриные бёдра', 'Куриное филе', 'Цыплёнок', 'Куриный фарш'],
        ],
        's-myasom' => [
            'title' => 'С мясом',
            'title_en' => 'With Meat',
            'ingredients' => [
                'Говядина', 'Говяжий фарш', 'Говяжья голень', 'Вырезка говяжья',
                'Свинина', 'Свинина постная', 'Фарш свиной', 'Свиная голяшка', 'Свиная вырезка', 'Свиной подчерёвок (грудинка)',
                'Телятина', 'Рубленая телятина', 'Телятина (мякоть)',
                'Баранина', 'Бараний фарш', 'Баранья лопатка', 'Баранья нога', 'Мясо ягненка',
                'Мясной фарш', 'Фарш',
            ],
        ],
        's-ryboy' => [
            'title' => 'С рыбой',
            'title_en' => 'With Fish',
            'ingredients' => [
                'Морская рыба', 'Рыба свежая', 'Рыба белая', 'Рыба морской черт', 'Речная рыба',
                'Лосось свежий', 'Стейк лосося', 'Филе лосося', 'Филе лосося со шкурой',
                'Треска', 'Треска филе', 'Тунец консервированный', 'Филе семги', 'Форель',
            ],
        ],
        's-pastoy' => [
            'title' => 'С пастой',
            'title_en' => 'With Pasta',
            'ingredients' => ['Спагетти', 'Черные спагетти', 'Макароны', 'Феттучини', 'Пенне'],
        ],
        // Not "Яичная лапша" or "Бычьи яйца".
        's-yaytsami' => [
            'title' => 'С яйцами',
            'title_en' => 'With Eggs',
            'ingredients' => [
                'Яйцо куриное', 'Яйцо куриное вареное', 'Яйцо перепелиное', 'Яйцо пашот',
                'Желток яичный', 'Белок яичный', 'Маринованные яйцо (ajitsuke tamago)',
            ],
        ],
    ];

    private ConnectionInterface $db;

    public function __construct(private Recipes $recipes)
    {
        $this->db = DB::connection('site');
    }

    /** Every collection with its recipe count and the cover of its most viewed recipe. */
    public function getAll(): array
    {
        return collect(self::COLLECTIONS)->sortBy(fn ($collection) => match (true) {
            ! isset($collection['months']) => 1,
            in_array(now()->month, $collection['months'], true) => 0,
            default => 2,
        })->map(function ($collection, $slug) {
            $top = $this->recipes->present($this->query($slug)->limit(1)->get(['p.*']));

            return [
                'slug' => $slug,
                'title' => Lang::text($collection['title'], $collection['title_en']),
                'count' => $this->query($slug)->distinct()->count('p.ID'),
                'image' => $top[0]['image'] ?? '',
            ];
        })->filter(fn ($collection) => $collection['count'] > 0)->values()->all();
    }

    /** One collection with one page of its recipes, most viewed first, or null. */
    public function getBySlug(string $slug, int $page = 1, int $perPage = 24): ?array
    {
        if (! isset(self::COLLECTIONS[$slug])) {
            return null;
        }

        return [
            'slug' => $slug,
            'title' => Lang::text(self::COLLECTIONS[$slug]['title'], self::COLLECTIONS[$slug]['title_en']),
            'heading' => $this->text($slug, 'heading'),
            'description' => $this->text($slug, 'description'),
            'seoText' => $this->seoText($slug),
        ] + $this->recipes->paginate($this->query($slug), $page, $perPage);
    }

    /** The collection's own text, or null: the site then makes one of its title. */
    private function text(string $slug, string $key): ?string
    {
        $collection = self::COLLECTIONS[$slug];
        if (! isset($collection[$key])) {
            return null;
        }

        return $this->withYear(Lang::text($collection[$key], $collection["{$key}_en"]));
    }

    /** HTML shown under the recipes, from database/content/collections/{slug}.{lang}.html, or null. */
    private function seoText(string $slug): ?string
    {
        $file = database_path("content/collections/$slug.".Lang::current().'.html');

        return is_file($file) ? $this->withYear(file_get_contents($file)) : null;
    }

    /** The year turns in July, so the page is ready for the holidays well ahead of them. */
    private function withYear(string $text): string
    {
        return str_replace('{year}', (string) now()->startOfMonth()->addMonths(6)->year, $text);
    }

    /** Published Russian recipes of the collection: the picked ones in their order, or with any of its ingredients, most viewed first. */
    private function query(string $slug): Builder
    {
        if ($ids = self::COLLECTIONS[$slug]['recipes'] ?? null) {
            $query = $this->db->table('posts as p')
                ->where('p.post_type', 'recipe')
                ->where('p.post_status', 'publish')->tap(fn ($q) => app(Translations::class)->scope($q))
                ->whereIn('p.ID', $ids);

            return $query->orderByRaw('FIELD('.$query->getGrammar()->wrap('p.ID').', '.implode(', ', $ids).')');
        }

        $termIds = $this->db->table('term_taxonomy as tt')
            ->join('terms as t', 't.term_id', '=', 'tt.term_id')
            ->where('tt.taxonomy', 'ingredient')
            ->whereIn('t.name', self::COLLECTIONS[$slug]['ingredients'])
            ->pluck('tt.term_taxonomy_id');

        return $this->db->table('posts as p')
            ->leftJoin('post_views_realtime as v', function ($join) {
                $join->on('v.post_id', '=', 'p.ID')
                    ->where('v.view_type', 'normal')
                    ->where('v.output_type', 'content');
            })
            ->where('p.post_type', 'recipe')
            ->where('p.post_status', 'publish')->tap(fn ($q) => app(Translations::class)->scope($q))
            // whereExists, not a join: a recipe with two of the ingredients shows up once
            ->whereExists(fn ($q) => $q->from('term_relationships as r')
                ->whereColumn('r.object_id', 'p.ID')
                ->whereIn('r.term_taxonomy_id', $termIds))
            ->orderByDesc('v.post_views_total');
    }
}
