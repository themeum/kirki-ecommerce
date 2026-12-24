const { kirki } = window;
const { __ } = window.wp.i18n;

/**
 * Form type => its fields, as core/Renderers/Form/ReviewForm.php accepts them. The right panel lists these
 * for a kirki-ecom-input inside the form; the server sets each field's name and rules.
 */
export const FORMS = {
	review: {
		title: __('Review', 'kirki-ecommerce'),
		fields: [
			{ value: 'rating', title: __('Rating', 'kirki-ecommerce') },
			{ value: 'title', title: __('Title', 'kirki-ecommerce') },
			{ value: 'content', title: __('Review text', 'kirki-ecommerce') },
		],
	},
};

/** Field states: the design of a field per state (kirki-ecom-item type field-state), shown one at a time. */
export const FIELD_STATES = [
	{ value: 'default', label: __('Default', 'kirki-ecommerce') },
	{ value: 'error', label: __('Error', 'kirki-ecommerce') },
];

/** The field-state item an element is in (the closest one), null when none. */
export const getFieldStateItem = (element) => {
	let parentId = element?.parentId;
	while (parentId) {
		const parent = kirki.getCanvasElement(parentId);
		if (parent?.name === 'kirki-ecom-item' && parent.properties?.type === 'field-state') return parent;
		parentId = parent?.parentId;
	}
	return null;
};

/** Sets the state the canvas shows on every field-state item next to the given one (same group). */
export const previewFieldState = (stateItem, value) => {
	const group = kirki.getCanvasElement(stateItem?.parentId);
	(group?.children || []).forEach((id) => {
		const sibling = kirki.getCanvasElement(id);
		if (sibling?.properties?.type !== 'field-state') return;
		kirki.updateElementProperties(id, {
			settings: { ...(sibling.properties.settings || {}), preview: value },
		});
	});
};

/** The kirki-ecom-form an element is in, null when none. */
export const getClosestForm = (element) => {
	let parentId = element?.parentId;
	while (parentId) {
		const parent = kirki.getCanvasElement(parentId);
		if (parent?.name === 'kirki-ecom-form') return parent;
		parentId = parent?.parentId;
	}
	return null;
};
