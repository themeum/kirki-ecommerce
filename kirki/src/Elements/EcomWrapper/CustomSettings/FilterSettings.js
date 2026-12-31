import React from 'react';

const { kirki } = window;
const { useState, useEffect } = kirki.hooks;
const { Flex, Label, Wrapper, Select, ToggleButton, InputNumber } = kirki.molecules;
const { __ } = window.wp.i18n;

/**
 * Settings of a filter wrapper (kirki-ecom-wrapper of type filter-*), stored in its
 * properties.collectionFilter: { collectionId, type, key, overflow, limit, limitEnabled, accordion, single }.
 * Rendered on the server by Renderers/Wrapper/FilterWrapper.php.
 *
 * - By: switches between the filters of its collection's source (CollectionSource::filters()).
 *   Every filter has the same structure (wrapper > items > item asset instance), so the
 *   wrapper type, its items type and the instance's item asset change together.
 * - Overflow, Limit: how many options show and how more load (not for price, which has one).
 * - Single choice (on by default): picking an option replaces the picked one. Ratings and reviews always do.
 * - Accordion: shows the toggle of options with sub options (categories only).
 */

// Wrapper / items type => item asset rendered once per option.
export const FILTER_ITEM_ASSETS = {
	'filter-category': 'filter-category-item',
	'filter-brand': 'filter-brand-item',
	'filter-color': 'filter-color-item',
	'filter-list': 'filter-list-item',
	'filter-price': 'filter-price-item',
	'filter-rating': 'filter-rating-item',
	sort: 'sort-item',
};

/**
 * Canvas blocks only re-render when their own properties change, so the option list
 * (EcomItems FilterOptions) listens for this to refresh after its wrapper's settings change.
 */
export const FILTER_SETTINGS_EVENT = 'kirki-ecom-filter-settings-change';

const notifyOptionList = (wrapperId) => {
	window.dispatchEvent(new CustomEvent(FILTER_SETTINGS_EVENT, { detail: { wrapperId } }));
};

const OVERFLOW_OPTIONS = [
	{ title: __('Load more', 'kirki-ecommerce'), value: 'load_more' },
	{ title: __('Infinite scroll', 'kirki-ecommerce'), value: 'infinite_scroll' },
];

let collectionSources = null;

/** The registered collection sources. Loaded once per editor. */
const loadSources = () => {
	if (!collectionSources) {
		collectionSources = kirki
			.getExternalPageContextCollectionOptions()
			.then((groups) => (groups || []).flatMap((group) => group?.options || []));
		collectionSources.catch(() => {
			collectionSources = null;
		});
	}
	return collectionSources;
};

/**
 * The filters a filter wrapper can use: those of the collection it links (e.g. the reviews), without a link
 * those of the source that lists its key, else the product collection's.
 *
 * @param {{collectionId?: string, key?: string}} [settings] The wrapper's collectionFilter.
 * @returns {Promise<Array<{id: string, title: string, type: string}>>}
 */
export const loadFilters = async ({ collectionId, key } = {}) => {
	const sources = await loadSources();
	const linkedElement = collectionId ? kirki.getCanvasElement(collectionId) : null;
	const contentKey = linkedElement?.name === 'slider' ? 'dynamicSliderContent' : 'dynamicContent';
	const linked = linkedElement?.properties?.[contentKey]?.collectionType;
	const byType = (type) => sources.find((item) => item?.collectionType === type)?.filters || [];
	if (linked) return byType(linked);

	const owner = sources.find((item) => key && item?.filters?.some((filter) => filter.id === key));
	if (owner) return owner.filters;
	// With reviews off their source is not listed: a review filter must not turn into a product filter.
	return key?.startsWith('review_') ? [] : byType('kirki_ecommerce_products');
};

/**
 * @param {{collectionId?: string, key?: string}} [settings] See loadFilters().
 * @returns {Array<{id: string, title: string, type: string}>}
 */
export const useFilters = ({ collectionId, key } = {}) => {
	const [filters, setFilters] = useState([]);

	useEffect(() => {
		let active = true;
		loadFilters({ collectionId, key }).then((list) => active && setFilters(list));
		return () => {
			active = false;
		};
	}, [collectionId, key]);

	return filters;
};

/**
 * The wrapper's kirki-ecom-items of its own type and that items' instance.
 *
 * @param {object} wrapper
 * @returns {{items: object|null, instance: object|null}}
 */
const findOptionList = (wrapper) => {
	const queue = [...(wrapper.children || [])];

	while (queue.length) {
		const element = kirki.getCanvasElement(queue.shift());
		if (!element) continue;

		if (element.name === 'kirki-ecom-items' && element.properties?.type === wrapper.properties?.type) {
			const instanceId = (element.children || []).find((id) => kirki.getCanvasElement(id)?.name === 'instance');
			return { items: element, instance: instanceId ? kirki.getCanvasElement(instanceId) : null };
		}

		queue.push(...(element.children || []));
	}

	return { items: null, instance: null };
};

