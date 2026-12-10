import React from 'react';
import { getDrawerViewport } from './filterDrawerViewport';
import { toggleOverlayMeta } from '../../EcomWrapper/CustomSettings/utils';

const { kirki } = window;
const { Label, Wrapper, Select, ToggleButton, Flex } = kirki.molecules;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const POSITION_OPTIONS = [
	{ value: 'left', title: __('Left', 'kirki-ecommerce') },
	{ value: 'right', title: __('Right', 'kirki-ecommerce') },
];

const APPLY_OPTIONS = [
	{ value: 'instant', title: __('Instant', 'kirki-ecommerce') },
	{ value: 'view-result', title: __('View result', 'kirki-ecommerce') },
];

const VIEWPORT_OPTIONS = [
	{ value: 'md', title: __('Desktop & below', 'kirki-ecommerce') },
	{ value: 'tablet', title: __('Tablet & below', 'kirki-ecommerce') },
	{ value: 'mobileLandscape', title: __('Mobile landscape & below', 'kirki-ecommerce') },
	{ value: 'mobile', title: __('Mobile & below', 'kirki-ecommerce') },
];

const findDrawerPanel = (trigger) => {
	const targets = Object.keys(trigger?.properties?.interactions?.elementAsTrigger?.click?.custom?.[0]?.data || {});
	const panels = targets.map((id) => kirki.getCanvasElement(id)).filter((element) =>
		element?.children?.length && targets.includes(element.parentId),
	);
	if (panels.length === 1) return panels[0];

	// Find the same dedicated or inline panel as the storefront, within the nearest shared ancestor.
	const findPanels = (element, matches) => {
		if (!element) return [];
		if (matches(element)) return [element];
		return (element.children || []).flatMap((id) => findPanels(kirki.getCanvasElement(id), matches));
	};
	for (let scope = kirki.getCanvasElement(trigger?.parentId); scope; scope = kirki.getCanvasElement(scope.parentId)) {
		const dedicated = findPanels(scope, (element) => element.properties?.type === 'filter-panel');
		if (dedicated.length === 1) return dedicated[0];
		const inline = findPanels(scope, (element) => element.properties?.customAttributes?.['kirki-ecom-wrapper'] === 'filters-section');
		if (inline.length === 1) return inline[0];
	}
	return null;
};

const FilterDrawerSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const getSettings = () =>
		kirki.getCanvasElement(elementId)?.properties?.settings || {};
	const [settings, setSettings] = useState(getSettings);
	const viewports = kirki.getViewPortList();
	const showOn = getDrawerViewport(
		kirki.getCanvasElement(elementId)?.properties,
		viewports,
	);
	const {
		position = 'left',
		apply = 'instant',
		closeOnClickOutside = true,
		closeButton = true,
		overlayBackground = true,
	} = settings;

	const update = (changes) => {
		const nextSettings = { ...getSettings(), ...changes };
		kirki.updateElementProperties(elementId, { settings: nextSettings });
		setSettings(nextSettings);
	};

	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={__('Show on', 'kirki-ecommerce')} />
				<Select
					value={showOn}
					options={VIEWPORT_OPTIONS}
					onChange={(_, value) => update({ navButtonViewPort: value })}
				/>
			</Wrapper>

			<Wrapper type="l-s">
				<Label name={__('Position', 'kirki-ecommerce')} />
				<Select
					options={POSITION_OPTIONS}
					value={
						typeof position === 'string' ? position : position?.x || 'left'
					}
					onChange={(_, value) => update({ position: value })}
					size="sm"
				/>
			</Wrapper>
			<Wrapper type="l-s">
				<Label name={__('Apply', 'kirki-ecommerce')} />
				<Select
					options={APPLY_OPTIONS}
					value={apply}
					onChange={(_, value) => update({ apply: value })}
					size="sm"
				/>
			</Wrapper>

			<Flex align="center" justify="between">
				<Label
					name={window.wp.i18n.__(
						'Close when click outside',
						'kirki-ecommerce',
					)}
				/>
				<ToggleButton
					name="closeOnClickOutside"
					defaultChecked={closeOnClickOutside}
					onToggleChange={(value) => update({ closeOnClickOutside: value })}
				/>
			</Flex>
			<Flex align="center" justify="between">
				<Label name={window.wp.i18n.__('Close button', 'kirki-ecommerce')} />
				<ToggleButton
					name="closeButton"
					defaultChecked={closeButton}
					onToggleChange={(value) => update({ closeButton: value })}
				/>
			</Flex>
			<Flex align="center" justify="between">
				<Label
					name={window.wp.i18n.__('Overlay background', 'kirki-ecommerce')}
				/>
				<ToggleButton
					name="overlayBackground"
					defaultChecked={overlayBackground}
					onToggleChange={(value) => {
						const panel = findDrawerPanel(kirki.getCanvasElement(elementId));
						if (panel) {
							toggleOverlayMeta(panel.id, value, {
								type: 'filter-drawer',
								customAttributes: { 'data-filter-drawer-overlay': 'true' },
							});
						}
						update({ overlayBackground: value });
					}}
				/>
			</Flex>
		</Wrapper>
	);
};

export default FilterDrawerSettings;
