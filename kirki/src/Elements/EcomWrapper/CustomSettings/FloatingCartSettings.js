import React from 'react';

import { DISMISS_OPTIONS, toggleOverlay } from './utils';
import PositionSettings from './PositionSettings';

const { kirki } = window;
const { Label, Wrapper, Select, ToggleButton, Flex } = kirki.molecules;
const { __ } = window.wp.i18n;

const FloatingCartSettings = ({ settings = {}, onChange, position, onPositionChange }) => {
	const {
		dismiss = 'manual',
		closeOnClickOutside = false,
		closeButton = false,
		overlayBackground = false,
	} = settings;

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
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Close when click outside', 'kirki-ecommerce')} />
					<ToggleButton
						name="closeOnClickOutside"
						defaultChecked={closeOnClickOutside}
						onToggleChange={(value) => onChange({ closeOnClickOutside: value })}
					/>
				</Flex>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Close button', 'kirki-ecommerce')} />
					<ToggleButton
						name="closeButton"
						defaultChecked={closeButton}
						onToggleChange={(value) => onChange({ closeButton: value })}
					/>
				</Flex>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Overlay background', 'kirki-ecommerce')} />
					<ToggleButton
						name="overlayBackground"
						defaultChecked={overlayBackground}
						onToggleChange={(value) => {
							onChange({ overlayBackground: value });
							toggleOverlay(kirki.getSelectedElementId(), value);
						}}
					/>
				</Flex>
			</Wrapper>
		</Wrapper>
	);
};

export default FloatingCartSettings;
