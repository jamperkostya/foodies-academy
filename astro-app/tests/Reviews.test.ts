import { experimental_AstroContainer as AstroContainer } from "astro/container";
import { describe, expect, it } from "vitest";
import Reviews from "../src/components/article/Reviews.astro";
import type { Review } from "../src/types/review";

const render = async (reviews: Review[], action?: string) =>
	(await AstroContainer.create()).renderToString(Reviews, { props: { reviews, withRating: true, action }, request: new Request("https://foodies.academy/recipe/borscht") });

describe("Reviews", () => {
	it("offers a reply to each saved review, revealed for logged-in visitors", async () => {
		const html = await render([{ id: 7, name: "Анна", date: "1 января 2026", text: "Вкусно", rating: 5 }], "https://api.foodies.academy/api/recipes/borscht/comments");

		expect(html).toMatch(/<button[^>]*class="review__reply-btn[^"]*"[^>]*data-id="7"[^>]*data-name="Анна"[^>]*hidden/);
		expect(html).toContain('class="reply-form');
	});

	it("has no reply form without an endpoint to send it to", async () => {
		expect(await render([{ id: 7, name: "Анна", date: "1 января 2026", text: "Вкусно" }])).not.toContain('class="reply-form');
	});
});
