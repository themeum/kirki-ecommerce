import React from 'react';
import { AddToCartIcon16 } from '../../AddToCart/AddToCartIcon16';
import AddToCartCustomSettings from './AddToCartCustomSettings';
import VariantSelectorSettings from './VariantSelectorSettings';
import VariantItemSettings from './VariantItemSettings';
import { InstanceIcon } from '../Icons/InstanceIcon';
import ProductSettings from './ProductSettings';
import QuickViewSettings from './QuickViewSettings';
import QuickViewOverlaySettings from './QuickViewOverlaySettings';
import AddToWishlistSettings from './AddToWishlistSettings';
import ViewCartSettings from './ViewCartSettings';

const { kirki } = window;
const { Flex, Label, Wrapper } = kirki.molecules;
const { __ } = window.wp.i18n;
const variantType = 'list';

const ELEMENTS = {
	'add-to-cart': {
		name: 'add-to-cart',
		title: 'Add to cart',
		svg: <AddToCartIcon16 />,
		CustomSettings: AddToCartCustomSettings,
	},
	'variant-group': {
		name: 'variant-group',
		title: variantType === 'color' ? 'Color variant selector' : 'Variant selector',
		svg: <AddToCartIcon16 />,
		CustomSettings: VariantSelectorSettings,
	},
	'variant-color': {
		name: 'variant-color',
		title: 'Color variant item',
		svg: <InstanceIcon />,
		CustomSettings: VariantItemSettings,
	},
	'variant-global': {
		name: 'variant-global',
		title: 'Variant item',
		svg: <InstanceIcon />,
		CustomSettings: VariantItemSettings,
	},
	'kirki-product': {
		name: 'kirki-product',
		title: 'Product',
		svg: <AddToCartIcon16 />,
		CustomSettings: ProductSettings,
	},
	'quick-view': {
		name: 'quick-view',
		title: 'Quick View',
		svg: <AddToCartIcon16 />,
		CustomSettings: QuickViewSettings,
	},
	'kirki-ecom-quick-view-popup': {
		name: 'kirki-ecom-quick-view-popup',
		title: 'Quick view panel',
		svg: <InstanceIcon />,
		CustomSettings: QuickViewOverlaySettings,
	},
	'add-to-wishlist': {
		name: 'add-to-wishlist',
		title: 'Add to wishlist',
		svg: <AddToCartIcon16 />,
		CustomSettings: AddToWishlistSettings,
	},
	'view-cart': {
		name: 'view-cart',
		title: 'View cart',
		svg: <AddToCartIcon16 />,
		CustomSettings: ViewCartSettings,
	},
};

const CustomSettings = () => (
	<Wrapper>
		{Object.entries(ELEMENTS).map(([name, { title, name: id, svg, CustomSettings: CustomSettings }]) => (
			<Wrapper key={name}>
				<Flex align="center" gap={6} style={{ padding: '8px 0' }}>
					{svg}
					<Label name={title} size="large" />
				</Flex>
				<CustomSettings assetId={id} title={title} />
			</Wrapper>
		))}
	</Wrapper>
);

export default CustomSettings;
