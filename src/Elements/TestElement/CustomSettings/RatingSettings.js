import React from 'react';

const { kirki } = window;
const { Label, Wrapper, ToggleButton } = kirki.molecules;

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
			<Wrapper type="s-i">
				<Label name={window.wp.i18n.__('Rating count', 'kirki')} />
				<ToggleButton
					name="ratingCount"
					defaultChecked={ratingCount}
					onToggleChange={(value) => onChange({ ratingCount: value })}
				/>
			</Wrapper>
			<Wrapper type="s-i">
				<Label name={window.wp.i18n.__('Stars', 'kirki')} />
				<ToggleButton name="stars" defaultChecked={stars} onToggleChange={(value) => onChange({ stars: value })} />
			</Wrapper>
		</Wrapper>
	);
};

export default RatingSettings;
