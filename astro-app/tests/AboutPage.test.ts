import { experimental_AstroContainer as AstroContainer } from "astro/container";
import { afterAll, beforeAll, describe, expect, it, vi } from "vitest";
import AboutPage from "../src/pages/about.astro";

const page = { title: "О проекте", content: "<p>Рецепты, проверенные поварами.</p>", excerpt: "", seoText: "", seo: null };
const authors = [
	{ id: 1, slug: "bazhenov", name: "Баженов Олег", avatar: "", recipes: 277 },
	{ id: 2, slug: "anna", name: "Анна", avatar: "", recipes: 3 },
];

describe("/about", () => {
	beforeAll(() => vi.stubGlobal("fetch", async (url: string) => new Response(JSON.stringify({
		data: url.includes("/pages/about") ? page : url.includes("/authors") ? authors : [],
	}))));
	afterAll(() => vi.unstubAllGlobals());

	it("lists every cook with recipes, linking to their pages", async () => {
		const html = await (await AstroContainer.create()).renderToString(AboutPage, { request: new Request("https://foodies.academy/about") });

		expect(html).toContain("Повара и авторы рецептов");
		expect(html).toMatch(/href="\/author\/bazhenov"[^>]*>[\s\S]*?Баженов Олег[\s\S]*?277 рецептов/);
		expect(html).toContain('href="/author/anna"');
	});
});
