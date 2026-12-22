import React from 'react';
import CartItemPriceSettings from './CartItemPriceSettings';
import CartSubtotalSettings from './CartSubtotalSettings';
import CartTotalSettings from './CartTotalSettings';
import CategoryTitleSettings from './CategoryTitleSettings';
import DescriptionSettings from './DescriptionSettings';
import DiscountAmountSettings from './DiscountAmountSettings';
import FilterSelectedCountSettings from './FilterSelectedCountSettings';
import ProductTitleSettings from './ProductTitleSettings';
import QuantityInfoSettings from './QuantityInfoSettings';
import RatingAverageSettings from './RatingAverageSettings';
import RatingCountSettings from './RatingCountSettings';
import RegularPriceSettings from './RegularPriceSettings';
import RibbonSettings from './RibbonSettings';
import SalePriceSettings from './SalePriceSettings';
import ShippingPriceSettings from './ShippingPriceSettings';
import TaxPriceSettings from './TaxPriceSettings';

const { kirki } = window;
const { Wrapper } = kirki.molecules;

const META_SETTINGS = {
	'category-title': { Component: CategoryTitleSettings },
	'product-title': { Component: ProductTitleSettings },
	'gallery-main-product-image': null,
	'regular-price': { Component: RegularPriceSettings },
	'sale-price': { Component: SalePriceSettings },
	'discount-amount': { Component: DiscountAmountSettings },
	'cart-item-price': { Component: CartItemPriceSettings },
	'cart-subtotal': { Component: CartSubtotalSettings },
	'cart-total': { Component: CartTotalSettings },
	'shipping-price': { Component: ShippingPriceSettings },
	'tax-price': { Component: TaxPriceSettings },
	'rating-average': { Component: RatingAverageSettings },
	'rating-count': { Component: RatingCountSettings },
	description: { Component: DescriptionSettings },
	'quantity-info': { Component: QuantityInfoSettings },
	ribbon: { Component: RibbonSettings },
	'filter-selected-count': { Component: FilterSelectedCountSettings },
};

const CustomSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const type = element?.properties?.type;
	const config = META_SETTINGS[type];
	if (!config) return null;

	const { Component } = config;
	return (
		<Wrapper>
			<Component key={`${elementId}-${type}`} />
		</Wrapper>
	);
};

export default CustomSettings;
