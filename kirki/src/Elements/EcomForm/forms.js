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
			{ value: 'author_name', title: __('Name (guests)', 'kirki-ecommerce') },
			{ value: 'author_email', title: __('Email (guests)', 'kirki-ecommerce') },
		],
	},
};

/** States of a form's feedback (kirki-ecom-item form-state). */
export const FORM_STATES = [
	{ value: 'default', title: __('Default', 'kirki-ecommerce') },
	{ value: 'submitting', title: __('Submitting', 'kirki-ecommerce') },
	{ value: 'success', title: __('Success', 'kirki-ecommerce') },
	{ value: 'fail', title: __('Fail', 'kirki-ecommerce') },
];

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
