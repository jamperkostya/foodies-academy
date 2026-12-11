// Addresses typed into recipe text (steps): "…смотри здесь: https://foodies.academy/recipe/x"
// become links. Split into parts so the page renders them without raw HTML.
export type TextPart = { text: string; href?: string; external?: boolean };

const URL_PATTERN = /https?:\/\/[^\s<>"«»]+/g;
const SITE = /^https?:\/\/(www\.)?foodies\.academy(?=\/|$)/i;

export function linkify(text: string): TextPart[] {
	const parts: TextPart[] = [];
	let last = 0;
	for (const match of text.matchAll(URL_PATTERN)) {
		// A sentence's full stop or a closing bracket after the address is not part of it.
		const url = match[0].replace(/[.,;:!?)\]]+$/, "");
		const start = match.index!;
		if (start > last) parts.push({ text: text.slice(last, start) });
		// Our own pages open on the site itself, without the domain (works on dev too).
		const internal = SITE.test(url);
		parts.push({ text: url, href: internal ? url.replace(SITE, "") || "/" : url, external: !internal });
		last = start + url.length;
	}
	if (last < text.length) parts.push({ text: text.slice(last) });
	return parts;
}
