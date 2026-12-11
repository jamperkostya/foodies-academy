import { describe, expect, it } from "vitest";
import type { Recipe } from "../src/types/recipe";
import { recipeDescription } from "../src/utils/recipeDescription";

const ingredient = (name: string, amount = "1", unit = "шт") => ({ name, amount, unit, quantity: 1, notes: "", group: "" });

const cornDog = {
	title: "Корейский корн дог",
	description: "",
	categories: { course: { 1: "Уличная еда" }, country: { 2: "КОРЕЯ" } },
	complexity: "Очень легко",
	time: "13 мин",
	servings: 6,
	ingredients: [
		ingredient("Сосиски", "6"),
		ingredient("Сахар", "по вкусу", ""),
		ingredient("Панировочные сухари Панко", "30", "гр"),
		ingredient("Мука пшеничная", "300", "гр"),
		ingredient("Молоко", "2/3", "стакана"),
		ingredient("Сосиски", "2"),
		ingredient("Яйцо куриное"),
		ingredient("Разрыхлитель для теста", "10", "гр"),
	],
	seo: { title: "", description: "Как приготовить блюдо Корейский корн дог. Пошаговый рецепт с фотографиями и ингредиентами." },
} as unknown as Recipe;

describe("recipeDescription", () => {
	it("describes the dish by its facts instead of a templated Yoast description", () => {
		expect(recipeDescription(cornDog, "ru")).toBe(
			"Корейский корн дог — уличная еда, Корея. Очень легко, 13 мин, 6 порций. " +
				"Ингредиенты: сосиски, панировочные сухари панко, мука пшеничная, молоко, яйцо куриное.",
		);
	});

	it("keeps a description written by hand in Yoast", () => {
		const seo = { ...cornDog.seo!, description: "Хрустящие корн доги с моцареллой." };
		expect(recipeDescription({ ...cornDog, seo }, "ru")).toBe("Хрустящие корн доги с моцареллой.");
	});

	it("treats the English Yoast template as a template", () => {
		const seo = { ...cornDog.seo!, description: "How to make Korean Corn Dog at home: ingredients, step-by-step instructions and photos. A Foodies Academy recipe." };
		expect(recipeDescription({ ...cornDog, seo }, "en")).toMatch(/^Корейский корн дог — /);
	});

	it("uses the recipe's own description when Yoast has none", () => {
		expect(recipeDescription({ ...cornDog, seo: null, description: "Уличная еда Сеула." } as Recipe, "ru")).toBe("Уличная еда Сеула.");
	});

	it("leaves out what the recipe doesn't have", () => {
		const bare = { ...cornDog, seo: null, categories: { course: {}, country: {} }, complexity: "", time: "", servings: 0, ingredients: [] } as unknown as Recipe;
		expect(recipeDescription(bare, "ru")).toBe("Корейский корн дог.");
	});

	it("keeps short capitalised names such as США", () => {
		const usa = { ...cornDog, seo: null, categories: { course: {}, country: { 3: "США" } } } as unknown as Recipe;
		expect(recipeDescription(usa, "ru")).toMatch(/^Корейский корн дог — США\./);
	});
});
