import React from 'react';
import { InstanceIcon } from '../Icons/InstanceIcon';

const { kirki } = window;
const { Label, Wrapper, Select, ToggleButton, Flex } = kirki.molecules;
const { __ } = window.wp.i18n;

// dummy options for animation and dismiss settings
const ANIMATION_OPTIONS = [
	{ value: 'none', title: __('None', 'kirki') },
	{ value: 'fade', title: __('Fade', 'kirki') },
	{ value: 'slide-left', title: __('Slide left (In-out)', 'kirki') },
	{ value: 'custom', title: __('Custom', 'kirki') },
];

const DISMISS_OPTIONS = [
	{ value: 'manual', title: __('Manual', 'kirki') },
	{ value: 'automatic', title: __('Automatic', 'kirki') },
];

const FloatingCartSettings = ({ settings = {}, onChange }) => {
	const {
		animation = 'none',
		dismiss = 'manual',
		closeOnClickOutside = false,
		closeButton = false,
		overlayBackground = false,
	} = settings;

	return (
		<Wrapper>
			<Label
				name={__('Floating cart', 'kirki')}
				icon={<InstanceIcon />}
				size="large"
				style={{ padding: '8px 0', gap: '6px' }}
			/>
			<Wrapper type="l-s">
				<Label name={__('Animation', 'kirki')} />
				<Wrapper>
					<Select
						options={ANIMATION_OPTIONS}
						value={animation}
						onChange={(_, value) => onChange({ animation: value })}
						size="sm"
					/>
					{animation === 'custom' && (
						<Label helpText name={__("Use 'Floating cart' trigger from 'Interactions' to animate", 'kirki')} />
					)}
				</Wrapper>
			</Wrapper>
			<Wrapper>
				<Wrapper type="l-s">
					<Label name={__('Dismiss', 'kirki')} />
					<Select
						options={DISMISS_OPTIONS}
						value={dismiss}
						onChange={(_, value) => onChange({ dismiss: value })}
						size="sm"
					/>
				</Wrapper>
				<Flex align="center" justify="between">
					<Label name={__('Close when click outside', 'kirki')} />
					<ToggleButton
						name="closeOnClickOutside"
						defaultChecked={closeOnClickOutside}
						onToggleChange={(value) => onChange({ closeOnClickOutside: value })}
					/>
				</Flex>
				<Flex align="center" justify="between">
					<Label name={__('Close button', 'kirki')} />
					<ToggleButton
						name="closeButton"
						defaultChecked={closeButton}
						onToggleChange={(value) => onChange({ closeButton: value })}
					/>
				</Flex>
				<Flex align="center" justify="between">
					<Label name={__('Overlay background', 'kirki')} />
					<ToggleButton
						name="overlayBackground"
						defaultChecked={overlayBackground}
						onToggleChange={(value) => onChange({ overlayBackground: value })}
					/>
				</Flex>
			</Wrapper>
		</Wrapper>
	);
};

export default FloatingCartSettings;
