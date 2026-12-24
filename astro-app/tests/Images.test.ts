import { readdirSync, readFileSync } from "node:fs";
import { join } from "node:path";
import { describe, expect, it } from "vitest";

const SRC = join(__dirname, "../src");

describe("Photos", () => {
	// A CSS background loads at once even off screen, and Google Images doesn't index it.
	it("are <img> elements, not inline CSS backgrounds", () => {
		const files = readdirSync(SRC, { recursive: true, encoding: "utf8" }).filter((file) => /\.(astro|ts)$/.test(file));
		const offenders = files.filter((file) => /background(-image)?:\s*url\(|backgroundImage/.test(readFileSync(join(SRC, file), "utf8")));

		expect(offenders).toEqual([]);
	});

	// Without them the page jumps when photos arrive (CLS); the CSS still sets the shown size.
	it("cards, avatars and the gallery give the photo its width and height", () => {
		for (const file of ["components/recipes/RecipeCard.astro", "components/categories/CategoryCard.astro", "components/collections/CollectionCard.astro",
			"components/videos/VideoCard.astro", "components/videos/VideoPlayer.astro", "components/ui/Avatar.astro", "components/article/RecipeGallery.astro"]) {
			const img = readFileSync(join(SRC, file), "utf8").match(/<img\s[\s\S]*?\/>/)![0];
			expect(img, file).toMatch(/width=/);
			expect(img, file).toMatch(/height=/);
		}
	});
});
