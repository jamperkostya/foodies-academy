<?php

namespace Tests\Feature;

use App\Services\SimilarRecipes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\SiteTestCase;

class RecipesApiTest extends SiteTestCase
{
    public function test_recipe_page_data(): void
    {
        $id = $this->recipe('borscht', ['post_title' => 'Борщ'], [
            'recipe_servings' => '4',
            'recipe_ingredients' => serialize([['ingredient' => 'Свёкла', 'amount' => '2', 'amount_normalized' => '2', 'unit' => 'шт', 'notes' => '', 'group' => '']]),
            'pld_like_count' => '10',
            'pld_dislike_count' => '3',
            'seo_text' => "Первый абзац\n\nВторой",
        ]);
        $this->term('course', 'soups', 'Супы', [$id]);
        $this->term('cuisine', 'ukraina', 'Украина', [$id]);

        $this->getJson('/api/recipes/borscht')
            ->assertOk()
            ->assertJsonPath('data.title', 'Борщ')
            ->assertJsonPath('data.servings', 4)
            ->assertJsonPath('data.ingredients.0.name', 'Свёкла')
            ->assertJsonPath('data.votes', ['like' => 10, 'dislike' => 3])
            // Cards show likes minus dislikes.
            ->assertJsonPath('data.likes.count', 7)
            ->assertJsonPath('data.seoText', '<p>Первый абзац</p>'."\n".'<p>Второй</p>')
            ->assertJsonPath('data.categoryLinks.course.0', ['name' => 'Супы', 'slug' => 'soups'])
            ->assertJsonPath('data.categoryLinks.country.0', ['name' => 'Украина', 'slug' => 'ukraina']);
    }

    public function test_the_home_slider_shows_published_top_recipes_the_last_marked_first(): void
    {
        $top = serialize(['top']);
        $this->recipe('new', ['post_date' => '2026-03-01 10:00:00'], ['type' => $top]);
        $this->recipe('plain');
        $this->recipe('draft', ['post_status' => 'draft'], ['type' => $top]);
        $this->recipe('old', ['post_date' => '2018-03-01 10:00:00'], ['type' => $top]);

        $recipes = $this->getJson('/api/recipes/featured')->assertOk()->json('data');
        $this->assertSame(['old', 'new'], array_column($recipes, 'slug'));
        $this->assertSame([true, true], array_column($recipes, 'isTop'));
        // More marked than shown: the recipe marked last is still there.
        $this->getJson('/api/recipes/featured?limit=1')->assertJsonPath('data.0.slug', 'old');
    }

    public function test_last_change_and_focus_keyword_for_the_structured_data(): void
    {
        $this->recipe('borscht', ['post_modified_gmt' => '2026-03-01 10:00:00'], ['_yoast_wpseo_focuskw' => ' борщ с пампушками ']);
        $this->recipe('plain', ['post_date_gmt' => '2025-05-02 08:00:00', 'post_modified_gmt' => '0000-00-00 00:00:00']);

        $this->getJson('/api/recipes/borscht')
            ->assertJsonPath('data.updatedAt', '2026-03-01T10:00:00+00:00')
            ->assertJsonPath('data.focusKeyword', 'борщ с пампушками');
        // Never changed: the publication date; no keyword: "".
        $this->getJson('/api/recipes/plain')
            ->assertJsonPath('data.updatedAt', '2025-05-02T08:00:00+00:00')
            ->assertJsonPath('data.focusKeyword', '');
    }

