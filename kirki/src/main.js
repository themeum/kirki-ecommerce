import EcomAction from './Elements/EcomAction';
import EcomItem from './Elements/EcomItem';
import EcomItems from './Elements/EcomItems';
import EcomMeta from './Elements/EcomMeta';
import EcomWrapper from './Elements/EcomWrapper';
import EcomForm from './Elements/EcomForm';
import EcomInput from './Elements/EcomInput';
import './InsertPanel';
import { PREBUILT_TEMPLATE_PAGES_URL } from '../conf';

window.kirki.RegisterElement(EcomAction);
window.kirki.RegisterElement(EcomItem);
window.kirki.RegisterElement(EcomItems);
window.kirki.RegisterElement(EcomMeta);
window.kirki.RegisterElement(EcomWrapper);
window.kirki.RegisterElement(EcomForm);
window.kirki.RegisterElement(EcomInput);

// Storefront and Cart are utility pages. Product details is a template (TemplateInclude.php picks it by
// its condition), so it gets the template's item selector (the product to preview) and SEO settings.
// Category, Brand and Collection pages: templates with a single condition on the item's collection (TemplateInclude.php).
// The SEO title and description come from the item. The starter template (assets/pages/products/<folder>/standard) shows the
// item's name and description above a Products collection with relation Inherit.
const itemPage = (type, title, folder, collectionType, itemType, seoTitle, seoDescription) => ({
	type,
	title,
	kirkiType: 'template',
	conditions: [{ type: collectionType, where: 'single', visibility: 'show' }],
	seoSettings: {
		seoSettings: {
			seoTitleTag: { value: [{ type: itemType, value: seoTitle }] },
			seoMetaDesc: { value: [{ type: itemType, value: seoDescription }] },
		},
	},
	hasTemplate: true,
	templates: [
		{
			id: 'page1',
			label: 'page',
			title: 'Standard',
			pageTitle: title,
			url: PREBUILT_TEMPLATE_PAGES_URL + '/products/' + folder + '/standard/package.zip',
			previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/products/' + folder + '/standard/thumbnail.webp',
			keywords: ['page'],
		},
	],
});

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
					title: 'Storefront',
					kirkiType: 'utility',
					hasTemplate: true,
					templates: [
						{
							id: 'page1',
							label: 'page',
							title: 'Grid & Sidebar',
							pageTitle: 'Products',
							url: PREBUILT_TEMPLATE_PAGES_URL + '/products/index/grid-sidebar/package.zip',
							previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/products/index/grid-sidebar/thumbnail.webp',
							keywords: ['page'],
						},
						// {
						// 	id: 'page2',
						// 	label: 'page',
						// 	title: 'Grid',
						// 	pageTitle: 'Products',
						// 	url: PREBUILT_TEMPLATE_PAGES_URL + '/products/index/grid/package.zip',
						// 	previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/products/index/grid/thumbnail.webp',
						// 	keywords: ['page'],
						// },
						// {
						// 	id: 'page3',
						// 	label: 'page',
						// 	title: 'List',
						// 	pageTitle: 'Products',
						// 	url: PREBUILT_TEMPLATE_PAGES_URL + '/products/index/list/package.zip',
						// 	previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/products/index/list/thumbnail.webp',
						// 	keywords: ['page'],
						// },
					],
				},
				{
					type: 'kirki_ecommerce_product_details',
					title: 'Details',
					kirkiType: 'template',
					conditions: [{ type: 'kirki_ecommerce_products', where: 'single', visibility: 'show' }],
					// Saved as the page's SEO settings when it is created, in the structure the page settings save
					// (PageService::save()). Each value is a field of the product (ProductCollection::fields()).
					seoSettings: {
						seoSettings: {
							seoTitleTag: { value: [{ type: 'kirki_ecommerce_product', value: 'seo_title' }] },
							seoMetaDesc: { value: [{ type: 'kirki_ecommerce_product', value: 'seo_description' }] },
						},
						openGraph: {
							openGraphImage: { value: [{ type: 'kirki_ecommerce_product', value: 'og_image' }] },
							openGraphImageType: { value: 'og_image' },
							openGraphTitle: {
								sameAsSeoTitle: false,
								value: [{ type: 'kirki_ecommerce_product', value: 'og_title' }],
							},
							openGraphDesc: {
								sameAsSeoMeta: false,
								value: [{ type: 'kirki_ecommerce_product', value: 'og_description' }],
							},
						},
					},
					hasTemplate: true,
					templates: [
						{
							id: 'page1',
							label: 'page',
							title: 'Standard',
							pageTitle: 'Product',
							url: PREBUILT_TEMPLATE_PAGES_URL + '/products/single/standard/package.zip',
							previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/products/single/standard/thumbnail.webp',
							keywords: ['page'],
						},
						// {
						// 	id: 'page2',
						// 	label: 'page',
						// 	title: 'Compact',
						// 	pageTitle: 'Product',
						// 	url: PREBUILT_TEMPLATE_PAGES_URL + '/products/single/compact/package.zip',
						// 	previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/products/single/compact/thumbnail.webp',
						// 	keywords: ['page'],
						// },
						// {
						// 	id: 'page3',
						// 	label: 'page',
						// 	title: 'Minimal',
						// 	pageTitle: 'Product',
						// 	url: PREBUILT_TEMPLATE_PAGES_URL + '/products/single/minimal/package.zip',
						// 	previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/products/single/minimal/thumbnail.webp',
						// 	keywords: ['page'],
						// },
					],
				},
			],
		},
		itemPage('kirki_ecommerce_category', 'Category', 'category', 'kirki_ecommerce_categories', 'kirki_ecommerce_category', 'title', 'description'),
		itemPage('kirki_ecommerce_brand', 'Brand', 'brand', 'kirki_ecommerce_brands', 'kirki_ecommerce_brand', 'title', 'description'),
		itemPage('kirki_ecommerce_store_collection', 'Collection', 'collection', 'kirki_ecommerce_store_collections', 'kirki_ecommerce_store_collection', 'seo_title', 'seo_description'),
		{
			type: 'kirki_ecommerce_cart',
			title: 'Cart',
			kirkiType: 'utility',
			hasTemplate: true,
			templates: [
				{
					id: 'page1',
					label: 'page',
					title: 'Standard',
					pageTitle: 'Cart',
					url: PREBUILT_TEMPLATE_PAGES_URL + '/cart/standard/package.zip',
					previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/cart/standard/thumbnail.webp',
					keywords: ['page'],
				},
				// {
				// 	id: 'page2',
				// 	label: 'page',
				// 	title: 'Compact',
				// 	pageTitle: 'Cart',
				// 	url: PREBUILT_TEMPLATE_PAGES_URL + '/cart/compact/package.zip',
				// 	previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/cart/compact/thumbnail.webp',
				// 	keywords: ['page'],
				// },
				// {
				// 	id: 'page3',
				// 	label: 'page',
				// 	title: 'Minimal',
				// 	pageTitle: 'Cart',
				// 	url: PREBUILT_TEMPLATE_PAGES_URL + '/cart/minimal/package.zip',
				// 	previewImage: PREBUILT_TEMPLATE_PAGES_URL + '/cart/minimal/thumbnail.webp',
				// 	keywords: ['page'],
				// },
			],
		},
	],
});
