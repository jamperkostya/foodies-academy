import { pluralOf, t, type Lang } from "../i18n";
import type { Recipe } from "../types/recipe";

// Yoast descriptions written from one pattern say nothing about the dish.
const TEMPLATES = [/^Как приготовить блюдо /, /^How to make .+ A Foodies Academy recipe\.?$/s];

// The first ingredients of the recipe, without seasonings "to taste".
const MAIN_INGREDIENTS = 5;
const TO_TASTE = /по вкусу|to taste/i;

/** "КОРЕЯ" → "Корея": some cuisines are typed in capitals in WordPress; "США" stays. */
const unshout = (text: string) =>
	text.replace(/[\p{Lu}]{4,}/gu, (word) => word[0] + word.slice(1).toLocaleLowerCase());

/**
 * The recipe's description for its structured data: a description written in Yoast or WordPress,
 * else one made from the recipe's facts — kind, cuisine, difficulty, time, servings and main
 * ingredients — so that no two recipes share the same boilerplate.
 */
export function recipeDescription(recipe: Recipe, lang: Lang): string {
	const yoast = recipe.seo?.description?.trim() ?? "";
	if (yoast && !TEMPLATES.some((pattern) => pattern.test(yoast))) return yoast;
	if (recipe.description) return recipe.description;

	const kind = [
		...Object.values(recipe.categories.course).map((name) => name.toLocaleLowerCase()),
		...Object.values(recipe.categories.country).map(unshout),
	].join(", ");
	const servings = recipe.servings ? `${recipe.servings} ${pluralOf(lang, recipe.servings, [t(lang, "порция"), t(lang, "порции"), t(lang, "порций")])}` : "";
	const facts = [recipe.complexity, recipe.time, servings].filter(Boolean).join(", ");
	const ingredients = [...new Set(
		recipe.ingredients
			.filter((item) => !TO_TASTE.test(`${item.amount} ${item.unit}`))
			.map((item) => item.name.trim().toLocaleLowerCase()),
	)].filter(Boolean).slice(0, MAIN_INGREDIENTS);

	return [
		kind ? `${recipe.title} — ${kind}.` : `${recipe.title}.`,
		facts ? `${facts[0].toLocaleUpperCase()}${facts.slice(1)}.` : "",
		ingredients.length ? t(lang, "Ингредиенты: {list}.", { list: ingredients.join(", ") }) : "",
	].filter(Boolean).join(" ");
}
