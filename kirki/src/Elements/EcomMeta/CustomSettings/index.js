import React from 'react';
import CategoryTitleSettings from './CategoryTitleSettings';
import ProductTitleSettings from './ProductTitleSettings';
import RegularPriceSettings from './RegularPriceSettings';
import SalePriceSettings from './SalePriceSettings';
import DiscountAmountSettings from './DiscountAmountSettings';
import CartItemPriceSettings from './CartItemPriceSettings';
import CartSubtotalSettings from './CartSubtotalSettings';
import CartTotalSettings from './CartTotalSettings';
import ShippingPriceSettings from './ShippingPriceSettings';
import TaxPriceSettings from './TaxPriceSettings';
import RatingSettings from './RatingSettings';
import RatingAverageSettings from './RatingAverageSettings';
import RatingCountSettings from './RatingCountSettings';
import DescriptionSettings from './DescriptionSettings';
import QuantityInfoSettings from './QuantityInfoSettings';
import RibbonSettings from './RibbonSettings';
import FilterSelectedCountSettings from './FilterSelectedCountSettings';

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
	rating: { Component: RatingSettings },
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
