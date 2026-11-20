import React from 'react';
import { ANIMATION_OPTIONS, DISMISS_OPTIONS } from './utils';
import PositionSettings from './PositionSettings';

const { kirki } = window;
const { Label, Wrapper, Select } = kirki.molecules;

const BannerToastSettings = ({ settings = {}, onChange, position, onPositionChange }) => {
	const { animation = 'none', dismiss = 'manual' } = settings;

	return (
		<Wrapper>
			<PositionSettings position={position} onChange={onPositionChange} />
			<Wrapper type="l-s">
				<Label name={window.wp.i18n.__('Animation', 'kirki')} />
				<Wrapper>
					<Select
						options={ANIMATION_OPTIONS}
						value={animation}
						onChange={(_, value) => onChange({ animation: value })}
						size="sm"
					/>
				</Wrapper>
			</Wrapper>
			<Wrapper>
				<Wrapper type="l-s">
					<Label name={window.wp.i18n.__('Dismiss', 'kirki')} />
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
