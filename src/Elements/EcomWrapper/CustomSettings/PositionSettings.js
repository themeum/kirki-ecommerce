import React from 'react';

const { kirki } = window;
const { Flex, InputNumber, Label, Select, Wrapper } = kirki.molecules;
const {
	XTextIcon,
	YTextIcon,
	MarginLeftIcon,
	MarginRightIcon,
	MarginTopIcon,
	MarginBottomIcon,
	AlignCenterX,
	AlignCenterY,
} = kirki.icons;
const { __ } = window.wp.i18n;

const X_OPTIONS = [
	{ value: 'left', title: __('Left', 'kirki') },
	{ value: 'center', title: __('Center', 'kirki') },
	{ value: 'right', title: __('Right', 'kirki') },
];
const Y_OPTIONS = [
	{ value: 'top', title: __('Top', 'kirki') },
	{ value: 'center', title: __('Center', 'kirki') },
	{ value: 'bottom', title: __('Bottom', 'kirki') },
];
const OFFSET_UNITS = [
	{ value: 'px', title: 'px' },
	{ value: '%', title: '%' },
	{ value: 'vw', title: 'vw' },
	{ value: 'vh', title: 'vh' },
];
const X_ICONS = { left: MarginLeftIcon, center: AlignCenterX, right: MarginRightIcon };
const Y_ICONS = { top: MarginTopIcon, center: AlignCenterY, bottom: MarginBottomIcon };
const X_TIPS = { left: __('Left', 'kirki'), center: __('Center X', 'kirki'), right: __('Right', 'kirki') };
const Y_TIPS = { top: __('Top', 'kirki'), center: __('Center Y', 'kirki'), bottom: __('Bottom', 'kirki') };

const PositionSettings = ({ position = {}, onChange }) => {
	const { x = 'center', y = 'center', offsetX = { value: 0, unit: 'px' }, offsetY = { value: 0, unit: 'px' } } = position;
	const XOffsetIcon = X_ICONS[x];
	const YOffsetIcon = Y_ICONS[y];

	const update = (changes) => onChange({ x, y, offsetX, offsetY, ...changes });

	return (
		<Wrapper type="l-s">
			<Label name={__('Position', 'kirki')} />
			<Wrapper>
				<Select
					options={X_OPTIONS}
					value={x}
					LeftSVGIcon={XTextIcon}
					onChange={(_, value) => update({ x: value })}
					size="sm"
				/>
				<Select
					options={Y_OPTIONS}
					value={y}
					LeftSVGIcon={YTextIcon}
					onChange={(_, value) => update({ y: value })}
					size="sm"
				/>
			</Wrapper>
			<Label name={__('Offset', 'kirki')} />
			<Flex gap={8}>
				<div style={{ flex: 1, minWidth: 0 }}>
					<InputNumber
						value={offsetX.value}
						unit={offsetX.unit}
						hasUnit
						options={OFFSET_UNITS}
						min={-9999}
						labelIcon={<XOffsetIcon />}
						tip={X_TIPS[x]}
						onChange={({ value, unit }) => update({ offsetX: { value, unit } })}
					/>
				</div>
				<div style={{ flex: 1, minWidth: 0 }}>
					<InputNumber
						value={offsetY.value}
						unit={offsetY.unit}
						hasUnit
						options={OFFSET_UNITS}
						min={-9999}
						labelIcon={<YOffsetIcon />}
						tip={Y_TIPS[y]}
						onChange={({ value, unit }) => update({ offsetY: { value, unit } })}
					/>
				</div>
			</Flex>
		</Wrapper>
	);
};

export default PositionSettings;
