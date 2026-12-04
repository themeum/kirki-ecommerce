import React from 'react';

const { kirki } = window;
const { Label, Wrapper, ToggleButton, Flex } = kirki.molecules;

const RatingSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const settings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
	const { ratingCount = false, stars = false } = settings;
	const onChange = (changes) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, { settings: { ...currentSettings, ...changes } });
	};

	return (
		<Wrapper>
			<Flex align="center" justify="between">
				<Label name={window.wp.i18n.__('Rating count', 'kirki-ecommerce')} />
				<ToggleButton
					name="ratingCount"
					defaultChecked={ratingCount}
					onToggleChange={(value) => onChange({ ratingCount: value })}
				/>
			</Flex>
			<Flex align="center" justify="between">
				<Label name={window.wp.i18n.__('Stars', 'kirki-ecommerce')} />
				<ToggleButton name="stars" defaultChecked={stars} onToggleChange={(value) => onChange({ stars: value })} />
			</Flex>
		</Wrapper>
	);
};

export default RatingSettings;
