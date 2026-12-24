import React from 'react';
import { EcomComponentIcon } from '../../EcommerceIcons/EcomComponentIcon';
import { useCurrencyCanvas } from '../../utils/currencyCanvas';
import { renderFilterOptions } from '../../utils/filterApi';
import {
	FILTER_ITEM_ASSETS,
	FILTER_SETTINGS_EVENT,
	changeFilter,
	loadProductFilters,
} from '../EcomWrapper/CustomSettings/FilterSettings';
import { getGallerySettings, removeHyphenAndCapitalize } from '../utils';
import CustomSettings from './CustomSettings';
import { galleryShowsImageList } from './CustomSettings/utils';

const { kirki } = window;
const { useState, useEffect } = kirki.hooks;

/**
 * The option list of a filter or sort: shows the options rendered on the server
 * (POST /filters/render-batch, batched with the other filters), like the frontend. The instance child is the item asset;
 * edit it with Edit Component. Settings come from the wrapper's collectionFilter.
 */
const FilterOptions = ({ element, className, elementRef, renderChildren, dynamicProps }) => {
	const Tag = element.properties?.tag || 'div';

	const templateItem = kirki.getDynamicContentInfo(dynamicProps).templateEditContext;
	const parentId = templateItem?.collectionType === 'kirki_ecommerce_products' ? templateItem.id : '';
	const wrapper = kirki.getCanvasElement(element.parentId);
	const settings = wrapper?.properties?.collectionFilter || {};
	const instance = (element.children || [])
		.map((id) => kirki.getCanvasElement(id))
		.find((child) => child?.name === 'instance');
	const [html, setHtml] = useState(null);
	const [version, setVersion] = useState(0);

	useEffect(() => {
		const refresh = (event) => {
			if (event.detail?.wrapperId === element.parentId) setVersion((version) => version + 1);
		};
		window.addEventListener(FILTER_SETTINGS_EVENT, refresh);
		return () => window.removeEventListener(FILTER_SETTINGS_EVENT, refresh);
	}, [element.parentId]);

	// A template's attribute filter (e.g. 'size' from the Shop Page) on a store without that attribute
	// takes the store's first filter of its type, as picking it in "By" would; saved with the page.
	useEffect(() => {
		const type = wrapper?.properties?.type;
		if (!type || type === 'sort') return;

		loadProductFilters().then((filters) => {
			const current = kirki.getCanvasElement(element.parentId);
			const key = current?.properties?.collectionFilter?.key;
			if (!current?.id || filters.some((filter) => filter.id === key && filter.type === type)) return;

			const first = filters.find((filter) => filter.type === type);
			if (first) changeFilter(element.parentId, first);
		});
	}, [element.parentId, settings.key]);

	const request = {
		type: element.properties.type,
		key: settings.key,
		assetId: instance?.properties?.assetId,
		assetVariantId: instance?.properties?.assetVariantId,
		settings,
		withStyle: true,
		// The canvas shows every option, also those without products (left out on the frontend).
		showEmpty: true,
		parentId,
	};

	useEffect(() => {
		let active = true;
		if (!request.assetId) return undefined;

		renderFilterOptions(request)
			.then((result) => active && setHtml(result.html))
			.catch(() => active && setHtml(null));

		return () => {
			active = false;
		};
		// version: a settings change always refetches, even when the request looks the same.
	}, [JSON.stringify(request), version]);

	return (
		<Tag {...kirki.getAllAttributes(element)} className={className} ref={elementRef}>
			{html === null ? (
				renderChildren?.()
			) : (
				<div style={{ display: 'contents', pointerEvents: 'none' }} dangerouslySetInnerHTML={{ __html: html }} />
			)}
		</Tag>
	);
};

const EcomItems = (props) => {
	const { elementId, className, elementRef, renderChildren, otherProps } = props;
	const element = kirki.getCanvasElement(elementId);
	const Tag = element?.properties?.tag || 'div';
	const type = element?.properties?.type;
	const { currencies } = useCurrencyCanvas(type === 'currency-options');

	if (type === 'product-images' && !galleryShowsImageList(getGallerySettings(element))) {
		return null;
	}

	if (FILTER_ITEM_ASSETS[type]) {
		return (
			<FilterOptions
				element={element}
				className={className}
				elementRef={elementRef}
				renderChildren={renderChildren}
				dynamicProps={props}
			/>
		);
	}

	// The chip's instance is not picked on its own, so dragging the chip moves the whole list (an
	// instance moved out leaves the list with the default chip, FilterChipsItems::item_reference()).
	if (type === 'filter-chips') {
		return (
			<Tag {...kirki.getAllAttributes(element)} className={className} ref={elementRef}>
				<div style={{ display: 'contents', pointerEvents: 'none' }}>{renderChildren?.()}</div>
			</Tag>
		);
	}

	const showCurrencies = type === 'currency-options' && currencies.length > 0;
	return (
		<Tag {...kirki.getAllAttributes(element)} className={className} ref={elementRef}>
			{showCurrencies
				? currencies.map((currency) => (
						<React.Fragment key={currency.code}>
							{renderChildren?.({ otherProps: { ...otherProps, currency } })}
						</React.Fragment>
					))
				: renderChildren?.()}
		</Tag>
	);
};

const getTitle = (element) => {
	const { properties } = element;
	const { type } = properties;
	let elementName = removeHyphenAndCapitalize(type);
	switch (type) {
		case 'product-images':
			elementName = 'Product images';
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
	name: 'kirki-ecom-items',
	title: 'Ecommerce items',
	getTitle: getTitle,
	getIcon: getIcon,
	description: 'Ecommerce item group',
	category: 'ecommerce',
	visibility: false,
	source: 'KirkiEcommerce',
	children: [],
	constraints: { childrens: [{ element: '*', condition: 'ALLOW' }] },
	properties: { tag: 'div', type: 'variant-group', settings: { currentVariantLabel: true, hideUnavailable: false } },
	styleVariant: { md: 'display:flex;width:stretch;height:max-content;' },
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
	Component: EcomItems,
	CustomSettings,
};
