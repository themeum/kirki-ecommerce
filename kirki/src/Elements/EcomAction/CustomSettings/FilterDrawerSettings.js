import React from 'react';
import { toggleOverlay } from '../../EcomWrapper/CustomSettings/utils';
import { getDrawerCanvasState, updateDrawerCanvasStyles } from '../filterDrawerCanvas';
import { findButtonPanel } from '../../../preview/scripts/filter/findButtonPanel';
import { getDrawerViewport } from '../../../preview/scripts/filter/filterDrawerViewport';

const { kirki } = window;
const { Label, Wrapper, Select, ToggleButton, Flex, Tabs, Tab } = kirki.molecules;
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
	{
		value: 'mobileLandscape',
		title: __('Mobile landscape & below', 'kirki-ecommerce'),
	},
	{ value: 'mobile', title: __('Mobile & below', 'kirki-ecommerce') },
];

const DRAWER_TABS = [
	{ value: 'show', label: __('Show', 'kirki-ecommerce') },
	{ value: 'hide', label: __('Hide', 'kirki-ecommerce') },
];

const FilterDrawerSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const getSettings = () => kirki.getCanvasElement(elementId)?.properties?.settings || {};
	const [settings, setSettings] = useState(getSettings);
	const viewports = kirki.getViewPortList();
	const showOn = getDrawerViewport(
		{ ...kirki.getCanvasElement(elementId)?.properties, settings },
		viewports,
	);
	const {
		position = { x: 'left' },
		apply = 'instant',
		closeOnClickOutside = true,
		closeButton = true,
		overlayBackground = true,
	} = settings;

	const update = (changes) => {
		const nextSettings = { ...getSettings(), ...changes };
		kirki.updateElementProperties(elementId, { settings: nextSettings });
		if ('drawerVisibility' in changes || 'drawerBreakpoint' in changes || 'position' in changes) {
			updateDrawerCanvasStyles(kirki.getCanvasElement(elementId), nextSettings);
		}
		setSettings(nextSettings);
	};

	const handleOverlayBackgroundChange = (value) => {
		const trigger = kirki.getCanvasElement(elementId);
		const node = kirki.getDeviceRoot(false, elementId)?.querySelector(`[data-kirki="${CSS.escape(elementId)}"]`);
		const target = node && findButtonPanel(node, trigger.properties.settings?.drawerPanelId);
		if (target) {
			const overlayParentId = target.inlineContainer.dataset.kirki;
			const panelId = target.panel.dataset.kirki;
			if (!value && overlayParentId !== panelId) {
				toggleOverlay(panelId, false, { type: 'filter-drawer' });
			}
			toggleOverlay(overlayParentId, value, {
				type: 'filter-drawer',
				customAttributes: { 'data-filter-drawer-overlay': 'true' },
			});
		}
		update({ overlayBackground: value });
	};

	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={__('Show on', 'kirki-ecommerce')} />
				<Select
					value={showOn}
					options={VIEWPORT_OPTIONS}
					onChange={(_, value) => update({ drawerBreakpoint: value })}
				/>
			</Wrapper>

			<Wrapper type="l-s">
				<Label name={__('Position', 'kirki-ecommerce')} />
				<Select
					options={POSITION_OPTIONS}
					value={position.x || (typeof position === 'string' ? position : 'left')}
					onChange={(_, value) => update({ position: { x: value } })}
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
				<Label name={__('Close when click outside', 'kirki-ecommerce')} />
				<ToggleButton
					name="closeOnClickOutside"
					defaultChecked={closeOnClickOutside}
					onToggleChange={(value) => update({ closeOnClickOutside: value })}
				/>
			</Flex>
			<Flex align="center" justify="between">
				<Label name={__('Close button', 'kirki-ecommerce')} />
				<ToggleButton
					name="closeButton"
					defaultChecked={closeButton}
					onToggleChange={(value) => update({ closeButton: value })}
				/>
			</Flex>
			<Flex align="center" justify="between">
				<Label name={__('Overlay background', 'kirki-ecommerce')} />
				<ToggleButton
					name="overlayBackground"
					defaultChecked={overlayBackground}
					onToggleChange={handleOverlayBackgroundChange}
				/>
			</Flex>
			<Wrapper type="l-s">
				<Label name={__('Drawer', 'kirki-ecommerce')} />
				<Tabs
					value={getDrawerCanvasState(settings)}
					onChange={(_event, value) => update({ drawerVisibility: value })}
					scrollable={false}
					isSecondary
				>
					{DRAWER_TABS.map((tab) => (
						<Tab key={tab.value} value={tab.value} label={tab.label} />
					))}
				</Tabs>
			</Wrapper>
		</Wrapper>
	);
};

export default FilterDrawerSettings;
