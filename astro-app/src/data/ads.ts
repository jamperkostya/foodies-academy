// AdSense units (Ads → By ad unit). The same unit may stand on several pages.
export const AD_UNITS = {
	beforeComments: "6273637916",
	afterComments: "7652112859",
	feed: { unit: "7368061889", layoutKey: "-6q+ek+16-3w+4d" },
};

// In a card grid an in-feed ad goes after every AD_EVERY-th card. Grid pages of the same size
// plus the ad keep the rows full.
export const AD_EVERY = 5;

// Yandex Advertising Network (РСЯ) block. Readers in Russia, Belarus and Kazakhstan get it instead of every
// AdSense unit, the rest get AdSense. A static site knows no IP: the region is the browser's time zone,
// as for the cookie consent (SiteCounters.astro). BaseLayout marks <html data-ads="rsya|adsense">.
export const RSYA_BLOCK = "R-A-20761013-12";
// Banner pinned to the top of the screen on every page (YandexTopAd.astro).
// Above the recipe ingredients.
export const RSYA_INGREDIENTS_BLOCK = "R-A-20761013-14";
export const RSYA_TOP_BLOCK = "R-A-20761013-13";
export const RSYA_ZONES = [
	// Russia
	"Europe/Kaliningrad", "Europe/Moscow", "Europe/Simferopol", "Europe/Kirov", "Europe/Volgograd", "Europe/Astrakhan",
	"Europe/Saratov", "Europe/Ulyanovsk", "Europe/Samara", "Asia/Yekaterinburg", "Asia/Omsk", "Asia/Novosibirsk",
	"Asia/Barnaul", "Asia/Tomsk", "Asia/Novokuznetsk", "Asia/Krasnoyarsk", "Asia/Irkutsk", "Asia/Chita", "Asia/Yakutsk",
	"Asia/Khandyga", "Asia/Vladivostok", "Asia/Ust-Nera", "Asia/Magadan", "Asia/Sakhalin", "Asia/Srednekolymsk",
	"Asia/Kamchatka", "Asia/Anadyr", "W-SU",
	// Belarus
	"Europe/Minsk",
	// Kazakhstan
	"Asia/Almaty", "Asia/Qyzylorda", "Asia/Qostanay", "Asia/Aqtobe", "Asia/Aqtau", "Asia/Atyrau", "Asia/Oral",
];

// Run in <head> before the page is drawn, so the other network's slots never take space.
export const adNetworkScript = `(function(){var z="";try{z=Intl.DateTimeFormat().resolvedOptions().timeZone||"";}catch(e){}document.documentElement.dataset.ads=${JSON.stringify(RSYA_ZONES)}.indexOf(z)>=0?"rsya":"adsense";})();`;
