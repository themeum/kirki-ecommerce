import React from 'react';

const { kirki } = window;
const { Label, Wrapper, Tabs, Tab, Button } = kirki.molecules;
const { ReplaceIcon } = kirki.icons;
const { __ } = window.wp.i18n;
const RATING_TABS = [
	{ value: 'preview', label: __('Preview', 'kirki-ecommerce') },
	{ value: 'active', label: __('Active', 'kirki-ecommerce') },
	{ value: 'inactive', label: __('Inactive', 'kirki-ecommerce') },
];
const RatingStars = () => {
	const elementId = kirki.getSelectedElementId();
	const settings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
	const update = (changes) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, { settings: { ...currentSettings, ...changes } });
	};
	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={window.wp.i18n.__('State', 'kirki-ecommerce')} />
				<Tabs
					value={Math.max(0, RATING_TABS.findIndex((tab) => tab.value === settings.state))}
					onChange={(_ev, index) => update({ state: RATING_TABS[index].value })}
					scrollable={false}
					isSecondary
				>
					{RATING_TABS.map((tab) => (
						<Tab key={tab.value} label={tab.label} />
					))}
				</Tabs>
			</Wrapper>
			<Button
				secondary
				fullWidth
				text={window.wp.i18n.__('Replace icon', 'kirki-ecommerce')}
				rightIcon={<ReplaceIcon />}
				onClick={() => console.log('Replace rating star icon')}
			/>
		</Wrapper>
	);
};

export default RatingStars;
