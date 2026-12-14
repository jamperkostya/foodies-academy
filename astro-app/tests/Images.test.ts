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
});
