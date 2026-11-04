import React from 'react';
import { CartCheckoutIcon, ProductIcon, SearchFilterSortIcon } from './icons';

const { __ } = window.wp.i18n;
const { Label } = window.kirki.molecules;

window.kirki.addEcommerceCategory({
	id: 'ecommerce',
	title: __('eCommerce', 'kirki'),
	categories: [
		{
			id: 'product',
			title: __('Product', 'kirki'),
			icon: <ProductIcon />,
			type: 'local',
			rightPanelTitle: __('Product', 'kirki'),
		},
		{
			id: 'search-filter-sorting',
			title: __('Search, filter & sorting', 'kirki'),
			icon: <SearchFilterSortIcon />,
			type: 'local',
			rightPanelTitle: __('Search, filter & sorting', 'kirki'),
		},
		{
			id: 'cart-checkout',
			title: __('Cart & Checkout', 'kirki'),
			icon: <CartCheckoutIcon />,
			type: 'local',
			rightPanelTitle: __('Cart & Checkout', 'kirki'),
		},
	],
});


