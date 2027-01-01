// Yandex Advertising Network (РСЯ): context.js is loaded once per page, whoever asks first;
// the blocks queue up in yaContextCb until it arrives.
type Rtb = { yaContextCb?: (() => void)[]; Ya?: { Context: { AdvManager: { render: (options: object) => void } } } };

export function renderRsya(options: object): void {
	const w = window as unknown as Rtb;
	const queue = (w.yaContextCb ||= []);
	if (!document.querySelector("script[data-rsya]")) {
		const loader = document.createElement("script");
		loader.async = true;
		loader.src = "https://yandex.ru/ads/system/context.js";
		loader.dataset.rsya = "";
		document.head.append(loader);
	}
	queue.push(() => w.Ya?.Context.AdvManager.render(options));
}
