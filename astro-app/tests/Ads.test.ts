import { experimental_AstroContainer as AstroContainer } from "astro/container";
import { afterEach, describe, expect, it, vi } from "vitest";
import YandexRtb from "../src/components/ui/YandexRtb.astro";
import YandexTopAd from "../src/components/ui/YandexTopAd.astro";
import { adNetworkScript } from "../src/data/ads";

const networkIn = (timeZone: string) => {
	vi.spyOn(Intl, "DateTimeFormat").mockReturnValue({ resolvedOptions: () => ({ timeZone }) } as Intl.DateTimeFormat);
	const root = { dataset: {} as Record<string, string> };
	new Function("document", adNetworkScript)({ documentElement: root });
	return root.dataset.ads;
};

afterEach(() => vi.restoreAllMocks());

describe("ad network by region", () => {
	it("gives РСЯ to Russia, Belarus and Kazakhstan, AdSense to the rest", () => {
		expect(["Europe/Moscow", "Asia/Vladivostok", "Europe/Minsk", "Asia/Almaty"].map(networkIn)).toEqual(["rsya", "rsya", "rsya", "rsya"]);
		expect(["Europe/Berlin", "Europe/Kyiv", "America/New_York", ""].map(networkIn)).toEqual(["adsense", "adsense", "adsense", "adsense"]);
	});

	it("puts the РСЯ block only on foodies.academy", async () => {
		const container = await AstroContainer.create();
		expect(await container.renderToString(YandexRtb, { props: { host: "foodies.academy" } })).toContain('id="yandex_rtb_R-A-20761013-12"');
		expect(await container.renderToString(YandexRtb, { props: { host: "dev.foodies.academy" } })).not.toContain("yandex_rtb_");
	});

	it("takes another block, e.g. the one above the ingredients", async () => {
		const container = await AstroContainer.create();
		const html = await container.renderToString(YandexRtb, { props: { host: "foodies.academy", block: "R-A-20761013-14", before: true } });
		expect(html).toContain('id="yandex_rtb_R-A-20761013-14"');
		expect(html).toContain("rtb-slot--before");
	});
});

describe("РСЯ top banner", () => {
	it("is marked only on foodies.academy, with its own block", async () => {
		const container = await AstroContainer.create();
		expect(await container.renderToString(YandexTopAd, { props: { host: "foodies.academy" } })).toContain('data-rsya-top="R-A-20761013-13"');
		expect(await container.renderToString(YandexTopAd, { props: { host: "dev.foodies.academy" } })).not.toContain("data-rsya-top");
	});
});