    public function test_video_upload_date_is_the_youtube_one(): void
    {
        $this->recipe('borscht', ['post_modified_gmt' => '2026-03-01 10:00:00'], ['recipe_video_embed' => 'https://www.youtube.com/watch?v=H89sF9Kdw_4']);
        $this->makePost('video', 'borscht-video', [], [
            'youtube_id' => 'H89sF9Kdw_4', 'youtube_published_at' => '2022-04-01T06:00:00+00:00',
            'youtube_duration' => '7:08', 'youtube_thumbnail' => 'https://i.ytimg.com/vi/H89sF9Kdw_4/maxresdefault.jpg',
        ]);
        $this->recipe('unsynced', [], ['recipe_video_embed' => 'https://www.youtube.com/watch?v=zzzzzzzzzzz']);
        $this->recipe('plain');

        $this->getJson('/api/recipes/borscht')
            ->assertJsonPath('data.videoUploadedAt', '2022-04-01T06:00:00+00:00')
            ->assertJsonPath('data.videoDuration', 'PT7M8S')
            ->assertJsonPath('data.videoThumbnail', 'https://i.ytimg.com/vi/H89sF9Kdw_4/maxresdefault.jpg');
        // A video that isn't on the channel, and a recipe without one.
        $this->getJson('/api/recipes/unsynced')
            ->assertJsonPath('data.videoUploadedAt', null)
            ->assertJsonPath('data.videoDuration', null)
            ->assertJsonPath('data.videoThumbnail', null);
        $this->getJson('/api/recipes/plain')->assertJsonPath('data.videoUploadedAt', null);
    }

