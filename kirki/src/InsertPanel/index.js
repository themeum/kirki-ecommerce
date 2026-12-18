import React from 'react';
import { CartCheckoutIcon, ProductIcon, SearchFilterSortIcon } from './icons';
import { CART_PREBUILTS, FILTER_AND_SORT_PREBUILTS, PRODUCT_PREBUILTS } from '../../assets/prebuilts';

const { __ } = window.wp.i18n;

window.kirki.addEcommerceCategory({
	id: 'ecommerce',
	title: __('eCommerce', 'kirki-ecommerce'),
	categories: [
		{
			id: 'product',
			title: __('Product', 'kirki-ecommerce'),
			icon: <ProductIcon />,
			...PRODUCT_PREBUILTS,
		},
		{
			id: 'search-filter-sorting',
			title: __('Search, filter & sorting', 'kirki-ecommerce'),
			icon: <SearchFilterSortIcon />,
			...FILTER_AND_SORT_PREBUILTS,
		},
		{
			id: 'cart-checkout',
			title: __('Cart & Checkout', 'kirki-ecommerce'),
			icon: <CartCheckoutIcon />,
			...CART_PREBUILTS,
		},
	],
});
