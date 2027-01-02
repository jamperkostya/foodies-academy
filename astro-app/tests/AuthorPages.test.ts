import { experimental_AstroContainer as AstroContainer } from "astro/container";
import { afterAll, beforeAll, describe, expect, it, vi } from "vitest";
import AuthorsPage from "../src/pages/authors.astro";
import AuthorPage, { getStaticPaths } from "../src/pages/author/[slug]/[...page].astro";
import type { AuthorProfile, AuthorSummary } from "../src/types/author";
import type { News } from "../src/types/news";
import type { Recipe } from "../src/types/recipe";

// What GET /api/authors and /api/authors/{slug}?page=N return.
const authors: AuthorSummary[] = [
	{ id: 18, slug: "mariana", name: "Mariana Demidova", avatar: "https://foodies.academy/mariana.jpg", recipes: 50 },
	{ id: 4, slug: "re_editor", name: "Платон Щукин", avatar: "", recipes: 3 },
];
const recipe = (slug: string): Recipe => ({
	id: 1, slug, title: `Рецепт ${slug}`, image: "/img.jpg",
	categories: { course: {}, country: {} },
	time: "1 ч", minutes: 60, isNew: false, isTop: false, rating: 5, servings: 2, ingredients: [], comments: 0,
	views: { count: 0, short: "0" }, likes: { count: 0, short: "0" },
});
const news: News = { id: 7, slug: "krevetki", title: "Что полезно знать о креветках", excerpt: "…", category: "Новости", tags: [], image: "", date: "2022-05-23", dateText: "23 мая 2022", author: { slug: "re_editor", name: "Редактор" }, readTime: 2, commentCount: 0 };
const post: News = { ...news, id: 8, slug: "mango", title: "Как сушить манго" };
const profile = (author: AuthorSummary, extra: Partial<AuthorProfile>): AuthorProfile => ({
	...author, bio: "", since: 2019, rating: 4.8, news: [], posts: [], recipes: [recipe("borscht")], total: author.recipes, page: 1, pages: 1, ...extra,
});
const mariana = profile(authors[0], { pages: 3, recipes: [recipe("borscht"), recipe("paella")], links: ["https://www.instagram.com/mariana/"] });
const platon = profile(authors[1], { bio: "<p>Пишу о <strong>кухне</strong>.</p>", rating: null, news: [news], posts: [post] });

const requested: string[] = [];
beforeAll(() =>
	vi.stubGlobal("fetch", async (url: string) => {
		requested.push(url);
		const data = url.endsWith("/authors") ? authors : url.includes("/authors/re_editor") ? platon : mariana;
		return new Response(JSON.stringify({ data }));
	}),
);
afterAll(() => vi.unstubAllGlobals());

const render = async (slug: string, page?: string) =>
	(await AstroContainer.create()).renderToString(AuthorPage, { params: { slug, page } });

describe("/authors", () => {
	it("lists every author with a photo or initials and their recipe count", async () => {
		const html = await (await AstroContainer.create()).renderToString(AuthorsPage);

		expect(html).toContain('href="/author/mariana"');
		expect(html).toMatch(/<img class="avatar[^"]*"[^>]*src="https:\/\/foodies\.academy\/mariana\.jpg"/);
		expect(html).toMatch(/author-tile__count[^>]*>50 рецептов</);
		expect(html).toMatch(/<span class="avatar[^"]*"[^>]*>ПЩ</);
	});
});

describe("/author/[slug]", () => {
	it("builds every page of 24 recipes for every author", async () => {
		const paths = (await getStaticPaths()).map((path) => path.params);

		expect(paths).toEqual([
			{ slug: "mariana", page: undefined },
			{ slug: "mariana", page: "page/2" },
			{ slug: "mariana", page: "page/3" },
			{ slug: "re_editor", page: undefined },
		]);
	});

	it("shows the author from Laravel with their recipes and pages", async () => {
		const html = await render("mariana", "page/2");

		expect(requested).toContainEqual(expect.stringMatching(/\/authors\/mariana\?page=2$/));
		expect(html).toMatch(/<h1[^>]*>Mariana Demidova<\/h1>/);
		expect(html).toContain("На Foodies Academy с 2019 года");
		expect(html).toContain('href="/recipe/paella"');
		expect(html).toMatch(/href="\/author\/mariana\/page\/3"[^>]*data-load-more/);
	});

	it("shows only what WordPress has: no news tab, rating or bio when they are empty", async () => {
		const html = await render("mariana");

		expect(html).not.toContain('id="panel-posts"');
		expect(html).not.toContain('id="panel-news"');
		expect(html).not.toContain('class="author-bio');
		expect(html).toMatch(/author-hero__stat-value[^>]*>4\.8</);
		expect(html).not.toContain("Подписчиков");
	});

	it("adds the news tab and the bio when the author has them", async () => {
		const html = await render("re_editor");

		expect(html).toMatch(/role="tab"[^>]*>\s*Новости/);
		expect(html).toContain('href="/news/krevetki"');
		// Blog posts get their own tab and link into the blog.
		expect(html).toMatch(/role="tab"[^>]*>\s*Блог/);
		expect(html).toContain('href="/blog/mango"');
		expect(html).toContain("<p>Пишу о <strong>кухне</strong>.</p>");
		expect(html).not.toContain("средний рейтинг");
	});
});

describe("Author ProfilePage markup", () => {
	const profileSchema = (html: string) =>
		[...html.matchAll(/<script type="application\/ld\+json">(.*?)<\/script>/gs)]
			.map((m) => JSON.parse(m[1]))
			.find((data) => data["@type"] === "ProfilePage");

	it("describes the author as a Person with photo, recipe count and the @id recipes point to", async () => {
		const schema = profileSchema(await render("mariana"));

		expect(schema).toMatchObject({
			"@context": "https://schema.org",
			url: "https://foodies.academy/author/mariana",
			inLanguage: "ru",
			mainEntity: {
				"@type": "Person",
				"@id": "https://foodies.academy/author/mariana#person",
				name: "Mariana Demidova",
				image: "https://foodies.academy/mariana.jpg",
				sameAs: ["https://www.instagram.com/mariana/"],
				agentInteractionStatistic: { "@type": "InteractionCounter", interactionType: "https://schema.org/WriteAction", userInteractionCount: 50 },
			},
		});
		// No bio and no Yoast description: no made-up description.
		expect(schema.mainEntity.description).toBeUndefined();
	});

	it("takes the description from the bio text and leaves out an empty photo", async () => {
		const schema = profileSchema(await render("re_editor"));

		expect(schema.mainEntity.description).toBe("Пишу о кухне.");
		expect(schema.mainEntity).not.toHaveProperty("image");
		expect(schema.mainEntity).not.toHaveProperty("sameAs");
	});

	it("is only on the first page of the list", async () => {
		expect(profileSchema(await render("mariana", "page/2"))).toBeUndefined();
	});
});

describe("Author bio styles", () => {
	// The bio's own h2 at the site's 36px made a long word wider than a phone, and the page scrolled sideways.
	it("give the bio's headings a smaller size and let long words wrap", async () => {
		const { readFileSync } = await import("node:fs");
		const source = readFileSync(new URL("../src/pages/author/[slug]/[...page].astro", import.meta.url), "utf8");
		const bio = source.slice(source.indexOf(".author-bio {"), source.indexOf(".author-tabs {"));

		expect(bio).toContain("overflow-wrap: anywhere");
		expect(bio).toMatch(/:global\(h2\) \{\s*font-size: 26px;/);
	});
});
