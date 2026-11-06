import React from 'react';
import ViewCartSettings from './ViewCartSettings';
import AddToCartCustomSettings from './AddToCartCustomSettings';
import QuickViewSettings from './QuickViewSettings';
import ProductViewSettings from './ProductViewSettings';
import SubmitReviewSettings from './SubmitReviewSettings';
import AddToWishlistSettings from './AddToWishlistSettings';

const { kirki } = window;
const { Wrapper } = kirki.molecules;
const { __ } = window.wp.i18n;

const ACTION_SETTINGS = {
	'view-cart': { Component: ViewCartSettings },
	'add-to-cart': { Component: AddToCartCustomSettings },
	'quick-view': { Component: QuickViewSettings },
	'product-view': { Component: ProductViewSettings },
	'submit-review': { Component: SubmitReviewSettings },
	'add-to-wishlist': { Component: AddToWishlistSettings },
};

const CustomSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const type = element?.properties?.type;
	const config = ACTION_SETTINGS[type];
	if (!config) return null;

	const { Component } = config;
	return (
		<Wrapper>
			<Component key={`${elementId}-${type}`} />
		</Wrapper>
	);
};

export default CustomSettings;
