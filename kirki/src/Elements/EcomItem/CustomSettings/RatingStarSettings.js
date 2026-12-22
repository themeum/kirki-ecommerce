import React from 'react';

const { kirki } = window;
const { Label, Wrapper, Tabs, Tab, Button, ImageLibrarySelector } = kirki.molecules;
const { ReplaceIcon } = kirki.icons;
const { __ } = window.wp.i18n;
const RATING_TABS = [
	{ value: 'preview', label: __('Preview', 'kirki-ecommerce') },
	{ value: 'active', label: __('Active', 'kirki-ecommerce') },
	{ value: 'inactive', label: __('Inactive', 'kirki-ecommerce') },
];
// Puts the uploaded SVG file's markup in the star's svg child.
// This method needs to be discussed.
const replaceStarIcon = async (starId, src) => {
	const iconId = kirki.getCanvasElement(starId)?.children?.find((id) => kirki.getCanvasElement(id)?.name === 'svg');
	if (!iconId) return;

	const response = await fetch(src, { credentials: 'same-origin' });
	if (!response.ok) return;

	const svg = new DOMParser().parseFromString(await response.text(), 'image/svg+xml').documentElement;
	if (svg.nodeName !== 'svg') return;

	kirki.updateElementProperties(iconId, { svgOuterHtml: new XMLSerializer().serializeToString(svg) });
};

const RatingStarSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const settings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
	const update = (changes) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, { settings: { ...currentSettings, ...changes } });
	};
	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={__('State', 'kirki-ecommerce')} />
				<Tabs
					value={Math.max(
						0,
						RATING_TABS.findIndex((tab) => tab.value === settings.state),
					)}
					onChange={(_ev, index) => update({ state: RATING_TABS[index].value })}
					scrollable={false}
					isSecondary
				>
					{RATING_TABS.map((tab) => (
						<Tab key={tab.value} label={tab.label} />
					))}
				</Tabs>
			</Wrapper>
			<ImageLibrarySelector
				category="svg"
				accept="image/svg+xml"
				libraryType="image/svg+xml"
				multiple={false}
				showLibraryTabs={false}
				value={settings.src || ''}
				onClick={(mediaItem) => {
					const src = mediaItem?.sources?.original || mediaItem?.url || '';
					if (!/\.svg(?:[?#]|$)/i.test(src)) return;
					update({ src });
					replaceStarIcon(elementId, src).catch((error) => console.error(error));
				}}
			>
				<Button secondary fullWidth text={__('Replace icon', 'kirki-ecommerce')} rightIcon={<ReplaceIcon />} />
			</ImageLibrarySelector>
		</Wrapper>
	);
};

export default RatingStarSettings;
