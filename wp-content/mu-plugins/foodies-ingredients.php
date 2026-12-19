<?php
/**
 * Plugin Name: Foodies ingredients
 * Description: Merges duplicate ingredients ("Масло оливковое", "Оливковое масло") with WP-CLI.
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
	return;
}

/**
 * Merges the duplicates listed in a file: [{"to": "Масло оливковое", "from": ["Оливковое масло"]}].
 * The term with the most recipes stays (its address and translation with it) and is named "to";
 * the recipes of the others move to it, in their ingredient lists too: WP Ultimate Recipe makes
 * terms from the names there, so a merged one would come back on the next save. "en" renames the
 * English term; "notes" keeps what a name said of the cut or form ("Чеснок измельченный") as the
 * note of its rows. The old addresses are kept in term meta for the site's 301s (Laravel, Redirects).
 * Names that aren't there are skipped: safe to re-run.
 *
 * Deletes all revisions of recipes: restoring one would bring the merged names back.
 *
 *     wp foodies merge-ingredients ingredient-merges.json [--dry-run]
 */
WP_CLI::add_command('foodies merge-ingredients', function (array $args, array $assoc) {
	$merges = json_decode((string) @file_get_contents($args[0] ?? ''), true);
	if (!is_array($merges)) {
		WP_CLI::error('Not a file of merges: ' . ($args[0] ?? ''));
	}
	if (!function_exists('pll_get_term')) {
		WP_CLI::error('Polylang is not active.');
	}
	$dry = !empty($assoc['dry-run']);

	$terms = [];
	foreach (get_terms(['taxonomy' => 'ingredient', 'hide_empty' => false, 'lang' => 'ru']) as $term) {
		$terms[foodies_ingredient_name($term->name)][] = $term;
	}

	$plan = [];
	$notes = []; // name in a recipe => [language => note]
	$old_names = []; // term id => its name before the merge
	$ids = []; // merged term id => the one that stays
	$names = []; // name in a recipe => its new name
	$removed = 0;
	foreach ($merges as $merge) {
		$to = $merge['to'];
		$notes += $merge['notes'] ?? [];
		$group = [];
		foreach (array_unique([$to, ...$merge['from']]) as $name) {
			array_push($group, ...($terms[$name] ?? []));
			$names[$name] = $to;
		}
		if (!$group) {
			WP_CLI::warning("«{$to}»: no such ingredients, skipped.");
			continue;
		}
		$counts = [];
		foreach ($group as $term) {
			$counts[$term->term_id] = foodies_ingredient_recipes($term->term_id);
		}
		// Stable: "to" comes first among equals.
		usort($group, fn ($a, $b) => $counts[$b->term_id] <=> $counts[$a->term_id]);
		$keep = array_shift($group);
		foreach ([$keep, ...$group] as $term) {
			$ids[$term->term_id] = $keep->term_id;
			$old_names[$term->term_id] = foodies_ingredient_name($term->name);
		}
		if (!$group && foodies_ingredient_name($keep->name) === $to) {
			continue;
		}
		WP_CLI::log(sprintf(
			'«%s» /%s: %s',
			$to,
			$keep->slug,
			implode(' + ', array_map(fn ($t) => "{$t->name} ({$counts[$t->term_id]})", [$keep, ...$group]))
		));
		$removed += count($group);
		$plan[] = [$keep, $group, $to, $merge['en'] ?? null];
	}

	// Recipes first: once a term is gone, a re-run after a break couldn't tell where its rows go.
	WP_CLI::log('Recipes…');
	$recipes = foodies_merge_ingredient_rows($ids, $names, $notes, $old_names, $dry);
	if (!$dry) {
		WP_CLI::log('Terms…');
		foreach ($plan as $step) {
			foodies_merge_ingredient_terms(...$step);
		}
	}
	WP_CLI::log('Revisions…');
	$revisions = foodies_delete_recipe_revisions($dry);
	WP_CLI::success(($dry ? 'Dry run: ' : '') . "$removed ingredients merged, $recipes recipes changed, $revisions revisions deleted.");
});

function foodies_ingredient_name(string $name): string
{
	return trim(html_entity_decode($name, ENT_QUOTES | ENT_HTML5));
}

/** Published recipes with the ingredient: the term's own count includes ones deleted long ago. */
function foodies_ingredient_recipes(int $term_id): int
{
	$ids = get_objects_in_term($term_id, 'ingredient');

	return count(array_filter($ids, fn ($id) => get_post_type($id) === 'recipe' && get_post_status($id) === 'publish'));
}

