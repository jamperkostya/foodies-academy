import { describe, expect, it } from "vitest";
import { linkify } from "../src/utils/linkify";

describe("linkify", () => {
	it("turns a link to our own page into a path on the site", () => {
		expect(linkify("Рецепт смотри здесь: https://foodies.academy/recipe/persidskiy-parovoy-ris-chelo-chelo")).toEqual([
			{ text: "Рецепт смотри здесь: " },
			{ text: "https://foodies.academy/recipe/persidskiy-parovoy-ris-chelo-chelo", href: "/recipe/persidskiy-parovoy-ris-chelo-chelo", external: false },
		]);
	});

	it("leaves the full stop after an address out of it and marks other sites as external", () => {
		expect(linkify("См. https://example.com/a. Дальше")).toEqual([
			{ text: "См. " },
			{ text: "https://example.com/a", href: "https://example.com/a", external: true },
			{ text: ". Дальше" },
		]);
	});

	it("keeps text without addresses as it is", () => {
		expect(linkify("Варить 20 минут.")).toEqual([{ text: "Варить 20 минут." }]);
	});
});
