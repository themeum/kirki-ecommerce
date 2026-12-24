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

/**
 * Puts the picked SVG file's markup in the star's svg child. It stays inline, so the star's color styles apply to it.
 * Kirki cleans SVG files on upload (Media::sanitize_svg_file()), so this only checks that the file is an SVG.
 * One update for the markup and src, only after the file loaded, so the panel and the star never show different icons.
 */
const replaceStarIcon = async (starId, src) => {
	const response = await fetch(src, { credentials: 'same-origin' });
	if (!response.ok) throw new Error(`Could not load the icon: ${response.status}`);

	const svg = new DOMParser().parseFromString(await response.text(), 'image/svg+xml').documentElement;
	if (svg.nodeName !== 'svg' || svg.querySelector('parsererror')) throw new Error('The icon file is not a valid SVG.');

	const star = kirki.getCanvasElement(starId);
	const iconId = star?.children?.find((id) => kirki.getCanvasElement(id)?.name === 'svg');
	if (!iconId) throw new Error('The star has no svg element.');

	kirki.updateElementsProperties({
		elements: {
			[starId]: { settings: { ...star.properties?.settings, src } },
			[iconId]: { svgOuterHtml: new XMLSerializer().serializeToString(svg) },
		},
	});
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
					replaceStarIcon(elementId, src).catch((error) => {
						console.error(error);
						kirki.showToastMessage(
							'error',
							__('Could not replace the icon. Pick a valid SVG file.', 'kirki-ecommerce'),
						);
					});
				}}
			>
				<Button secondary fullWidth text={__('Replace icon', 'kirki-ecommerce')} rightIcon={<ReplaceIcon />} />
			</ImageLibrarySelector>
		</Wrapper>
	);
};

export default RatingStarSettings;
