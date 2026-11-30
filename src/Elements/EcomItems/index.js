import React from 'react';
import { currencies } from '../../utils/currencyCanvas';
import CustomSettings from './CustomSettings';
import { FILTER_ITEM_ASSETS, FILTER_SETTINGS_EVENT } from '../EcomWrapper/CustomSettings/FilterSettings';
import { renderFilterOptions } from '../../utils/filterApi';
import { getGallerySettings, removeHyphenAndCapitalize } from '../utils';
import { galleryShowsImageList } from './CustomSettings/utils';
import { EcomComponentIcon } from '../../EcommerceIcons/EcomComponentIcon';

const { kirki } = window;
const { useState, useEffect } = kirki.hooks;

/**
 * The option list of a filter or sort: shows the options rendered on the server
 * (POST /filters/render-batch, batched with the other filters), like the frontend. The instance child is the item asset;
 * edit it with Edit Component. Settings come from the wrapper's collectionFilter.
 */
const FilterOptions = ({ element, className, elementRef, renderChildren }) => {
	const Tag = element.properties?.tag || 'div';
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

	const request = {
		type: element.properties.type,
		key: settings.key,
		assetId: instance?.properties?.assetId,
		assetVariantId: instance?.properties?.assetVariantId,
		settings,
		withStyle: true,
		// The canvas shows every option, also those without products (left out on the frontend).
		showEmpty: true,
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

const EcomItems = ({ elementId, className, elementRef, renderChildren, otherProps }) => {
	const element = kirki.getCanvasElement(elementId);
	const Tag = element?.properties?.tag || 'div';
	const type = element?.properties?.type;

	if (type === 'product-images' && !galleryShowsImageList(getGallerySettings(element))) {
		return null;
	}

	if (FILTER_ITEM_ASSETS[type]) {
		return (
			<FilterOptions element={element} className={className} elementRef={elementRef} renderChildren={renderChildren} />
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
