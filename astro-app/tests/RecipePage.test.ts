import { experimental_AstroContainer as AstroContainer } from "astro/container";
import { afterEach, describe, expect, it, vi } from "vitest";
import RecipePage from "../src/pages/recipe/[slug].astro";
import { jsonLd } from "../src/utils/jsonLd";
import type { Recipe } from "../src/types/recipe";

// A recipe as GET /api/recipes/{slug} returns it.
const apiRecipe: Recipe = {
	id: 1,
	slug: "borscht",
	title: "Украинский борщ",
	image: "https://foodies.academy/wp-content/uploads/borscht-601x601.jpg",
	categories: { course: { 267: "Супы" }, country: { 326: "Украина" } },
	time: "1 ч 40 мин",
	minutes: 100,
	isNew: false,
	isTop: true,
	rating: 4.8,
	ratingCount: 5,
	servings: 6,
	ingredients: [
		{ name: "Телятина", amount: "1", quantity: 1, unit: "кг", notes: "(голяшка, ребра)", group: "Для бульона" },
		{ name: "Свёкла", amount: "2", quantity: 2, unit: "шт", notes: "", group: "Для зажарки" },
		{ name: "Соль", amount: "по вкусу", quantity: null, unit: "", notes: "", group: "Для зажарки" },
	],
	comments: 12,
	reviews: [{ name: "Аня", date: "30 ноября 2018", text: "Классический рецепт, спасибо" }],
	prepTime: "20 мин",
	cookTime: "1 ч 20 мин",
	complexity: "Средне",
	calories: null,
	steps: [
		{ text: "Сварить бульон.", group: "Бульон" },
		{ text: "Снять пену.", group: "Бульон" },
		{ text: "Обжарить свёклу.", group: "Зажарка" },
	],
	author: { id: 18, slug: "mariana", name: "Mariana Demidova", avatar: "https://foodies.academy/mariana.jpg", recipes: 368 },
	tip: "<p>Свёклу добавляйте в самом конце.</p><ul><li>Подавайте с пампушками.</li></ul>",
	history: '<div class="wp-block-group origin-story"><p class="origin-story__lead">Борщ известен с XVI века.</p></div>',
	views: { count: 3512, short: "3.5K" },
	likes: { count: 940, short: "940" },
};

afterEach(() => vi.unstubAllGlobals());

const renderRecipe = async (slug: string, changes: Partial<Recipe> = {}) => {
	const fetch = vi.fn(async () => new Response(JSON.stringify({ data: { ...apiRecipe, ...changes } })));
	vi.stubGlobal("fetch", fetch);
	const recipe = apiRecipe;
	const html = await (await AstroContainer.create()).renderToString(RecipePage, { params: { slug } });
	// The page also has BreadcrumbList data (from the layout): pick the Recipe.
	const schemas = [...html.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)].map((m) => JSON.parse(m[1]));
	return { recipe, html, fetch, schema: schemas.find((data) => data["@type"] === "Recipe") };
};

