import React from 'react';
import { EcomComponentIcon } from '../../EcommerceIcons/EcomComponentIcon';
import { currencyMetaValue } from '../../utils/currencyCanvas';
import { isIndicatorHidden } from '../EcomItems/CustomSettings/Gallery/galleryIndicators';
import { getRatingOptionSettings, getRatingSettings, getVariantSettings, removeHyphenAndCapitalize } from '../utils';
import CustomSettings from './CustomSettings';

const { kirki } = window;

/** Meta type => product field it renders (core/Resource/ProductResource.php). */
const PRODUCT_FIELDS = {
	'product-image': 'image',
	'product-title': 'title',
	'category-title': 'category_title',
	'regular-price': 'display_price',
	'regular-price-amount': 'display_price_amount',
	'currency-symbol': 'currency_symbol',
	'sale-price': 'display_sale_price',
	'sale-price-amount': 'display_sale_price_amount',
	'currency-code': 'currency',
	description: 'description',
	'rating-average': 'rating_average',
};

const RATING_TYPES = ['rating-average', 'rating-count'];

/** Collections whose items are products: the product collection and the mini wishlist's collection. */
const PRODUCT_COLLECTIONS = ['kirki_ecommerce_products', 'kirki_ecommerce_wishlist'];

/**
 * Inside a product collection item, the product's value for this meta type, loaded like a bound field
 * (children only get the item's id). On the product details template, outside a collection, the
 * product picked in its item selector (templateEditContext). null while loading or without a product.
 */
const useProductValue = (props, type) => {
	const { collectionItem, collectionProperties } = props;
	const templateItem = kirki.getDynamicContentInfo(props).templateEditContext;
	const field = PRODUCT_FIELDS[type];
	let itemId = PRODUCT_COLLECTIONS.includes(collectionProperties?.collectionType) ? collectionItem?.id : null;
	if (!collectionItem && templateItem?.collectionType === 'kirki_ecommerce_products') itemId = templateItem.id;
	const [value, setValue] = kirki.hooks.useState(null);

	kirki.hooks.useEffect(() => {
		let active = true;
		setValue(null);
		if (field && itemId) {
			kirki
				.getDynamicContent({
					dynamicContent: { type: 'kirki_ecommerce_product', value: field },
					collectionItem: { id: itemId, collectionType: 'kirki_ecommerce_products' },
				})
				// An image field comes as { src }.
				.then((data) => active && setValue(data == null ? null : String(data.src ?? data)))
				.catch(() => {});
		}
		return () => {
			active = false;
		};
	}, [field, itemId]);

	return value;
};

const EcomMeta = (props) => {
	const { elementId, className, elementRef, renderChildren } = props;
	const element = kirki.getCanvasElement(elementId);
	const properties = element?.properties || {};
	const Tag = properties.type === 'currency-trigger' ? 'div' : properties.tag || 'span';
	const currencyValue = currencyMetaValue(props.otherProps?.currency, properties.type);
	const contents = Array.isArray(properties.contents) ? properties.contents : [properties.contents];
	const parent = element?.parentId ? kirki.getCanvasElement(element.parentId) : null;
	const parentSettings = parent?.properties?.settings || {};
	// With properties.dynamicContent (e.g. a filter item's title) the canvas shows the
	// collection item's value; contents stay the fallback, e.g. "No data found".
	const [, , dynamicValue] = kirki.hooks.useDynamicContent(elementId, kirki.getDynamicContentInfo(props));
	const productValue = useProductValue(props, currencyValue === undefined ? properties.type : undefined);
	const fallbackText = contents.filter((part) => typeof part === 'string').join('');

	const ratingWithoutValue = RATING_TYPES.includes(properties.type) && productValue === '';
	// fallback text shown for products with no rating
	let text = currencyValue ?? (dynamicValue || ((ratingWithoutValue ? null : productValue) ?? fallbackText));
	// A rating breakdown row set to percentage shows the designed count as a percent, as FilterCountMeta.php does.
	if (properties.type === 'filter-count' && getRatingOptionSettings(element).countFormat === 'percentage' && text) {
		text = `${String(text).replace(/%$/, '')}%`;
	}
	if (
		properties?.type === 'variant-value' &&
		['variant-color', 'variant-list'].includes(parent?.properties?.type) &&
		!parentSettings.variantName
	) {
		return null;
	}
	if (
		['variant-name', 'variant-selected-value'].includes(properties?.type) &&
		getVariantSettings(element).currentVariantLabel === false
	) {
		return null;
	}
	if (properties?.type === 'rating-count' && getRatingSettings(element).ratingCount === false) {
		return null;
	}

	// The gallery's indicator is set to 'none': the whole element goes, as it does on the frontend.
	if (isIndicatorHidden(element)) {
		return null;
	}

	if (Tag === 'img') {
		// e.g. product-image. A void tag, so no children. In a product collection item, src is the
		// product's image; otherwise the attributes' placeholder.
		const attributes = kirki.getAllAttributes(element);
		return <img {...attributes} src={productValue || attributes.src} className={className} ref={elementRef} />;
	}

	return (
		<Tag {...kirki.getAllAttributes(element)} className={className} ref={elementRef}>
			{element?.children?.length ? renderChildren?.() : text}
		</Tag>
	);
};

const getTitle = (element) => {
	const { properties } = element;
	const { type } = properties;
	let elementName = removeHyphenAndCapitalize(type);
	switch (type) {
		case 'gallery-main-product-image':
			elementName = 'Main product image';
			break;
		case 'quantity-info':
			elementName = 'Quantity information';
			break;

		default:
			break;
	}

	return elementName;
};

const getIcon = (element) => {
	const { properties } = element;
	const { type } = properties;
	let elementIcon = <EcomComponentIcon />;
	switch (type) {
		default:
			break;
	}

	return elementIcon;
};

export default {
	name: 'kirki-ecom-meta',
	title: 'Ecommerce meta',
	getTitle: getTitle,
	getIcon: getIcon,
	description: 'Ecommerce product metadata',
	category: 'ecommerce',
	visibility: false,
	source: 'KirkiEcommerce',
	children: [],
	properties: { tag: 'span', type: 'product-title', contents: ['Product title'] },
	styleVariant: { md: 'width:max-content;height:max-content;' },
	rightPanel: {
		position: true,
		layout: true,
		sizing: true,
		typography: true,
		style: true,
		transforms: true,
		transitions: true,
	},
	controls: { margin: true, padding: true, height: true, width: true },
	Component: EcomMeta,
	CustomSettings,
};
