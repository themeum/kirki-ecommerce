/**
 * Filter action: one option of a filter collection (e.g. one category).
 *
 * Kirki's "Filter & sort" control drops it inside every item of the filter collection, wrapping the
 * checkbox input and the item title. On the frontend Ecommerce/controller/ElementGenerator.php
 * (render_action) names the checkbox after the collection type and the item id, and
 * Ecommerce/src/preview/scripts/filter/filter.js applies the checked options to the product collection.
 *
 * @typedef {object} FilterActionProperties
 * @property {'label'} tag Wraps the checkbox, so clicking the title toggles it.
 * @property {'filter'} type Rendered as kirki-ecom-action="filter".
 */

/**
 * @typedef {object} FilterAction
 * @property {'filter'} type
 * @property {string} title
 * @property {FilterActionProperties} properties Default properties of the element.
 */

/** @type {FilterAction} */
const filterAction = {
	type: 'filter',
	title: window.wp.i18n.__('Filter', 'kirki'),
	properties: {
		tag: 'label',
		type: 'filter',
	},
};

export default filterAction;
