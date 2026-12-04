/**
 * Filter action: the checkbox of one filter collection option (e.g. one category).
 *
 * Kirki's "Filter & sort" control builds every item of the filter collection as a kirki-ecom-item
 * label holding this checkbox and a kirki-ecom-meta title. On the frontend
 * Ecommerce/controller/Renderers/Actions/FilterAction.php names the checkbox after the collection
 * type and the item id, and Ecommerce/src/preview/scripts/filter/filter.js applies the checked
 * options to the product collection.
 *
 * @typedef {object} FilterActionProperties
 * @property {'input'} tag The checkbox itself.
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
	title: window.wp.i18n.__('Filter', 'kirki-ecommerce'),
	properties: {
		tag: 'input',
		type: 'filter',
	},
};

export default filterAction;
