import React from 'react';
import ViewCartSettings from './ViewCartSettings';
import AddToCartCustomSettings from './AddToCartCustomSettings';
import QuickViewSettings from './QuickViewSettings';
import ProductViewSettings from './ProductViewSettings';
import ActionStateSettings from './ActionStateSettings';
import DeleteReviewSettings from './DeleteReviewSettings';
import AddToWishlistSettings from './AddToWishlistSettings';
import RemoveFromCartSettings from './RemoveFromCartSettings';
import RemoveFromWishlistSettings from './RemoveFromWishlistSettings';
import QuantityAddSettings from './QuantityAddSettings';
import QuantitySubtractSettings from './QuantitySubtractSettings';
import QuantityInputSettings from './QuantityInputSettings';
import FilterSettings from './FilterSettings';
import CheckoutSettings from './CheckoutSettings';
import FilterApplySettings from './FilterApplySettings';
import FilterDrawerSettings from './FilterDrawerSettings';
import ProductSearchSettings from './ProductSearchSettings';
import { EditReviewSettings, SubmitReviewSettings } from './ReviewPopupSettings';

const { kirki } = window;
const { Wrapper } = kirki.molecules;
const { __ } = window.wp.i18n;

const ACTION_SETTINGS = {
	'add-to-cart': { Component: AddToCartCustomSettings },
	'remove-from-cart': { Component: RemoveFromCartSettings },
	'view-cart': { Component: ViewCartSettings },
	'add-to-wishlist': { Component: AddToWishlistSettings },
	'remove-from-wishlist': { Component: RemoveFromWishlistSettings },
	'quantity-add': { Component: QuantityAddSettings },
	'quantity-subtract': { Component: QuantitySubtractSettings },
	'quantity-input': { Component: QuantityInputSettings },
	filter: { Component: FilterSettings },
	'quick-view': { Component: QuickViewSettings },
	checkout: { Component: CheckoutSettings },
	'submit-review': { Component: SubmitReviewSettings },
	'edit-review': { Component: EditReviewSettings },
	'delete-review': { Component: DeleteReviewSettings },
	'product-view-toggle': { Component: ProductViewSettings },
	'filter-apply': { Component: FilterApplySettings },
	'filter-button': { Component: FilterDrawerSettings },
	'product-search': { Component: ProductSearchSettings },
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