/**
 * The plain text inside the wrapper's [data-filter-collapse] heading, e.g. "Categories".
 * Color and list headings hold a filter-name meta instead, which follows the key by itself.
 *
 * @param {object} wrapper
 * @returns {object|null}
 */
const findHeadingText = (wrapper) => {
	const heading = (wrapper.children || [])
		.map((id) => kirki.getCanvasElement(id))
		.find((child) => child?.properties?.attributes?.['data-filter-collapse']);

	const textId = (heading?.children || []).find((id) => kirki.getCanvasElement(id)?.name === 'text');
	return textId ? kirki.getCanvasElement(textId) : null;
};

/**
 * Switches a filter wrapper to another filter, as the "By" setting does.
 *
 * @param {string} wrapperId
 * @param {{id: string, title: string, type: string}} option
 */
export const changeFilter = (wrapperId, option) => {
	const wrapper = kirki.getCanvasElement(wrapperId);
	const { items, instance } = findOptionList(wrapper);

	if (option.type !== wrapper.properties.type && items) {
		kirki.updateElementProperties(items.id, { type: option.type });
		if (instance) {
			kirki.updateElementProperties(instance.id, { assetId: FILTER_ITEM_ASSETS[option.type], assetVariantId: 'base' });
		}
	}

	kirki.updateElementProperties(wrapperId, {
		type: option.type,
		collectionFilter: { ...wrapper.properties.collectionFilter, key: option.id },
	});
	kirki.updateElement({
		element: { ...kirki.getCanvasElement(wrapperId), title: option.title, customTitle: option.title },
	});

	const headingText = findHeadingText(wrapper);
	if (headingText) {
		kirki.updateElementProperties(headingText.id, { contents: [option.title] });
	}
	notifyOptionList(wrapperId);
};

const FilterSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const type = element?.properties?.type;
	const settings = element?.properties?.collectionFilter || {};
	const filters = useFilters(settings);
	// The store update does not re-render the right panel by itself.
	const [, setVersion] = useState(0);

	const update = (changes) => {
		const current = kirki.getCanvasElement(elementId)?.properties?.collectionFilter || {};
		kirki.updateElementProperties(elementId, { collectionFilter: { ...current, ...changes } });
		notifyOptionList(elementId);
		setVersion((version) => version + 1);
	};

	// Price renders a single option, sort a fixed list: neither pages.
	const isPaged = type !== 'sort' && type !== 'filter-price';
	const filterKey = settings.key || '';
	const byOptions = filters
		.filter((option) => FILTER_ITEM_ASSETS[option.type])
		.map((option) => ({ title: option.title, value: option.id }));

	return (
		<>
			{type !== 'sort' && (
				<Wrapper type="l-s">
					<Label name={__('By', 'kirki-ecommerce')} />
					<Select
						name="by"
						value={filterKey}
						options={byOptions}
						onChange={(_event, value) => {
							const option = filters.find((filter) => filter.id === value);
							if (option) {
								changeFilter(elementId, option);
								setVersion((version) => version + 1);
							}
						}}
					/>
				</Wrapper>
			)}

			{isPaged && (
				<>
					<Wrapper type="l-s">
						<Label name={__('Overflow', 'kirki-ecommerce')} />
						<Select
							name="overflow"
							value={settings.overflow || 'load_more'}
							options={OVERFLOW_OPTIONS}
							onChange={(_event, value) => update({ overflow: value })}
						/>
					</Wrapper>

					<Wrapper type="l-s">
						<Label name={__('Limit', 'kirki-ecommerce')} />
						<Flex align="center" gap={8}>
							<InputNumber
								value={settings.limitEnabled ? settings.limit || '' : ''}
								min="1"
								max="100"
								step={1}
								hasUnit={false}
								disabled={!settings.limitEnabled}
								onChange={(value) => update({ limit: value })}
							/>
							<ToggleButton
								key={`${elementId}-limit`}
								defaultChecked={Boolean(settings.limitEnabled)}
								onToggleChange={(value) => update({ limitEnabled: Boolean(value?.checked ?? value) })}
							/>
						</Flex>
					</Wrapper>
				</>
			)}

			{isPaged && type !== 'filter-rating' && !settings.key?.startsWith('review_') && (
				<Flex align="center" justify="between">
					<Label name={__('Single choice', 'kirki-ecommerce')} />
					<ToggleButton
						key={`${elementId}-single`}
						defaultChecked={settings.single !== false}
						onToggleChange={(value) => update({ single: Boolean(value?.checked ?? value) })}
					/>
				</Flex>
			)}

			{type === 'filter-category' && (
				<Flex align="center" justify="between">
					<Label name={__('Accordion', 'kirki-ecommerce')} />
					<ToggleButton
						key={`${elementId}-accordion`}
						defaultChecked={settings.accordion !== false}
						onToggleChange={(value) => update({ accordion: Boolean(value?.checked ?? value) })}
					/>
				</Flex>
			)}
		</>
	);
};

export default FilterSettings;
