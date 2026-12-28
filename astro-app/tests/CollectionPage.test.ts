import { experimental_AstroContainer as AstroContainer } from "astro/container";
import { afterEach, describe, expect, it, vi } from "vitest";
import CollectionsPage from "../src/pages/collections.astro";
import CollectionPage from "../src/pages/collections/[slug]/[...page].astro";

const render = async (collection: object) => {
	vi.stubGlobal("fetch", async () => new Response(JSON.stringify({ data: { recipes: [], total: 24, page: 1, pages: 1, ...collection } })));
	const container = await AstroContainer.create();
	return container.renderToString(CollectionPage, { params: { slug: "x" }, partial: false });
};
const h1 = (html: string) => html.match(/<h1[^>]*>([\s\S]*?)<\/h1>/)?.[1].replace(/<[^>]+>/g, "").replace(/\s+/g, " ").trim();

describe("/collections/[slug]", () => {
	afterEach(() => vi.unstubAllGlobals());

	it("uses the collection's own heading and description", async () => {
		const html = await render({ title: "На Новый год", heading: "Новогодний стол 2027", description: "Что приготовить." });

		expect(h1(html)).toBe("Новогодний стол 2027");
		expect(html).toMatch(/<title>Новогодний стол 2027/);
		expect(html).toMatch(/<meta name="description" content="Что приготовить\."/);
	});

	it("shows the collection's text under the recipes", async () => {
		const html = await render({ title: "На Новый год", seoText: "<h2>План на 31 декабря</h2>" });

		expect(html).toContain("<h2>План на 31 декабря</h2>");
	});

	it("makes them of the title otherwise", async () => {
		const html = await render({ title: "С курицей", heading: null, description: null });

		expect(h1(html)).toBe("Рецепты с курицей");
		expect(html).toMatch(/<title>Рецепты с курицей/);
	});
});

describe("/collections", () => {
	afterEach(() => vi.unstubAllGlobals());

	it("lists every collection", async () => {
		vi.stubGlobal("fetch", async () => new Response(JSON.stringify({ data: [
			{ slug: "novogodniy-stol", title: "На Новый год", count: 24, image: "https://img.test/a.jpg" },
			{ slug: "s-kuricey", title: "С курицей", count: 56, image: "https://img.test/b.jpg" },
		] })));
		const container = await AstroContainer.create();
		const html = await container.renderToString(CollectionsPage, { partial: false });

		expect(h1(html)).toBe("Подборки рецептов");
		expect(html).toContain('<a href="/collections/novogodniy-stol" class="collection-card"');
		expect(html).toContain('<a href="/collections/s-kuricey" class="collection-card"');
		expect(html).toContain('<meta property="og:image" content="https://img.test/a.jpg">');
	});
	it("marks up its recipes as an ItemList, nothing without recipes", async () => {
		const html = await render({ title: "С курицей", recipes: [{ id: 1, slug: "kurica", title: "Курица", image: "/a.jpg", categories: {}, ingredients: [], views: { count: 0, short: "0" }, likes: { count: 0, short: "0" } }] });
		expect(html).toContain('"@type":"ItemList"');
		expect(html).toContain('{"@type":"ListItem","position":1,"url":"https://foodies.academy/recipe/kurica"}');

		expect(await render({ title: "Пусто" })).not.toContain('"ItemList"');
	});
});
