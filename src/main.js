import AddToCart from './Elements/AddToCart';
import TestElement from './Elements/TestElement';
import EcomAction from './Elements/EcomAction';
import EcomItem from './Elements/EcomItem';
import EcomItems from './Elements/EcomItems';
import EcomMeta from './Elements/EcomMeta';
import EcomWrapper from './Elements/EcomWrapper';
import './InsertPanel';
import { PREBUILT_TEMPLATE_PAGES_URL } from '../conf';

window.kirki.RegisterElement(AddToCart);
window.kirki.RegisterElement(TestElement);
window.kirki.RegisterElement(EcomAction);
window.kirki.RegisterElement(EcomItem);
window.kirki.RegisterElement(EcomItems);
window.kirki.RegisterElement(EcomMeta);
window.kirki.RegisterElement(EcomWrapper);

window.kirki.addNewCustomPageType({
	type: 'kirki-ecommerce',
	title: 'Ecommerce',
	pages: [
		{
			type: 'products',
			title: 'Products',
			subCategories: [
				{
					type: 'kirki_ecommerce_product_index',
					title: 'Index',
					kirkiType: 'utility',
					hasTemplate: true,
					templates: [
						{
							type: 'kirki_ecommerce_product_index',
							id: 'page1',
							label: 'page',
							title: 'Grid & Sidebar',
							pageTitle: 'Products',
							url: PREBUILT_TEMPLATE_PAGES_URL + '/products/index/grid-sidebar/package.zip',
							previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/products/index/grid-sidebar/thumbnail.webp',
							keywords: ['page'],
						},
						{
							type: 'kirki_ecommerce_product_index',
							id: 'page2',
							label: 'page',
							title: 'Grid',
							pageTitle: 'Products',
							url: PREBUILT_TEMPLATE_PAGES_URL + '/products/index/grid/package.zip',
							previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/products/index/grid/thumbnail.webp',
							keywords: ['page'],
						},
						{
							type: 'kirki_ecommerce_product_index',
							id: 'page3',
							label: 'page',
							title: 'List',
							pageTitle: 'Products',
							url: PREBUILT_TEMPLATE_PAGES_URL + '/products/index/list/package.zip',
							previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/products/index/list/thumbnail.webp',
							keywords: ['page'],
						},
					],
				},
				{
					type: 'kirki_ecommerce_product_details',
					title: 'Details',
					kirkiType: 'utility',
					hasTemplate: true,
					templates: [
						{
							type: 'kirki_ecommerce_product_details',
							id: 'page1',
							label: 'page',
							title: 'Standard',
							pageTitle: 'Product',
							url: PREBUILT_TEMPLATE_PAGES_URL + '/products/single/standard/package.zip',
							previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/products/single/standard/thumbnail.webp',
							keywords: ['page'],
						},
						{
							type: 'kirki_ecommerce_product_details',
							id: 'page2',
							label: 'page',
							title: 'Compact',
							pageTitle: 'Product',
							url: PREBUILT_TEMPLATE_PAGES_URL + '/products/single/compact/package.zip',
							previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/products/single/compact/thumbnail.webp',
							keywords: ['page'],
						},
						{
							type: 'kirki_ecommerce_product_details',
							id: 'page3',
							label: 'page',
							title: 'Minimal',
							pageTitle: 'Product',
							url: PREBUILT_TEMPLATE_PAGES_URL + '/products/single/minimal/package.zip',
							previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/products/single/minimal/thumbnail.webp',
							keywords: ['page'],
						},
					],
				},
			],
		},
		{
			type: 'kirki_ecommerce_cart',
			title: 'Cart',
			kirkiType: 'utility',
			hasTemplate: true,
			templates: [
				{
					type: 'kirki_ecommerce_cart',
					id: 'page1',
					label: 'page',
					title: 'Standard',
					pageTitle: 'Cart',
					url: PREBUILT_TEMPLATE_PAGES_URL + '/cart/standard/package.zip',
					previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/cart/standard/thumbnail.webp',
					keywords: ['page'],
				},
				{
					type: 'kirki_ecommerce_cart',
					id: 'page2',
					label: 'page',
					title: 'Compact',
					pageTitle: 'Cart',
					url: PREBUILT_TEMPLATE_PAGES_URL + '/cart/compact/package.zip',
					previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/cart/compact/thumbnail.webp',
					keywords: ['page'],
				},
				{
					type: 'kirki_ecommerce_cart',
					id: 'page3',
					label: 'page',
					title: 'Minimal',
					pageTitle: 'Cart',
					url: PREBUILT_TEMPLATE_PAGES_URL + '/cart/minimal/package.zip',
					previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/cart/minimal/thumbnail.webp',
					keywords: ['page'],
				},
			],
		},
	],
});
