import { experimental_AstroContainer as AstroContainer } from "astro/container";
import { afterAll, beforeAll, describe, expect, it, vi } from "vitest";

// What GET /api/recipes/top returns: the most viewed recipes.
const top = [
	{ title: "Тартар из лосося", slug: "tartar-iz-lososya" },
	{ title: "Сычуаньский хого", slug: "sychuanskij-hogo" },
];

describe("Footer: popular recipes", () => {
	let html: string;
	const requested: string[] = [];

	beforeAll(async () => {
		vi.stubGlobal("fetch", async (url: string) => {
			requested.push(url);
			return new Response(JSON.stringify({ data: url.includes("/recipes/top") ? top : [] }));
		});
		// The menu data is loaded when its module is imported, so import it after stubbing fetch.
		const { default: Footer } = await import("../src/components/layout/Footer.astro");
		html = await (await AstroContainer.create()).renderToString(Footer);
	});

	afterAll(() => vi.unstubAllGlobals());

	it("links the most viewed recipes from every page", () => {
		expect(html).toContain(">Популярные рецепты<");
		for (const recipe of top) expect(html).toMatch(new RegExp(`href="/recipe/${recipe.slug}" class="footer__link"[^>]*>${recipe.title}<`));
		expect(requested).toContainEqual(expect.stringMatching(/\/recipes\/top\?limit=10$/));
	});
});
