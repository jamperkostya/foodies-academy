// Structured data (schema.org) as the text of a <script type="application/ld+json">.
// "<" is escaped so a value like "</script>" can't end the tag early.
export const jsonLd = (data: Record<string, unknown>) =>
	JSON.stringify({ "@context": "https://schema.org", ...data }).replace(/</g, "\\u003c");

/**
 * A list page's recipes as an ItemList of links (Google's "summary page" for a recipe carousel:
 * the recipes' own pages carry the full Recipe markup). Positions continue across the list's pages.
 */
export const recipeListJsonLd = (urls: string[], page: number, perPage: number) =>
	urls.length
		? jsonLd({
				"@type": "ItemList",
				itemListElement: urls.map((url, i) => ({ "@type": "ListItem", position: (page - 1) * perPage + i + 1, url })),
			})
		: "";

/** A step's short name for HowToStep: its first sentence, cut at a word under 80 characters. */
export const stepName = (text: string) => {
	const sentence = text.trim().split(/(?<=[.!?…])\s/)[0];
	if (sentence.length <= 80) return sentence;
	const cut = sentence.slice(0, 80);
	return `${cut.slice(0, cut.lastIndexOf(" ") > 40 ? cut.lastIndexOf(" ") : 80).replace(/[\s,;:—-]+$/, "")}…`;
};

/** One @id for an author, so a recipe's author and the author's profile page are the same Person. */
export const personId = (profileUrl: string) => `${profileUrl}#person`;