describe("/recipe/[slug]", () => {
	it("loads the recipe from Laravel by its slug", async () => {
		const { fetch, html } = await renderRecipe("borscht");

		expect(fetch).toHaveBeenCalledWith(expect.stringMatching(/\/recipes\/borscht$/));
		expect(html).toContain(">Супы<");
		expect(html).toContain("Украина");
		expect(html).toContain("1 ч 40 мин");
	});

	it("shows the recipe's own title, rating and review count", async () => {
		const { recipe, html } = await renderRecipe("borscht");

		expect(html).toMatch(new RegExp(`<h1[^>]*>\\s*${recipe.title}`));
		expect(html.match(/<h1[^>]*>[\s\S]*?<\/h1>/)?.[0]).not.toMatch(/Карбонара/i);
		expect(html).toContain(`>${recipe.comments} отзыв`);
	});

	it("lists the ingredients by group for the recipe's servings", async () => {
		const { html, schema } = await renderRecipe("borscht");

		expect(html).toContain("на 6 порций");
		expect(html).toMatch(/ingredient-list__group[^>]*>Для бульона</);
		expect(html).toMatch(/data-base="1"[^>]*data-unit="кг"/);
		// "по вкусу" isn't a number, so it is shown but not rescaled
		expect(html).not.toMatch(/data-base="[^"]*"[^>]*data-unit=""/);
		expect(schema.recipeIngredient).toEqual(["1 кг Телятина (голяшка, ребра)", "2 шт Свёкла", "по вкусу Соль"]);
	});

	it("shows the recipe's comments and posts new ones to Laravel", async () => {
		const { html } = await renderRecipe("borscht");

		expect(html).toContain("Классический рецепт, спасибо");
		expect(html).toMatch(/data-action="[^"]*\/recipes\/borscht\/comments"/);
	});

	it("shows the recipes sharing the most ingredients as similar ones", async () => {
		const similar = (slug: string): Recipe => ({ ...apiRecipe, slug, title: `Похожий ${slug}`, similar: undefined });
		const { html } = await renderRecipe("borscht", { similar: [similar("shchi"), similar("rassolnik")] });

		expect(html).toContain('href="/recipe/shchi"');
		expect(html.indexOf("Похожий shchi")).toBeLessThan(html.indexOf("Похожий rassolnik"));
	});

	it("puts the in-feed ad card between the author and the similar recipes in the sidebar", async () => {
		const { html } = await renderRecipe("borscht");

		const ad = html.indexOf('class="feed-ad');
		expect(ad).toBeGreaterThan(html.indexOf('class="author-card'));
		expect(ad).toBeLessThan(html.indexOf('class="sidebar-list'));
	});

	it("leaves out the rating summary when there are no reviews or star ratings", async () => {
		const { html: empty } = await renderRecipe("borscht", { reviews: [], comments: 0, ratingCount: 0 });
		expect(empty).not.toContain('class="rating-summary');

		const { html } = await renderRecipe("borscht");
		expect(html).toContain('class="rating-summary');
	});

	it("describes the video recipe's video with its YouTube upload date", async () => {
		const { schema } = await renderRecipe("borscht", {
			youtubeId: "H89sF9Kdw_4",
			updatedAt: "2026-03-01T10:00:00+00:00",
			videoUploadedAt: "2022-04-01T06:00:00+00:00",
			videoDuration: "PT7M8S",
			videoThumbnail: "https://i.ytimg.com/vi/H89sF9Kdw_4/maxresdefault.jpg",
		});

		expect(schema.video).toMatchObject({
			"@type": "VideoObject",
			name: apiRecipe.title,
			thumbnailUrl: ["https://i.ytimg.com/vi/H89sF9Kdw_4/maxresdefault.jpg"],
			uploadDate: "2022-04-01T06:00:00+00:00",
			duration: "PT7M8S",
			embedUrl: "https://www.youtube.com/embed/H89sF9Kdw_4",
		});
		expect(schema.video.description).toBeTruthy();
		// A YouTube page is not the video file contentUrl is for.
		expect(schema.video.contentUrl).toBeUndefined();

		// Not synced from the channel: the recipe's publication, never its last edit.
		const { schema: unsynced } = await renderRecipe("borscht", { youtubeId: "H89sF9Kdw_4", updatedAt: "2026-03-01T10:00:00+00:00", publishedAt: "2019-07-20T09:00:00+00:00", videoUploadedAt: null });
		expect(unsynced.video.uploadDate).toBe("2019-07-20T09:00:00+00:00");
		// Not on the channel: hqdefault.jpg, which every video has, and no duration.
		expect(unsynced.video.thumbnailUrl).toEqual(["https://i.ytimg.com/vi/H89sF9Kdw_4/hqdefault.jpg"]);
		expect(unsynced.video.duration).toBeUndefined();

		const { schema: plain } = await renderRecipe("borscht", { youtubeId: null });
		expect(plain.video).toBeUndefined();
	});

	it("describes the recipe in its structured data by its facts", async () => {
		const { schema } = await renderRecipe("borscht");

		expect(schema.description).toMatch(/^.+ — супы, Украина\. /);
		expect(schema.description).toContain("Ингредиенты: ");
	});

	it("gives the publication date to the structured data", async () => {
		const { schema } = await renderRecipe("borscht", { publishedAt: "2018-11-30T10:00:00+00:00" });

		expect(schema.datePublished).toBe("2018-11-30T10:00:00+00:00");
	});

	it("shows recipes of the same country after the similar ones, linking to the country", async () => {
		const { html } = await renderRecipe("borscht", {
			fromCountry: [{ ...apiRecipe, slug: "salo", title: "Украинское сало" }],
			categoryLinks: { course: [], country: [{ name: "Украина", slug: "ukraina" }] },
		});

		const similarAt = html.indexOf(">Похожие</span>");
		const countryAt = html.indexOf(">Рецепты</span> из этой страны");
		expect(similarAt).toBeGreaterThan(-1);
		expect(countryAt).toBeGreaterThan(similarAt);
		expect(html.slice(countryAt)).toContain('href="/recipe/salo"');
		expect(html.slice(countryAt)).toContain('href="/category/ukraina"');
	});

	it("has no country block without recipes for it", async () => {
		const { html } = await renderRecipe("borscht", { fromCountry: [] });
		expect(html).not.toContain("из этой страны");
	});

	it("shows when a recipe was last edited, if after the day it was published", async () => {
		const { html, schema } = await renderRecipe("borscht", { publishedAt: "2019-07-20T20:52:44+00:00", updatedAt: "2020-08-04T07:07:45+00:00" });
		expect(html).toMatch(/<time class="recipe-updated"[^>]*datetime="2020-08-04T07:07:45\+00:00"[^>]*>Обновлено 4 августа 2020 г\.?<\/time>/);
		// At the end of the recipe, after the steps, not in the hero.
		expect(html.indexOf('class="recipe-updated"')).toBeGreaterThan(html.indexOf('id="instructions"'));
		expect(schema.dateModified).toBe("2020-08-04T07:07:45+00:00");

		const { html: same, schema: sameSchema } = await renderRecipe("borscht", { publishedAt: "2019-07-20T20:52:44+00:00", updatedAt: "2019-07-20T22:00:00+00:00" });
		expect(same).not.toContain("Обновлено");
		expect(sameSchema.dateModified).toBeUndefined();
	});

	it("lists the focus keyword and the recipe's descriptors as keywords", async () => {
		const { schema } = await renderRecipe("borscht", { focusKeyword: "борщ с пампушками", minutes: 25, youtubeId: "H89sF9Kdw_4" });
		expect(schema.keywords).toBe("борщ с пампушками, Средне, быстрый рецепт, видеорецепт");

		const { schema: bare } = await renderRecipe("borscht", { focusKeyword: "", complexity: "", youtubeId: null });
		expect(bare.keywords).toBeUndefined();
	});

	it("leaves the rating out of the structured data when the reviews have no stars", async () => {
		// Google: "rating out of range" for ratingValue 0, and the recipe loses its rich result.
		const { schema } = await renderRecipe("borscht", { rating: 0, ratingCount: 0, comments: 5 });

		expect(schema.aggregateRating).toBeUndefined();
	});

	it("marks up and shows the author's rating as one rating when readers gave no stars", async () => {
		// WP Ultimate Recipe's 5 stars and 11 comments without stars.
		const { schema, html } = await renderRecipe("borscht", { rating: 5, ratingCount: 0, comments: 11 });

		expect(schema.aggregateRating).toEqual({ "@type": "AggregateRating", ratingValue: 5, ratingCount: 1, bestRating: 5 });
		expect(schema.review).toBeUndefined();
		// The summary with bars is the readers' only.
		expect(html).not.toContain('class="rating-summary');
		const meta = html.match(/<div class="article-hero__meta[\s\S]*?<\/div>/)?.[0] ?? "";
		expect(meta).toContain("11 отзывов");
		expect(html).toMatch(/class="article-hero__meta[\s\S]*?class="stars[\s\S]*?<strong[^>]*>5<\/strong>/);
	});

	it("marks up readers' rating and their rated reviews, without replies", async () => {
		const reviews = [
			{ id: 1, name: "Аня", date: "1 мая 2024", publishedAt: "2024-05-01T10:00:00+00:00", text: "Вкусно", rating: 5 },
			{ id: 2, name: "Автор", date: "2 мая 2024", text: "Спасибо!", rating: 5, replyTo: "Аня" },
			{ id: 3, name: "Боря", date: "3 мая 2024", text: "Без звёзд" },
		];
		const { schema } = await renderRecipe("borscht", { rating: 5, ratingCount: 1, reviews });

		expect(schema.aggregateRating).toMatchObject({ ratingValue: 5, ratingCount: 1 });
		expect(schema.review).toEqual([
			{
				"@type": "Review",
				author: { "@type": "Person", name: "Аня" },
				datePublished: "2024-05-01T10:00:00+00:00",
				reviewBody: "Вкусно",
				reviewRating: { "@type": "Rating", ratingValue: 5, bestRating: 5 },
			},
		]);
	});

	it("splits the stars by the reviews' own ratings, without bars when there are none", async () => {
		const reviews = [
			{ name: "А", date: "1 мая 2024", text: "…", rating: 5 },
			{ name: "Б", date: "1 мая 2024", text: "…", rating: 5 },
			{ name: "В", date: "1 мая 2024", text: "…", rating: 3 },
			{ name: "Г", date: "1 мая 2024", text: "…", rating: 4 },
		];
		const { html } = await renderRecipe("borscht", { reviews, comments: 4 });
		const bars = [...html.matchAll(/rating-bar__label[^>]*>(\d)<[\s\S]*?rating-bar__percent[^>]*>(\d+)%/g)].map((m) => [m[1], m[2]]);
		expect(bars).toEqual([["5", "50"], ["4", "25"], ["3", "25"], ["2", "0"], ["1", "0"]]);

		const { html: unrated } = await renderRecipe("borscht");
		expect(unrated).toContain('class="rating-summary');
		expect(unrated).not.toContain("rating-summary__bars");
	});

	it("shows an ad right after the reviews", async () => {
		const { html } = await renderRecipe("borscht");

		// A placeholder: not a production build.
		const reviews = html.indexOf('id="reviews"');
		// Two: this one and the in-feed card in the sidebar.
		expect(html.match(/ad-slot--placeholder/g)).toHaveLength(2);
		expect(html.indexOf("ad-slot ad-slot--placeholder no-print\"")).toBeGreaterThan(html.indexOf("</section>", reviews));
	});

	it("invites the first comment when there are none yet", async () => {
		const { html: empty } = await renderRecipe("borscht", { reviews: [], comments: 0, ratingCount: 0 });
		expect(empty).toContain("Станьте первым, кто оставит комментарий для этого рецепта");

		const { html } = await renderRecipe("borscht");
		expect(html).not.toContain("Станьте первым");
	});

	it("shows the recipe's author with their recipe count", async () => {
		const { html, schema } = await renderRecipe("borscht");

		expect(html).toMatch(/author-card__name[^>]*>Mariana Demidova</);
		// The photo, the name and the button all lead to the author's page.
		expect(html).toMatch(/<a href="\/author\/mariana" class="author-card__link"[^>]*>\s*<img[^>]*src="https:\/\/foodies\.academy\/mariana\.jpg"[^>]*>\s*<strong[^>]*>Mariana Demidova</);
		expect(html).toMatch(/<a href="\/author\/mariana" class="btn btn--secondary author-card__btn"[^>]*>Профиль автора</);
		expect(html).toMatch(/author-card__info[^>]*>368 рецептов</);
		// The same @id as the Person on the author's profile page.
		expect(schema.author).toEqual({ "@type": "Person", "@id": "https://foodies.academy/author/mariana#person", name: "Mariana Demidova", url: "https://foodies.academy/author/mariana" });
	});

	it("shows the chef's tip from recipe_notes, and only when there is one", async () => {
		const { html } = await renderRecipe("borscht");

		expect(html).toContain("Совет от шефа");
		expect(html).toMatch(/tip-box__text[^>]*><p>Свёклу добавляйте в самом конце\.<\/p><ul><li>Подавайте с пампушками\.<\/li><\/ul>/);

		const { html: withoutTip } = await renderRecipe("borscht", { tip: null });
		expect(withoutTip).not.toContain("Совет от шефа");
	});

	it("renders the origin story from the CMS markup, and only when there is one", async () => {
		const { html } = await renderRecipe("borscht");

		expect(html).toContain('id="origin"');
		expect(html).toContain("Борщ известен с XVI века.");

		const { html: withoutStory } = await renderRecipe("borscht", { history: null });
		expect(withoutStory).not.toContain('id="origin"');
	});

	it("shows the steps with their group names and only the filled-in quick facts", async () => {
		const { html, schema } = await renderRecipe("borscht");

		expect(html).toContain("0 из 3 шагов");
		// A group is a heading of its own before its first step, not a part of the step.
		expect(html).toMatch(/<li class="step-list__group"[^>]*>Бульон<\/li>\s*<li class="step-list__item[^>]*>\s*<p[^>]*>\s*Сварить бульон\./);
		expect(html).toMatch(/<li class="step-list__group"[^>]*>Зажарка<\/li>\s*<li class="step-list__item[^>]*>\s*<p[^>]*>\s*Обжарить/);
		expect(html.match(/step-list__group/g)).toHaveLength(2);
		expect(html.match(/<li class="step-list__item/g)).toHaveLength(3);
		for (const value of ["20 мин", "1 ч 20 мин", "Средне"]) expect(html).toContain(`>${value}<`);
		expect(html).not.toContain("ккал");
		expect(schema.nutrition).toBeUndefined();
	});

	it("shows calories once, in the quick facts, and keeps them in the structured data", async () => {
		const { html, schema } = await renderRecipe("borscht", { calories: 440 });

		const visible = html.replace(/<script[\s\S]*?<\/script>/g, "");
		expect(visible.match(/440 ккал/g)).toHaveLength(1);
		expect(html).toContain("На порцию");
		expect(html).not.toContain('id="nutrition"');
		expect(schema.nutrition).toEqual({ "@type": "NutritionInformation", calories: "440 ккал" });
	});

	it("describes the recipe as schema.org Recipe structured data", async () => {
		const { recipe, schema } = await renderRecipe("borscht");

		expect(schema["@context"]).toBe("https://schema.org");
		expect(schema["@type"]).toBe("Recipe");
		expect(schema.name).toBe(recipe.title);
		expect(schema.image).toEqual([recipe.image]);
		expect(schema.totalTime).toBe(`PT${recipe.minutes}M`);
		expect(schema).toMatchObject({ recipeCategory: "Супы", recipeCuisine: "Украина" });
		expect(schema.aggregateRating).toMatchObject({ ratingValue: recipe.rating, ratingCount: recipe.ratingCount });
		expect(schema.recipeIngredient.length).toBeGreaterThan(0);
	});

	it("marks up grouped steps as HowToSection, ungrouped ones as HowToStep", async () => {
		const { schema, html } = await renderRecipe("borscht", { galleryLarge: ["https://foodies.academy/big.jpg"] });
		const step = (n: number, text: string) => ({
			"@type": "HowToStep",
			name: text,
			text,
			url: `https://foodies.academy/recipe/borscht#step-${n}`,
			image: "https://foodies.academy/big.jpg",
		});
		expect(schema.recipeInstructions).toEqual([
			{
				"@type": "HowToSection",
				name: "Бульон",
				url: "https://foodies.academy/recipe/borscht#step-group-1",
				itemListElement: [step(1, "Сварить бульон."), step(2, "Снять пену.")],
			},
			{ "@type": "HowToSection", name: "Зажарка", url: "https://foodies.academy/recipe/borscht#step-group-2", itemListElement: [step(3, "Обжарить свёклу.")] },
		]);
		// The urls lead to the page's own steps and group headings.
		expect(html).toMatch(/<li class="step-list__group"[^>]*id="step-group-2"[^>]*>Зажарка/);
		expect(html).toMatch(/<li class="step-list__item[^"]*"[^>]*id="step-3"/);

		const { schema: plain } = await renderRecipe("borscht", { steps: [{ text: "Сварить." }, { text: "Подать." }], galleryLarge: ["https://foodies.academy/big.jpg"] });
		expect(plain.recipeInstructions).toEqual([step(1, "Сварить."), step(2, "Подать.")]);
	});

	it("names a long step by its first sentence, cut at a word", async () => {
		const long = "Курицу нарезать очень тонкими полосками поперёк волокон, чтобы она готовилась буквально за одну минуту на сильном огне.";
		const { schema } = await renderRecipe("borscht", { steps: [{ text: "Лапшу запарить. Откинуть на дуршлаг." }, { text: long }] });
		expect(schema.recipeInstructions[0].name).toBe("Лапшу запарить.");
		expect(schema.recipeInstructions[1].name).toBe("Курицу нарезать очень тонкими полосками поперёк волокон, чтобы она готовилась…");
		expect(schema.recipeInstructions[1].name.length).toBeLessThanOrEqual(81);
	});

	it("leaves out totalTime when WordPress has no time, instead of PT0M", async () => {
		const { schema } = await renderRecipe("borscht", { minutes: 0, prepMinutes: 0, cookMinutes: 0 });
		expect(schema.totalTime).toBeUndefined();
		expect(schema.prepTime).toBeUndefined();
	});

	it("shows recipe_description under the title, nothing when it is empty", async () => {
		const { html } = await renderRecipe("borscht", { description: "Наваристый борщ на говяжьем бульоне." });
		expect(html).toMatch(/article-hero__desc[^>]*>Наваристый борщ на говяжьем бульоне\.</);

		const { html: empty } = await renderRecipe("borscht", { description: "" });
		expect(empty).not.toContain("article-hero__desc");
		expect(empty).not.toMatch(/Карбонара|римская паста/);
	});

	it("keeps a single cover photo without a carousel", async () => {
		const { html } = await renderRecipe("borscht", { gallery: ["https://foodies.academy/a.jpg"], youtubeId: null });

		expect(html).not.toContain("carousel--gallery");
		expect(html).not.toContain("data-hero-video");
		// A real <img> with the title as alt, not a CSS background: Google Images can index it.
		const img = html.match(/<img[^>]*class="article-hero__img"[^>]*>/)?.[0] ?? "";
		expect(img).toContain(`src="https://foodies.academy/wp-content/uploads/borscht-601x601.jpg"`);
		expect(img).toContain(`alt="Украинский борщ"`);
		expect(html).not.toMatch(/article-hero__img[^>]*background-image/);
	});

	it("fetches the first slide of the carousel first: the video's preview, or without a video the first photo", async () => {
		const gallery = ["https://foodies.academy/a-601x601.jpg", "https://foodies.academy/b-601x601.jpg"];
		const photos = (html: string) => [...html.matchAll(/<img[^>]*class="carousel__photo"[^>]*>/g)].map((m) => m[0]);

		const { html: plain } = await renderRecipe("borscht", { gallery, youtubeId: null });
		expect(photos(plain)[0]).toContain('fetchpriority="high"');
		expect(photos(plain)[1]).not.toContain("fetchpriority");

		const { html: video } = await renderRecipe("borscht", { gallery, youtubeId: "H89sF9Kdw_4" });
		expect(video.match(/<img[^>]*class="video-player__preview"[^>]*>/)?.[0]).toContain('fetchpriority="high"');
		expect(photos(video).join("")).not.toContain("fetchpriority");
	});

	it("gives the structured data the full-size photos when the API has them", async () => {
		const galleryLarge = ["https://foodies.academy/a.jpg", "https://foodies.academy/b.jpg"];
		const { html, schema } = await renderRecipe("borscht", {
			gallery: ["https://foodies.academy/a-601x601.jpg", "https://foodies.academy/b-601x601.jpg"],
			galleryLarge,
			youtubeId: null,
		});

		expect(schema.image).toEqual(galleryLarge);
		// The carousel keeps the lighter 601px photos.
		expect(html).toContain(`src="https://foodies.academy/a-601x601.jpg"`);
		expect(html).not.toContain(`src="https://foodies.academy/a.jpg"`);
	});

	it("offers larger sizes of the cover and the carousel's photos to sharp screens", async () => {
		const gallerySrcset = { [apiRecipe.image]: `${apiRecipe.image} 601w, https://foodies.academy/borscht-1024x1024.jpg 1024w` };
		const { html } = await renderRecipe("borscht", { gallerySrcset });
		const cover = html.match(/<img[^>]*class="article-hero__img"[^>]*>/)?.[0] ?? "";
		expect(cover).toContain("borscht-1024x1024.jpg 1024w");
		expect(cover).toContain("sizes=");

		// Only the first photo has larger sizes.
		const { html: carousel } = await renderRecipe("borscht", { gallery: [apiRecipe.image, "https://foodies.academy/b.jpg"], gallerySrcset });
		const photos = carousel.match(/<img[^>]*class="carousel__photo"[^>]*>/g) ?? [];
		expect(photos[0]).toContain("borscht-1024x1024.jpg 1024w");
		expect(photos[1]).not.toMatch(/srcset|sizes/);
	});

	it("gives preparation and cooking time to the structured data only together", async () => {
		const { schema } = await renderRecipe("borscht", { prepMinutes: 20, cookMinutes: 80 });
		expect(schema).toMatchObject({ prepTime: "PT20M", cookTime: "PT80M" });

		const { schema: salad } = await renderRecipe("borscht", { prepMinutes: 20, cookMinutes: 0 });
		expect(salad.prepTime).toBeUndefined();
		expect(salad.cookTime).toBeUndefined();
	});

	it("leads back to the dish type in the breadcrumbs", async () => {
		const { html } = await renderRecipe("borscht", { categoryLinks: { course: [{ name: "Супы", slug: "soups" }, { name: "Закуски", slug: "snacks" }], country: [] } });
		const crumbs = html.match(/<ol class="breadcrumbs__list"[\s\S]*?<\/ol>/)?.[0] ?? "";
		expect(crumbs).toMatch(/href="\/categories"[\s\S]*href="\/category\/soups"[^>]*>Супы<[\s\S]*Украинский борщ/);
		expect(crumbs).not.toContain("snacks");
	});

	it("shows no zero rating in the hero before the first review", async () => {
		const { html } = await renderRecipe("borscht", { rating: 0, comments: 0, reviews: [] });
		expect(html).not.toContain("article-hero__meta");

		// Reviews without stars: only their count.
		const { html: unrated } = await renderRecipe("borscht", { rating: 0, comments: 2 });
		const meta = unrated.match(/<div class="article-hero__meta[\s\S]*?<\/div>/)?.[0] ?? "";
		expect(meta).toContain("2 отзыва");
		expect(meta).not.toContain("stars");
	});

	it("shows the photos of similar recipes as images with the recipe's name", async () => {
		const { html } = await renderRecipe("borscht", { similar: [{ ...apiRecipe, slug: "shchi", title: "Щи", image: "https://foodies.academy/shchi.jpg" }] });
		const card = html.match(/<img[^>]*class="recipe-card__img"[^>]*>/)?.[0] ?? "";
		expect(card).toContain('src="https://foodies.academy/shchi.jpg"');
		expect(card).toContain('alt="Щи"');
		expect(html).toMatch(/<img[^>]*class="sidebar-list__img"[^>]*src="https:\/\/foodies\.academy\/shchi\.jpg"/);
	});

	it("puts two or more photos into a carousel", async () => {
		const gallery = ["https://foodies.academy/a.jpg", "https://foodies.academy/b.jpg"];
		const { html, schema } = await renderRecipe("borscht", { gallery, youtubeId: null });

		expect(html).toContain("carousel--gallery");
		expect(html.match(/class="carousel__photo"/g)).toHaveLength(2);
		expect(html).not.toContain("video-player");
		expect(schema.image).toEqual(gallery);
	});

	it("ends the carousel with an ad slide", async () => {
		const gallery = ["https://foodies.academy/a.jpg", "https://foodies.academy/b.jpg"];
		const { html } = await renderRecipe("borscht", { gallery, youtubeId: null });

		const slides = html.match(/class="carousel__slide[^"]*"/g)!;
		expect(slides).toHaveLength(3);
		expect(slides.at(-1)).toContain("carousel__slide--ad");
		expect(html).toMatch(/carousel__slide--ad[\s\S]*?ad-slot--placeholder/);
	});

	it("shows the video preview as the first slide and loads no player until clicked", async () => {
		const { html } = await renderRecipe("borscht", { gallery: ["https://foodies.academy/a.jpg"], youtubeId: "H89sF9Kdw_4" });

		const track = html.match(/carousel__track[\s\S]*$/)![0];
		expect(track.indexOf("video-player")).toBeLessThan(track.indexOf("carousel__photo"));
		expect(html).toContain('data-youtube-id="H89sF9Kdw_4"');
		expect(html).toContain("i.ytimg.com/vi/H89sF9Kdw_4/");
		expect(html).not.toContain("<iframe");
	});
});

describe("jsonLd", () => {
	it("can't close the script tag it is written into", () => {
		const text = jsonLd({ name: "</script><script>alert(1)</script>" });

		expect(text).not.toContain("</script>");
		expect(JSON.parse(text).name).toBe("</script><script>alert(1)</script>");
	});
});
