import React from 'react';
import { findPopupError, togglePopupError } from './utils';

const { kirki } = window;
const { Flex, Label, ToggleButton } = kirki.molecules;
const { __ } = window.wp.i18n;

const ReviewPopupSettings = ({ settings, onChange, onOverlayChange }) => {
	const elementId = kirki.getSelectedElementId();

	const onErrorChange = (enabled) => {
		onChange({ errorMessage: enabled });
		togglePopupError(elementId, enabled);
	};

	const { closeOnClickOutside = false, closeButton = false, overlayBackground = false } = settings;

	return (
		<>
			<Flex align="center" justify="between">
				<Label name={__('Close when click outside', 'kirki-ecommerce')} />
				<ToggleButton
					name="closeOnClickOutside"
					defaultChecked={closeOnClickOutside}
					onToggleChange={(value) => onChange({ closeOnClickOutside: value })}
				/>
			</Flex>
			<Flex align="center" justify="between">
				<Label name={__('Close button', 'kirki-ecommerce')} />
				<ToggleButton
					name="closeButton"
					defaultChecked={closeButton}
					onToggleChange={(value) => onChange({ closeButton: value })}
				/>
			</Flex>
			<Flex align="center" justify="between">
				<Label name={__('Overlay background', 'kirki-ecommerce')} />
				<ToggleButton
					name="overlayBackground"
					defaultChecked={overlayBackground}
					onToggleChange={onOverlayChange}
				/>
			</Flex>
			<Flex align="center" justify="between">
				<Label name={__('Error message', 'kirki-ecommerce')} />
				<ToggleButton
					name="errorMessage"
					defaultChecked={settings.errorMessage ?? Boolean(findPopupError(kirki.getCanvasElement(elementId)))}
					onToggleChange={onErrorChange}
				/>
			</Flex>
		</>
	);
};

export default ReviewPopupSettings;
