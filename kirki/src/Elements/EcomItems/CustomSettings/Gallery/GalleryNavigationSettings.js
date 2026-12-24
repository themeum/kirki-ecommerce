import React from 'react';
import { GALLERY_NAV_TYPES, INDICATOR_POSITIONS } from '../utils';
import { applyGalleryArrowIcon } from './galleryArrows';
import { applyGalleryIndicatorIcon, applyGalleryIndicatorPosition } from './galleryIndicators';

const { Flex, Label, Wrapper, Select, ToggleButton } = window.kirki.molecules;
const { __ } = window.wp.i18n;

const GalleryNavigationSettings = ({ type, settings = {}, onChange }) => {
	const navType = GALLERY_NAV_TYPES[type];

	if (!navType) return null;

	const { icons, settingKey, defaultName, listClassName, itemClassName } = navType;
	const selectedName = settings[settingKey] || defaultName;

	const selectIcon = (name) => {
		onChange({ [settingKey]: name });

		const galleryId = window.kirki.getSelectedElementId();
		if (type === 'arrow') {
			applyGalleryArrowIcon(galleryId, name);
		}
		if (type === 'indicator') {
			applyGalleryIndicatorIcon(galleryId, name);
		}
	};

	return (
		<div className="kirki-slider-navigation">
			<div className={listClassName}>
				{icons.map(({ name, IconComp }) => {
					const active = selectedName === name;
					return (
						<div
							key={name}
							className={`${itemClassName}${active ? ' kirki-active' : ''}`}
							style={
								active
									? { background: 'var(--kirki-action-tertiary)', color: 'var(--kirki-text-highlight)' }
									: undefined
							}
							onClick={() => selectIcon(name)}
						>
							{IconComp}
						</div>
					);
				})}
			</div>

			<div style={{ height: 8 }} />

			{type === 'indicator' ? (
				<Wrapper type="l-s">
					<Label name={__('Position', 'kirki-ecommerce')} />
					<Select
						name="indicatorPosition"
						value={settings.indicatorPosition || 'center-bottom'}
						options={INDICATOR_POSITIONS}
						onChange={(_event, value) => {
							onChange({ indicatorPosition: value });
							applyGalleryIndicatorPosition(window.kirki.getSelectedElementId(), value);
						}}
					/>
				</Wrapper>
			) : (
				<Flex align="center" justify="between">
					<Label name={__('Hide at Each End', 'kirki-ecommerce')} />
					<ToggleButton
						name="hideArrowsAtEnds"
						defaultChecked={settings.hideArrowsAtEnds}
						onToggleChange={(value) => onChange({ hideArrowsAtEnds: value })}
					/>
				</Flex>
			)}
		</div>
	);
};

export default GalleryNavigationSettings;
