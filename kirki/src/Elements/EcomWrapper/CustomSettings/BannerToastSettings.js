import React from 'react';
import { DISMISS_OPTIONS } from './utils';
import PositionSettings from './PositionSettings';

const { kirki } = window;
const { Label, Wrapper, Select } = kirki.molecules;

const BannerToastSettings = ({ settings = {}, onChange, position, onPositionChange }) => {
	const { dismiss = 'manual' } = settings;

	return (
		<Wrapper>
			<PositionSettings position={position} onChange={onPositionChange} />
			<Wrapper>
				<Wrapper type="l-s">
					<Label name={window.wp.i18n.__('Dismiss', 'kirki-ecommerce')} />
					<Select
						options={DISMISS_OPTIONS}
						value={dismiss}
						onChange={(_, value) => onChange({ dismiss: value })}
						size="sm"
					/>
				</Wrapper>
			</Wrapper>
		</Wrapper>
	);
};

export default BannerToastSettings;
