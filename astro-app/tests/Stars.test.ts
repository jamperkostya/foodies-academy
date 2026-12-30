import { experimental_AstroContainer as AstroContainer } from "astro/container";
import { readFileSync } from "node:fs";
import { describe, expect, it } from "vitest";
import Stars from "../src/components/ui/Stars.astro";

describe("Stars", () => {
	it("fills a share of the five stars by the rating", async () => {
		const container = await AstroContainer.create();
		expect(await container.renderToString(Stars, { props: { rating: 5 } })).toContain("--stars-fill: 100%");
		expect(await container.renderToString(Stars, { props: { rating: 4.5 } })).toContain("--stars-fill: 90%");
	});

	it("never shrinks beside wrapping text, or Firefox cuts the fifth star", () => {
		// The fill is a share of the block's width: a shrunk block leaves the last star half grey.
		const source = readFileSync(new URL("../src/components/ui/Stars.astro", import.meta.url), "utf8");
		const rule = source.match(/\n\.stars \{([^}]*)/)?.[1] ?? "";
		expect(rule).toMatch(/flex-shrink:\s*0/);
	});
});
