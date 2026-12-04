import React from 'react';
import { DISMISS_OPTIONS } from './utils';
import { EcommerceIcon } from '../../../EcommerceIcons/EcommerceIcon';

const { kirki } = window;
const { Label, Wrapper, Select } = kirki.molecules;
const { __ } = window.wp.i18n;

const BannerSettings = ({ settings = {}, onChange }) => {
	const { dismiss = 'manual' } = settings;

	return (
		<Wrapper>
			<Label
				name={window.wp.i18n.__('Banner', 'kirki-ecommerce')}
				icon={<EcommerceIcon />}
				size="large"
				style={{ padding: '8px 0', gap: '6px' }}
			/>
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

export default BannerSettings;
