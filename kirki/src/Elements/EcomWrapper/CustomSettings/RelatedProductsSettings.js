import React from 'react';

const { kirki } = window;
const { useState } = kirki.hooks;
const { Flex, Label, Wrapper, InputNumber, ToggleButton } = kirki.molecules;
const { __ } = window.wp.i18n;

/**
 * Settings of a related products wrapper (kirki-ecom-wrapper of type related-products).
 * They edit the dynamicContent of the product collection inside it, which also has the full
 * collection options (sort, filters, relation) in its own panel.
 *
 * With "Current product" on (relation Inherit), a collection on the product details page or inside
 * a product item lists the products that share a category with it (ProductCollection::related_filters()).
 */

/**
 * @param {object} wrapper
 * @returns {object|null} The first collection inside the wrapper.
 */
const findCollection = (wrapper) => {
	const queue = [...(wrapper?.children || [])];

	while (queue.length) {
		const element = kirki.getCanvasElement(queue.shift());
		if (!element) continue;
		if (element.name === 'collection') return element;
		queue.push(...(element.children || []));
	}

	return null;
};

const RelatedProductsSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const collection = findCollection(kirki.getCanvasElement(elementId));
	// The store update does not re-render the right panel by itself.
	const [, setVersion] = useState(0);

	if (!collection) return null;

	const dynamicContent = collection.properties?.dynamicContent || {};

	const update = (changes) => {
		const current = kirki.getCanvasElement(collection.id)?.properties?.dynamicContent || {};
		kirki.updateElementProperties(collection.id, { dynamicContent: { ...current, ...changes, current_page: 1 } });
		setVersion((version) => version + 1);
	};

	return (
		<>
			<Wrapper type="l-s">
				<Label name={__('Products', 'kirki-ecommerce')} />
				<InputNumber
					value={dynamicContent.items || 4}
					min="1"
					max="24"
					step={1}
					hasUnit={false}
					onChange={(value) => update({ items: value })}
				/>
			</Wrapper>

			<Flex align="center" justify="between">
				<Label name={__('Current product', 'kirki-ecommerce')} />
				<ToggleButton
					key={`${collection.id}-inherit`}
					defaultChecked={Boolean(dynamicContent.inherit)}
					onToggleChange={(value) => {
						const inherit = Boolean(value?.checked ?? value);
						update({ inherit, related: inherit ? false : dynamicContent.related });
					}}
				/>
			</Flex>
		</>
	);
};

export default RelatedProductsSettings;
