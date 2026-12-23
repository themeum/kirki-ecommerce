import React from 'react';
import CartItemSettings from './CartItemSettings';
import ProductSettings from './ProductSettings';
import RatingBreakdownSettings from './RatingBreakdownSettings';
import RatingStarSettings from './RatingStarSettings';
import ReviewItemSettings from './ReviewItemSettings';
import VariantItemSettings from './VariantItemSettings';
import VariantSettings from './VariantSettings';

const { kirki } = window;
const { Wrapper } = kirki.molecules;

const ITEM_SETTINGS = {
	product: { Component: ProductSettings },
	variant: { Component: VariantSettings },
	'variant-color': { Component: VariantItemSettings },
	'variant-list': { Component: VariantItemSettings },
	cart: { Component: CartItemSettings },
	review: { Component: ReviewItemSettings },
	'rating-star': { Component: RatingStarSettings },
	'rating-option': { Component: RatingBreakdownSettings },
};

const CustomSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const type = element?.properties?.type;
	const config = ITEM_SETTINGS[type];
	if (!config) return null;

	const { Component } = config;
	return (
		<Wrapper>
			<Component key={`${elementId}-${type}`} />
		</Wrapper>
	);
};

export default CustomSettings;
