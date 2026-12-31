import { readFileSync } from "node:fs";
import { experimental_AstroContainer as AstroContainer } from "astro/container";
import { describe, expect, it } from "vitest";
import LastNewsSection from "../src/components/sections/LastNewsSection.astro";
import type { News } from "../src/types/news";

const news = (id: number, tags: string[] = []): News => ({
	id,
	slug: `news-${id}`,
	title: `Title ${id}`,
	excerpt: "See https://foodies.academy/recipe/a-very-long-slug-without-any-spaces",
	category: "Обновления сайта",
	tags,
	image: "",
	imageLarge: "",
	date: "2026-12-31",
	publishedAt: "2026-12-31T10:00:00+00:00",
	updatedAt: "2026-12-31T10:00:00+00:00",
	dateText: "31 декабря 2026",
	author: { slug: "admin", name: "Admin" },
	readTime: 2,
	commentCount: 0,
	views: 0,
});

const render = async (items: News[]) => {
	const container = await AstroContainer.create();
	return container.renderToString(LastNewsSection, { props: { news: items } });
};

describe("LastNewsSection", () => {
	it("shows no category, and tags only when there are some", async () => {
		const html = await render([news(1, ["Праздники"]), news(2)]);

		expect(html).not.toContain("Обновления сайта");
		expect(html.match(/class="news__tags/g)).toHaveLength(1);
		expect(html).toContain("Праздники");
	});

	// A link in an excerpt is one long word: with plain 1fr it widened the page past a phone's screen.
	it("does not let a long word widen its column", () => {
		const source = readFileSync(new URL("../src/components/sections/LastNewsSection.astro", import.meta.url), "utf8");

		expect(source).not.toMatch(/grid-template-columns:\s*1fr/);
		expect(source).toMatch(/grid-template-columns: minmax\(0, 1fr\);/);
		expect(source).toMatch(/overflow-wrap: anywhere/);
	});
});
