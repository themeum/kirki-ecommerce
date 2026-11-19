import React from 'react';
import CustomSettings from './CustomSettings';
import { getVariantSettings, removeHyphenAndCapitalize } from '../utils';
import { EcomComponentIcon } from '../../EcommerceIcons/EcomComponentIcon';

const { kirki } = window;

/**
 * Meta type => field of a product collection item (ProductCollection::product_item()), the same value
 * the PHP meta renders. Inside a product collection the canvas shows it instead of the sample text.
 */
const PRODUCT_FIELDS = {
	'product-title': 'title',
	'category-title': 'category_title',
	'regular-price': 'display_price',
	'sale-price': 'display_sale_price',
	description: 'description',
};

/**
 * The product field of this meta for the collection item it is in. Children of a collection item
 * only get the item's id (getDynamicContentInfo), so the value is loaded like a bound field
 * (kirki_dynamic_content => ProductCollection::find_item()); requests are cached and batched.
 *
 * @returns {string|null} null outside a product collection or while loading.
 */
const useProductValue = (props, type) => {
	const field = PRODUCT_FIELDS[type];
	const collectionType = props.collectionProperties?.collectionType;
	const itemId = props.collectionItem?.id;
	const inProduct = Boolean(field && collectionType === 'kirki_ecommerce_products' && itemId);
	const [value, setValue] = kirki.hooks.useState(null);

	kirki.hooks.useEffect(() => {
		let active = true;
		setValue(null);
		if (inProduct) {
			kirki
				.getDynamicContent({
					dynamicContent: { type: 'kirki_ecommerce_product', value: field },
					collectionItem: { id: itemId, collectionType },
				})
				.then((data) => active && setValue(typeof data === 'string' || typeof data === 'number' ? String(data) : null))
				.catch(() => active && setValue(null));
		}
		return () => {
			active = false;
		};
	}, [inProduct, field, itemId]);

	return value;
};

const EcomMeta = (props) => {
	const { elementId, className, elementRef, renderChildren } = props;
	const element = kirki.getCanvasElement(elementId);
	const properties = element?.properties || {};
	const Tag = properties.tag || 'span';
	const contents = Array.isArray(properties.contents) ? properties.contents : [properties.contents];
	const parent = element?.parentId ? kirki.getCanvasElement(element.parentId) : null;
	const parentSettings = parent?.properties?.settings || {};
	// With properties.dynamicContent (e.g. a filter item's title) the canvas shows the
	// collection item's value; contents stay the fallback, e.g. "No data found".
	const [, , dynamicValue] = kirki.hooks.useDynamicContent(elementId, kirki.getDynamicContentInfo(props));
	const productValue = useProductValue(props, properties.type);
	const sample = contents.filter((part) => typeof part === 'string').join('');
	const text = dynamicValue || (productValue ?? sample);
	if (
		properties.type === 'variant-value' &&
		['variant-color', 'variant-list'].includes(parent?.properties?.type) &&
		!parentSettings.variantName
	) {
		return null;
	}
	if (
		['variant-name', 'variant-selected-value'].includes(properties.type) &&
		getVariantSettings(element).currentVariantLabel === false
	) {
		return null;
	}

	if (Tag === 'img') {
		// e.g. product-image. A void tag, so no children; src and alt come from its attributes.
		return <img {...kirki.getAllAttributes(element)} className={className} ref={elementRef} />;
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
