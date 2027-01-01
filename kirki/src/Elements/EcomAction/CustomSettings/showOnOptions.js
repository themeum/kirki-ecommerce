const { kirki } = window;
const { __ } = window.wp.i18n;

/** "Show on" choices: every device, then each viewport of the site "and below", widest first. */
export const getShowOnOptions = () => {
	const viewports = kirki.getViewPortList();
	return [
		{ value: 'md', title: __('All devices', 'kirki-ecommerce') },
		...Object.keys(viewports)
			.filter((id) => id !== 'md')
			.sort((a, b) => viewports[b].value - viewports[a].value)
			.map((id) => ({ value: id, title: `${viewports[id].title} ${__('and below', 'kirki-ecommerce')}` })),
	];
};