/** @param WP_Term[] $others */
function foodies_merge_ingredient_terms(WP_Term $keep, array $others, string $name, ?string $english_name): void
{
	$english = (int) pll_get_term($keep->term_id, 'en');
	$english_slugs = [];
	foreach ($others as $term) {
		foreach (get_objects_in_term($term->term_id, 'ingredient') as $recipe) {
			wp_set_object_terms((int) $recipe, [$keep->term_id], 'ingredient', true);
		}
		// A text written for the ingredient, not the template, outlives its term.
		$text = (string) get_term_meta($term->term_id, 'seo_text', true);
		if (mb_strlen($text) >= 1500 && mb_strlen((string) get_term_meta($keep->term_id, 'seo_text', true)) < 1500) {
			update_term_meta($keep->term_id, 'seo_text', wp_slash($text));
		}
		foreach (['foodies_old_slug', 'foodies_old_slug_en'] as $key) {
			foreach (get_term_meta($term->term_id, $key) as $slug) {
				add_term_meta($keep->term_id, $key, $slug);
			}
		}
		add_term_meta($keep->term_id, 'foodies_old_slug', $term->slug);

		$translation = get_term((int) pll_get_term($term->term_id, 'en'), 'ingredient');
		wp_delete_term($term->term_id, 'ingredient');
		if ($translation instanceof WP_Term && $translation->term_id !== $english) {
			$english_slugs[] = $translation->slug;
			add_term_meta($keep->term_id, 'foodies_old_slug_en', $translation->slug);
			wp_delete_term($translation->term_id, 'ingredient');
		}
	}
	// The slug stays: wp_update_term() would keep it too, but not if a plugin makes one of the name.
	wp_update_term($keep->term_id, 'ingredient', ['name' => wp_slash($name), 'slug' => $keep->slug]);

	$term = $english ? get_term($english, 'ingredient') : null;
	if (!$term instanceof WP_Term) {
		return;
	}
	// The site showed both terms as one page, /en/ingredient/olive-oil and not olive-oil-2.
	$base = preg_replace('/-\d+$/', '', $term->slug);
	$slug = in_array($base, $english_slugs, true) ? $base : $term->slug;
	if ($slug !== $term->slug) {
		add_term_meta($keep->term_id, 'foodies_old_slug_en', $term->slug);
	}
	$new_name = $english_name ?? $term->name;
	if ($slug !== $term->slug || $new_name !== $term->name) {
		wp_update_term($english, 'ingredient', ['name' => wp_slash($new_name), 'slug' => $slug]);
	}
	if ($new_name !== $term->name) {
		$template = FOODIES_SEO_TEMPLATES['en']['ingredient']['text'];
		if (get_term_meta($english, 'seo_text', true) === str_replace('{name}', esc_html($term->name), $template)) {
			update_term_meta($english, 'seo_text', wp_slash(str_replace('{name}', esc_html($new_name), $template)));
		}
	}
}

/**
 * Points the ingredient lists of all recipes (drafts and translations too) at the terms that
 * stay; returns how many recipes changed. The posts' modified dates stay: their text is the same.
 */
function foodies_merge_ingredient_rows(array $ids, array $names, array $notes, array $old_names, bool $dry): int
{
	$changed = 0;
	foreach (get_posts(['post_type' => 'recipe', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'lang' => '']) as $id) {
		$rows = get_post_meta($id, 'recipe_ingredients', true);
		if (!is_array($rows)) {
			continue;
		}
		$lang = pll_get_post_language($id) ?: 'ru';
		$new = $rows;
		foreach ($rows as $k => $row) {
			if (!is_array($row)) {
				continue;
			}
			$term = (int) ($row['ingredient_id'] ?? 0);
			if (isset($ids[$term]) && $ids[$term] !== $term) {
				$new[$k]['ingredient_id'] = $ids[$term];
			}
			$name = foodies_ingredient_name((string) ($row['ingredient'] ?? ''));
			if (isset($names[$name]) && $names[$name] !== $name) {
				$new[$k]['ingredient'] = $names[$name];
			}
			// A translation's row has a translated name: what it was is known from its term.
			$note = $notes[$lang === 'ru' ? $name : ($old_names[$term] ?? '')][$lang] ?? '';
			$old_note = trim((string) ($row['notes'] ?? ''));
			// "Измельченная, мелко нарезанная" says it twice.
			$cut = '/нарез|рубл|измельч|т[её]рт|chopped|minced|grated/iu';
			if ($note !== '' && mb_stripos($old_note, $note) === false && !(preg_match($cut, $note) && preg_match($cut, $old_note))) {
				$new[$k]['notes'] = $old_note === '' ? $note : "$note, $old_note";
			}
		}
		if ($new === $rows) {
			continue;
		}
		$changed++;
		if ($dry) {
			continue;
		}
		update_post_meta($id, 'recipe_ingredients', wp_slash($new));
		// WP Ultimate Recipe's copy of the recipe's terms.
		foreach (['recipe_terms', 'recipe_terms_with_parents'] as $key) {
			$copy = get_post_meta($id, $key, true);
			if (is_array($copy['ingredient'] ?? null)) {
				$copy['ingredient'] = array_values(array_unique(array_map(fn ($term) => $ids[(int) $term] ?? $term, $copy['ingredient'])));
				update_post_meta($id, $key, wp_slash($copy));
			}
		}
	}

	return $changed;
}

/** Deletes the revisions and autosaves of all recipes, translations too; returns how many. */
function foodies_delete_recipe_revisions(bool $dry): int
{
	global $wpdb;
	$ids = $wpdb->get_col("SELECT r.ID FROM $wpdb->posts r JOIN $wpdb->posts p ON p.ID = r.post_parent WHERE r.post_type = 'revision' AND p.post_type = 'recipe'");
	if (!$dry) {
		foreach ($ids as $n => $id) {
			wp_delete_post_revision((int) $id);
			if (($n + 1) % 500 === 0) {
				WP_CLI::log('  ' . ($n + 1) . ' / ' . count($ids));
			}
		}
	}

	return count($ids);
}
