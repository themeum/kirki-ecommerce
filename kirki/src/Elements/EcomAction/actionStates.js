const { __ } = window.wp.i18n;

/**
 * Action type => its states, first = the canvas default. Each state is a child kirki-ecom-item type
 * "action-state" (core/Renderers/Item/ActionStateItem.php); the action's settings.state picks the one the
 * canvas shows, the server picks it on the page (core/Renderers/Actions/Base/StatefulAction.php).
 */
export const ACTION_STATES = {
	'submit-review': [
		{ value: 'write', label: __('Write', 'kirki-ecommerce') },
		{ value: 'edit', label: __('Edit', 'kirki-ecommerce') },
		{ value: 'login', label: __('Login', 'kirki-ecommerce') },
		{ value: 'blocked', label: __('Blocked', 'kirki-ecommerce') },
	],
	'delete-review': [
		{ value: 'default', label: __('Default', 'kirki-ecommerce') },
		{ value: 'confirm', label: __('Confirm', 'kirki-ecommerce') },
	],
};

/** @returns {string} The state the canvas shows for an action element. */
export const getActionState = (action) =>
	action?.properties?.settings?.state || ACTION_STATES[action?.properties?.type]?.[0]?.value || '';
