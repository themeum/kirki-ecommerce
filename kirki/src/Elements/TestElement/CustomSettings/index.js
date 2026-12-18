import React from 'react';
import { AddToCartIcon16 } from '../../AddToCart/AddToCartIcon16';
import AddToCartCustomSettings from './AddToCartCustomSettings';
import VariantSelectorSettings from './VariantSelectorSettings';
import VariantItemSettings from './VariantItemSettings';
import ProductSettings from './ProductSettings';
import QuickViewSettings from './QuickViewSettings';
import QuickViewOverlaySettings from './QuickViewOverlaySettings';
import AddToWishlistSettings from './AddToWishlistSettings';
import ViewCartSettings from './ViewCartSettings';
import RatingSettings from './RatingSettings';
import RatingStars from './RatingStarsSettings';
import RatingBreakdown from './RatingBreakdownSettings';
import ProductViewSettings from './ProductViewSettings';
import RibbonSettings from './RibbonSettings';
import CartItemSettings from './CartItemSettings';
import ReviewItemSettings from './ReviewItemSettings';
import SubmitReviewSettings from './SubmitReviewSettings';
import CustomerContactSettings from './CustomerContactSettings';
import GallerySettings from './GallerySettings';
import { EcommerceIcon } from '../../../EcommerceIcons/EcommerceIcon';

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
		svg: <EcommerceIcon />,
		CustomSettings: VariantItemSettings,
	},
	'variant-list': {
		name: 'variant-list',
		title: 'Variant item',
		svg: <EcommerceIcon />,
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
		svg: <EcommerceIcon />,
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
	rating: {
		name: 'rating',
		title: 'Rating',
		svg: <AddToCartIcon16 />,
		CustomSettings: RatingSettings,
	},
	'rating-stars': {
		name: 'rating-stars',
		title: 'Rating stars',
		svg: <AddToCartIcon16 />,
		CustomSettings: RatingStars,
	},
	'rating-breakdown': {
		name: 'rating-breakdown',
		title: 'Rating breakdown',
		svg: <AddToCartIcon16 />,
		CustomSettings: RatingBreakdown,
	},
	'product-view': {
		name: 'product-view',
		title: 'Product view',
		svg: <AddToCartIcon16 />,
		CustomSettings: ProductViewSettings,
	},
	ribbon: {
		name: 'ribbon',
		title: 'Product ribbon',
		svg: <AddToCartIcon16 />,
		CustomSettings: RibbonSettings,
	},
	'cart-item': {
		name: 'cart-item',
		title: 'Cart item',
		svg: <AddToCartIcon16 />,
		CustomSettings: CartItemSettings,
	},
	'review-item': {
		name: 'review-item',
		title: 'Review item',
		svg: <AddToCartIcon16 />,
		CustomSettings: ReviewItemSettings,
	},
	'submit-review': {
		name: 'submit-review',
		title: 'Submit review',
		svg: <AddToCartIcon16 />,
		CustomSettings: SubmitReviewSettings,
	},
	'customer-contact-info': {
		name: 'customer-contact-info',
		title: 'Customer contact info',
		svg: <AddToCartIcon16 />,
		CustomSettings: CustomerContactSettings,
	},
	gallery: {
		name: 'gallery',
		title: 'Gallery',
		svg: <AddToCartIcon16 />,
		CustomSettings: GallerySettings,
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
