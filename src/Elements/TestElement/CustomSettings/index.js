import React from 'react';
import { AddToCartIcon16 } from '../../AddToCart/AddToCartIcon16';
import AddToCartCustomSettings from './AddToCartCustomSettings';
import VariantSelectorSettings from './VariantSelectorSettings';
import VariantItemSettings from './VariantItemSettings';
import { InstanceIcon } from '../Icons/InstanceIcon';
import ProductSettings from './ProductSettings';
import QuickViewSettings from './QuickViewSettings';

const { kirki } = window;
const { Flex, Label, Wrapper } = kirki.molecules;
const { __ } = window.wp.i18n;
const variantType = 'list';

const ELEMENTS = {
	'kirki-add-to-cart': {
		name: 'kirki-add-to-cart',
		title: 'Add to cart',
		svg: <AddToCartIcon16 />,
		CustomSettings: AddToCartCustomSettings,
	},
	'kirki-variant-selector': {
		name: 'kirki-variant-selector',
		title: variantType === 'color' ? 'Color variant selector' : 'Variant selector',
		svg: <AddToCartIcon16 />,
		CustomSettings: VariantSelectorSettings,
	},
	'kirki-variant-item': {
		name: 'kirki-variant-item',
		title: variantType === 'color' ? 'Color variant item' : 'Variant item',
		svg: <InstanceIcon />,
		CustomSettings: VariantItemSettings,
	},
	'kirki-product': {
		name: 'kirki-product',
		title: 'Product',
		svg: <AddToCartIcon16 />,
		CustomSettings: ProductSettings,
	},
	'kirki-quick-view': {
		name: 'kirki-quick-view',
		title: 'Quick View',
		svg: <AddToCartIcon16 />,
		CustomSettings: QuickViewSettings,
	},
};

const CustomSettings = () => (
	<Wrapper>
		{Object.entries(ELEMENTS).map(([name, { title, svg, CustomSettings: CustomSettings }]) => (
			<Wrapper key={name}>
				<Flex align="center" gap={6} style={{ padding: '8px 0' }}>
					{svg}
					<Label name={title} size="large" />
				</Flex>
				<CustomSettings />
			</Wrapper>
		))}
	</Wrapper>
);

export default CustomSettings;
