import { describe, expect, it } from "vitest";
import { htaccess } from "../src/build/htaccess";

describe(".htaccess", () => {
	it("sends old blog addresses to /blog and leaves site pages alone", () => {
		const text = htaccess(["receipes", "about"], ["about"]);

		expect(text).toContain("RewriteRule ^receipes(/feed)?$ /blog/receipes [R=301,L]");
		expect(text).not.toContain("/blog/about");
	});

	it("moves old taxonomy addresses and drops the slash at the end", () => {
		const text = htaccess([]);

		// Old page numbers run past the new last page: to the first one.
		expect(text).toContain("RewriteRule ^(course|cuisine)/([^/]+)(/page/[0-9]+)?(/feed)?$ /category/$2 [R=301,L]");
		// The empty /course and /cuisine pages are gone: their lists.
		expect(text).toContain("RewriteRule ^course$ /categories [R=301,L]");
		expect(text).toContain("RewriteRule ^cuisine$ /kitchens [R=301,L]");
		expect(text).toContain("RewriteRule ^receipes$ /categories [R=301,L]");
		expect(text).toContain("RewriteRule ^recipe/persidskiy-kebab-$ /recipe/persidskiy-kebab-kubide-kabab-koobideh [R=301,L]");
		expect(text).toContain("RewriteRule ^ingredient/krevetki-langustinyi$ /ingredient/langustinyi [R=301,L]");
		expect(text).toContain("RewriteRule ^recipe(/page/[0-9]+)?$ /categories [R=301,L]");
		// The recipe list's pages go to /categories before the rule for a recipe's subpages takes them.
		expect(text.indexOf("^recipe(/page")).toBeLessThan(text.indexOf("^recipe/([^/]+)/.+$"));
		expect(text).toContain("RewriteRule ^(.+)/$ /$1 [R=301,L]");
		expect(text).toContain("RewriteRule ^(sitemap_index|[a-z_]+-sitemap[0-9]*)\\.xml$ /sitemap.xml [R=301,L]");
		// The slash rule comes before the one that serves the .html files.
		expect(text.indexOf("^(.+)/$")).toBeLessThan(text.indexOf("/$1.html"));
	});

	it("sends /recipe/x.html and /index.html to the address without .html, but only when asked for", () => {
		const text = htaccess([]);
		const asked = 'RewriteCond %{THE_REQUEST} "^\\S+ /[^?\\s]*\\.html[?\\s]"';

		expect(text).toContain(`${asked}\nRewriteRule ^(?:(.+)/)?index\\.html$ /$1 [R=301,L]`);
		expect(text).toContain(`${asked}\nRewriteRule ^(.+)\\.html$ /$1 [R=301,L]`);
		// Before the rule that serves recipe/x.html for /recipe/x.
		expect(text.indexOf("^(.+)\\.html$")).toBeLessThan(text.indexOf("RewriteRule ^(.+)$ /$1.html [L]"));
	});

	it("checks the .html file of the whole address, so /news/feed is a 404 and not a rewrite loop", () => {
		const text = htaccess([]);

		expect(text).toContain("RewriteCond %{DOCUMENT_ROOT}/$1.html -f\nRewriteRule ^(.+)$ /$1.html [L]");
		expect(text).not.toContain("%{REQUEST_FILENAME}");
	});

	it("sends a feed to its page: a blog post's in one step, before the rule for any feed", () => {
		const text = htaccess(["rizotto"]);

		expect(text).toContain("RewriteRule ^(.+)/feed$ /$1 [R=301,L]");
		expect(text).toContain("RewriteRule ^feed$ / [R=301,L]");
		expect(text.indexOf("^rizotto(/feed)?$")).toBeLessThan(text.indexOf("^(.+)/feed$"));
		// A recipe's feed goes with its other subpages to the recipe.
		expect(text.indexOf("^recipe/([^/]+)/.+$")).toBeLessThan(text.indexOf("^(.+)/feed$"));
	});

	it("answers old like buttons, spam downloads and WordPress's search with 410 Gone", () => {
		const text = htaccess([]);

		expect(text).toContain(
			"RewriteCond %{QUERY_STRING} (^|&)act=(un)?like(&|$) [OR]\nRewriteCond %{QUERY_STRING} (^|&)(download|kcccount|attachment_id)= [NC]\nRewriteRule ^ - [G]",
		);
		expect(text).toContain("RewriteCond %{QUERY_STRING} (^|&)s=\nRewriteRule ^(index\\.php|en)?$ - [G]");
		// Before the redirects, so /recipe/page/69?act=like is gone and not moved.
		expect(text.indexOf("act=(un)?like")).toBeLessThan(text.indexOf("^recipe(/page"));
	});

	it("leads renamed ingredients, old pages and list pages that are gone to what replaced them", () => {
		const text = htaccess([], [], { ids: [], slugs: [{ from: "recipe/tom-yam", to: "/recipe/goulash" }] });

		expect(text).toContain("RewriteRule ^kontakty$ /contacts [R=301,L]");
		expect(text).toContain("RewriteRule ^ingredient/kalmar$ /ingredient/kalmary [R=301,L]");
		// Only when the page's file isn't there.
		expect(text).toContain("RewriteCond %{DOCUMENT_ROOT}/$1/page/$2.html !-f\nRewriteRule ^((?:en/)?(?:category|ingredient|author|collections)/[^/]+)/page/([0-9]+)$ /$1 [R=301,L]");
		// WordPress's old slug belongs to a post rewritten into another dish.
		expect(text.indexOf("/recipe/tom-yam-gung-nam-khon")).toBeLessThan(text.indexOf("/recipe/goulash"));
	});

	it("leads shortlinks and changed recipe slugs to the pages, skipping the shortlinks for other addresses", () => {
		const text = htaccess([], [], {
			ids: [
				{ id: 159, to: "/recipe/tartar-iz-lososya" },
				{ id: 564, to: "/blog/rizotto" },
			],
			slugs: [
				{ from: "recipe/sous-chimichurri-chimichurri", to: "/recipe/sous-chimichurri" },
				{ from: "recipe/гаспачо", to: "/recipe/gaspacho" },
			],
		});

		expect(text).toContain("RewriteCond %{QUERY_STRING} !(^|&)p=[0-9]+(&|$)\nRewriteRule ^ - [S=2]");
		expect(text).toContain(
			"RewriteCond %{QUERY_STRING} (^|&)p=159(&|$)\nRewriteRule ^(index\\.php)?$ /recipe/tartar-iz-lososya [R=301,L,QSD]",
		);
		expect(text).toContain("RewriteRule ^recipe/sous-chimichurri-chimichurri$ /recipe/sous-chimichurri [R=301,L]");
		expect(text).toContain("RewriteRule ^recipe/гаспачо$ /recipe/gaspacho [R=301,L]");
		// [S=2] skips exactly the two shortlink rules.
		const skipped = text.split("[S=2]")[1].split("\n").filter((line) => line.startsWith("RewriteRule"));
		expect(skipped.slice(0, 2).every((line) => line.includes("[R=301,L,QSD]"))).toBe(true);
		expect(skipped[2]).not.toContain("QSD");
	});

	it("has no skip rule without shortlinks", () => {
		expect(htaccess([])).not.toContain("[S=");
	});
});