    public function test_sitemap_lists_every_recipe_with_its_photos_in_full_size(): void
    {
        $photo = fn (string $file) => tap($this->makePost('attachment', $file), fn ($id) => $this->meta($id, '_wp_attachment_metadata', serialize([
            'file' => "2018/11/$file.jpg", 'sizes' => ['medium' => ['file' => "$file-601x601.jpg"]],
        ])));
        $cover = $photo('cover');
        $second = $photo('second');
        $this->recipe('borscht', ['post_modified_gmt' => '2026-03-01 10:00:00'], ['gallery' => serialize([(string) $cover, (string) $second])]);
        $this->recipe('draft', ['post_status' => 'draft']);
        $uploads = config('services.academy.uploads_url');

        $this->getJson('/api/recipes/sitemap')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'borscht')
            ->assertJsonPath('data.0.modified', '2026-03-01T10:00:00+00:00')
            ->assertJsonPath('data.0.images', ["$uploads/2018/11/cover.jpg", "$uploads/2018/11/second.jpg"]);
    }

    public function test_gallery_video_and_description(): void
    {
        $photo = fn (string $file) => tap($this->makePost('attachment', $file), fn ($id) => $this->meta($id, '_wp_attachment_metadata', serialize([
            'file' => "2018/11/$file.jpg", 'sizes' => ['medium' => ['file' => "$file-601x601.jpg"]],
        ])));
        [$cover, $second] = [$photo('cover'), $photo('second')];
        $this->recipe('carbonara', [], [
            '_thumbnail_id' => (string) $cover,
            'gallery' => serialize([(string) $cover, (string) $second]),
            'recipe_video_embed' => 'https://www.youtube.com/watch?v=H89sF9Kdw_4&t=13s',
            'recipe_description' => ' Паста без сливок. ',
        ]);
        $this->recipe('plain', [], ['recipe_video_embed' => '123123123']);

        $uploads = rtrim(config('services.academy.uploads_url'), '/');
        $this->getJson('/api/recipes/carbonara')
            ->assertJsonPath('data.gallery', ["$uploads/2018/11/cover-601x601.jpg", "$uploads/2018/11/second-601x601.jpg"])
            // Originals for structured data: Google wants photos of 1200px and more.
            ->assertJsonPath('data.galleryLarge', ["$uploads/2018/11/cover.jpg", "$uploads/2018/11/second.jpg"])
            ->assertJsonPath('data.youtubeId', 'H89sF9Kdw_4')
            ->assertJsonPath('data.description', 'Паста без сливок.');
        // Not a YouTube link: no video; no photos: an empty gallery.
        $this->getJson('/api/recipes/plain')
            ->assertJsonPath('data.youtubeId', null)
            ->assertJsonPath('data.gallery', [])
            ->assertJsonPath('data.galleryLarge', [])
            ->assertJsonPath('data.description', '');
    }

    public function test_video_history_and_cover_from_the_old_theme_fields(): void
    {
        // The live database keeps them in the ACF fields "video" and "history", and has no featured
        // images: the cover is the first photo of the gallery.
        $photo = $this->makePost('attachment', 'pasta');
        $this->meta($photo, '_wp_attachment_metadata', serialize(['file' => '2018/11/pasta.jpg']));
        $this->recipe('carbonara', [], [
            'video' => 'https://youtu.be/H89sF9Kdw_4',
            'history' => '<p>Рим, 1944 год.</p>',
            'gallery' => serialize([(string) $photo]),
        ]);
        $cover = rtrim(config('services.academy.uploads_url'), '/').'/2018/11/pasta.jpg';

        $this->getJson('/api/recipes/carbonara')
            ->assertJsonPath('data.youtubeId', 'H89sF9Kdw_4')
            ->assertJsonPath('data.history', '<p>Рим, 1944 год.</p>')
            ->assertJsonPath('data.image', $cover)
            ->assertJsonPath('data.gallery', [$cover]);
        $this->getJson('/api/recipes/new')->assertJsonPath('data.0.image', $cover);
    }

    public function test_plain_text_tip_and_history_become_paragraphs(): void
    {
        // WP Ultimate Recipe's editor saves the notes as plain lines, without <p>.
        $this->recipe('olivier', [], [
            'recipe_notes' => "*Вместо рябчиков — перепела.\r\n\r\n** Икру можно заменить.",
            'history' => "Придуман в 1860-х.\n\nРецепт держали в секрете.",
        ]);

        $this->getJson('/api/recipes/olivier')
            ->assertJsonPath('data.tip', "<p>*Вместо рябчиков — перепела.</p>\n<p>** Икру можно заменить.</p>")
            ->assertJsonPath('data.history', "<p>Придуман в 1860-х.</p>\n<p>Рецепт держали в секрете.</p>");
    }

    public function test_slug_with_underscore_and_unknown_recipe(): void
    {
        $this->recipe('fua_gra-terrine');

        $this->getJson('/api/recipes/slugs')->assertJsonPath('data', ['fua_gra-terrine']);
        $this->getJson('/api/recipes/fua_gra-terrine')->assertOk();
        $this->getJson('/api/recipes/no-such-recipe')->assertNotFound();
    }

    public function test_rating_is_the_average_of_approved_reviews(): void
    {
        $id = $this->recipe('pasta', [], ['recipe_rating' => '3']);
        $this->comment($id, 'Анна', [], 5);
        $this->comment($id, 'Олег', [], 4);
        $this->comment($id, 'Спам', ['comment_approved' => '0'], 1);

        $this->getJson('/api/recipes/pasta')
            ->assertJsonPath('data.rating', 4.5)
            ->assertJsonPath('data.ratingCount', 2);
    }

    public function test_unrated_recipe_keeps_the_wp_ultimate_recipe_rating(): void
    {
        $this->recipe('salad', [], ['recipe_rating' => '3']);

        $this->getJson('/api/recipes/salad')->assertJsonPath('data.rating', 3)->assertJsonPath('data.ratingCount', 0);
    }

    public function test_yoast_seo_fields(): void
    {
        $this->recipe('borscht');
        Http::fake(['wordpress.test/wp-json/wp/v2/recipe*' => Http::response([[
            'yoast_head_json' => [
                'title' => 'Борщ — рецепт',
                'description' => 'Как сварить борщ',
                'robots' => ['index' => 'noindex', 'follow' => 'follow'],
                'og_title' => 'Борщ',
                'og_image' => [['url' => 'https://img.test/borscht.jpg', 'width' => 1200, 'height' => 630, 'type' => 'image/jpeg']],
                'twitter_card' => 'summary_large_image',
            ],
        ]])]);

        $this->getJson('/api/recipes/borscht')
            ->assertJsonPath('data.seo.title', 'Борщ — рецепт')
            ->assertJsonPath('data.seo.description', 'Как сварить борщ')
            ->assertJsonPath('data.seo.index', false)
            ->assertJsonPath('data.seo.og.image.url', 'https://img.test/borscht.jpg');
        Http::assertSent(fn ($request) => str_contains($request->url(), 'slug=borscht'));
    }

    public function test_a_recipe_has_its_publication_date(): void
    {
        $this->recipe('borscht', ['post_date_gmt' => '2018-11-30 10:00:00']);

        $this->getJson('/api/recipes/borscht')->assertJsonPath('data.publishedAt', '2018-11-30T10:00:00+00:00');
    }

    public function test_recipes_from_the_same_country_leave_out_the_similar_ones(): void
    {
        $borscht = $this->recipe('borscht');
        $salo = $this->recipe('salo');
        $varenyky = $this->recipe('varenyky');
        $holubtsi = $this->recipe('holubtsi');
        $sushi = $this->recipe('sushi');
        $this->term('cuisine', 'ukraine', 'Украина', [$borscht, $salo, $varenyky, $holubtsi]);
        $this->term('cuisine', 'japan', 'Япония', [$sushi]);
        // Varenyky share an ingredient with the borscht: a similar recipe, so not repeated.
        $this->term('ingredient', 'kartofel', 'Картофель', [$borscht, $varenyky]);
        foreach ([$salo => 10, $holubtsi => 50] as $id => $views) {
            $this->site()->table('post_views_realtime')->insert(['post_id' => $id, 'view_type' => 'normal', 'output_type' => 'content', 'post_views_total' => $views]);
        }

        $data = $this->getJson('/api/recipes/borscht')->json('data');

        $this->assertSame(['varenyky'], array_column($data['similar'], 'slug'));
        // Most viewed first.
        $this->assertSame(['holubtsi', 'salo'], array_column($data['fromCountry'], 'slug'));
    }

    public function test_similar_recipes_are_matched_by_product_and_rare_ones_count_more(): void
    {
        $shuba = $this->recipe('shuba');
        $hering = $this->recipe('rote-bete-hering');
        $soup = $this->recipe('soup');
        $salad = $this->recipe('salad');
        $cake = $this->recipe('cake');
        // The same products under different terms; salt is in most recipes.
        $this->term('ingredient', 'seld-slabosolenaya', 'Сельдь слабосоленая', [$shuba]);
        $this->term('ingredient', 'seledka', 'Селёдка дунайка', [$hering]);
        $this->term('ingredient', 'svyokla', 'Свёкла', [$shuba]);
        $this->term('ingredient', 'svekla-krasnaya', 'Свекла красная', [$hering]);
        $this->term('ingredient', 'sol', 'Соль', [$shuba, $soup, $salad]);
        $this->term('ingredient', 'muka', 'Мука', [$cake]);
        $this->term('course', 'salats', 'Салаты', [$shuba, $salad]);

        // The salad beats the soup with the same ingredient: the same dish type. The cake shares none.
        $this->assertSame(
            ['rote-bete-hering', 'salad', 'soup'],
            array_column($this->getJson('/api/recipes/shuba')->json('data.similar'), 'slug'),
        );
    }

    public function test_the_primary_dish_type_goes_first(): void
    {
        $id = $this->recipe('shuba');
        $this->term('course', 'snacks', 'Закуски', [$id]);
        $salads = $this->term('course', 'salats', 'Салаты', [$id]);
        $slugs = fn () => array_column($this->getJson('/api/recipes/shuba')->json('data.categoryLinks.course'), 'slug');

        $this->assertSame(['snacks', 'salats'], $slugs());

        $this->meta($id, '_yoast_wpseo_primary_course', (string) $salads);
        Cache::flush();
        $this->assertSame(['salats', 'snacks'], $slugs());
    }

    public function test_a_part_of_a_plant_is_not_the_product(): void
    {
        $this->assertSame('имбир', SimilarRecipes::product('Корень имбиря'));
        $this->assertSame(SimilarRecipes::product('Мята сушеная'), SimilarRecipes::product('Листья мяты'));
        $this->assertNotSame(SimilarRecipes::product('Корень сельдерея'), SimilarRecipes::product('Корень имбиря'));
        $this->assertSame('лавров', SimilarRecipes::product('Лавровый лист'));
    }

    public function test_recipe_without_ingredients_has_no_similar_ones(): void
    {
        $this->recipe('plain');
        $this->term('ingredient', 'sol', 'Соль', [$this->recipe('soup')]);

        $this->getJson('/api/recipes/plain')->assertOk()->assertJsonPath('data.similar', []);
    }

    public function test_times_in_minutes_and_larger_photo_sizes(): void
    {
        $cover = $this->makePost('attachment', 'cover');
        $this->meta($cover, '_wp_attachment_metadata', serialize(['file' => '2026/01/cover.jpg', 'sizes' => [
            'medium' => ['file' => 'cover-601x601.jpg', 'width' => 601],
            'large' => ['file' => 'cover-1024x1024.jpg', 'width' => 1024],
            // Cropped: not for the srcset.
            'post-thumbnail' => ['file' => 'cover-825x510.jpg', 'width' => 825],
        ]]));
        $small = $this->makePost('attachment', 'small');
        $this->meta($small, '_wp_attachment_metadata', serialize(['file' => '2026/01/small.jpg', 'sizes' => ['medium' => ['file' => 'small-601x601.jpg', 'width' => 601]]]));
        $this->recipe('borscht', [], [
            '_thumbnail_id' => (string) $cover, 'gallery' => serialize([(string) $small]),
            'recipe_prep_time' => '20', 'recipe_prep_time_text' => 'минут', 'recipe_cook_time' => '1,5', 'recipe_cook_time_text' => 'часа',
        ]);
        $uploads = config('services.academy.uploads_url').'/2026/01';

        $data = $this->getJson('/api/recipes/borscht')->json('data');

        $this->assertSame([20, 90], [$data['prepMinutes'], $data['cookMinutes']]);
        $this->assertSame(["$uploads/cover-601x601.jpg" => "$uploads/cover-601x601.jpg 601w, $uploads/cover-1024x1024.jpg 1024w"], $data['gallerySrcset']);
    }

    public function test_photo_alt_and_title_from_the_media_library(): void
    {
        $photo = function (string $file, string $title, ?string $alt) {
            $id = $this->makePost('attachment', $file, ['post_title' => $title]);
            $this->meta($id, '_wp_attachment_metadata', serialize(['file' => "2026/01/$file.jpg", 'sizes' => ['medium' => ['file' => "$file-601x601.jpg", 'width' => 601]]]));
            if ($alt !== null) {
                $this->meta($id, '_wp_attachment_image_alt', $alt);
            }

            return (string) $id;
        };
        $cover = $photo('cover', 'Борщ с пампушками на столе', 'Борщ в тарелке');
        $camera = $photo('dsc01753', 'DSC01753', '');
        $copy = $photo('rabas', 'rabas_169 копия', 'Кальмары в кляре');
        $this->recipe('borscht', [], ['_thumbnail_id' => $cover, 'gallery' => serialize([$camera, $copy])]);
        $uploads = config('services.academy.uploads_url').'/2026/01';

        $this->getJson('/api/recipes/borscht')->assertJsonPath('data.photoTexts', [
            "$uploads/cover-601x601.jpg" => ['alt' => 'Борщ в тарелке', 'title' => 'Борщ с пампушками на столе'],
            "$uploads/rabas-601x601.jpg" => ['alt' => 'Кальмары в кляре'],
        ]);
    }
}
