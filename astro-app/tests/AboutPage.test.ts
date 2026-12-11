import { experimental_AstroContainer as AstroContainer } from "astro/container";
import { afterAll, beforeAll, describe, expect, it, vi } from "vitest";
import AboutPage from "../src/pages/about.astro";

const page = { title: "О проекте", content: "<p>Рецепты, проверенные поварами.</p>", excerpt: "", seoText: "", seo: null };
const authors = [
	{ id: 1, slug: "bazhenov", name: "Баженов Олег", avatar: "", recipes: 277 },
	{ id: 2, slug: "anna", name: "Анна", avatar: "", recipes: 3 },
];

// The 3D's dishes: a recipe without a photo is left out.
const top = [
	{ slug: "borshch", title: "Борщ", image: "https://foodies.academy/wp-content/uploads/borshch.jpg" },
	{ slug: "bez-foto", title: "Без фото", image: null },
];

describe("/about", () => {
	beforeAll(() => vi.stubGlobal("fetch", async (url: string) => new Response(JSON.stringify({
		data: url.includes("/pages/about") ? page : url.includes("/authors") ? authors : url.includes("/recipes/top") ? top : [],
	}))));
	afterAll(() => vi.unstubAllGlobals());

	it("lists every cook with recipes, linking to their pages", async () => {
		const html = await (await AstroContainer.create()).renderToString(AboutPage, { request: new Request("https://foodies.academy/about") });

		expect(html).toContain("Повара и авторы рецептов");
		expect(html).toMatch(/href="\/author\/bazhenov"[^>]*>[\s\S]*?Баженов Олег[\s\S]*?277 рецептов/);
		expect(html).toContain('href="/author/anna"');
	});

	it("serves the top recipes with photos in the 3D beside the title", async () => {
		const html = await (await AstroContainer.create()).renderToString(AboutPage, { request: new Request("https://foodies.academy/about") });

		expect(html).toMatch(/<h1 class="about-hero__title"[^>]*>О проекте<\/h1>/);
		const dishes = JSON.parse(html.match(/class="about-hero__canvas"[^>]*data-dishes="([^"]+)"/)![1].replaceAll("&quot;", '"'));
		expect(dishes).toEqual([{ title: "Борщ", href: "/recipe/borshch", image: expect.stringContaining("borshch.jpg") }]);
	});
});
