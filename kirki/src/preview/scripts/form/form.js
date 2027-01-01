/**
 * Sends every kirki-ecom-form (core/Renderers/Form/) as JSON to its data-endpoint, with the REST nonce.
 * The browser checks the rules the server put on the inputs first; a 422 answer puts the server's
 * messages (errors keyed by field) in the field-error metas. With data-body ({key, item, root}, see
 * EcomForm::body()) the fields are sent inside a list, {key: [{...fields, ...item}], ...root fields}. data-form-state items (FormInstance)
 * show the state: default, submitting, success or fail. They are inside the form: in the form asset default holds the
 * buttons; in the review-form asset (the form of review-form-popup and of its inline variant) default holds the fields,
 * and submitting a disabled copy of them, filled with the typed values (fillSubmittingForm). An element of the form
 * outside the states with data-form-show ("default submitting") shows only in those states. A field with a design per state (data-field-state blocks) shows its error
 * blocks while it is invalid (setFieldState). After a success the form dispatches FORM_EVENTS.SUBMITTED.
 */
import { FORM_EVENTS } from '../../customEvents';
import { closeGlobalAsset, ASSET_ATTRIBUTE } from '../globalAssets/globalAssets';
import { setRating } from './rating';

const { __, sprintf } = window.wp.i18n;

const FORM_SELECTOR = 'form[kirki-ecom-form]';

/** The global asset (popup) a form is in, or null. */
const getAsset = (element) => element?.closest?.(`[${ASSET_ATTRIBUTE}]`) || null;

/** A form button's form: the states, with their buttons, are inside it. */
const getForm = (button) => button.closest(FORM_SELECTOR);

/** Shows one state of the form (its data-form-state items). */
const setState = (form, state) => {
	const items = [...form.querySelectorAll('[data-form-state]')];
	if (items.some((item) => item.dataset.formState === state)) {
		items.forEach((item) => {
			if (item.dataset.formState === state) {
				item.removeAttribute('data-element_hide');
			} else {
				item.setAttribute('data-element_hide', 'true');
			}
		});
		// An element outside the states shows only in the states its data-form-show lists, e.g. "default submitting".
		form.querySelectorAll('[data-form-show]').forEach((element) => {
			if (element.dataset.formShow.split(/\s+/).includes(state)) {
				element.removeAttribute('data-element_hide');
			} else {
				element.setAttribute('data-element_hide', 'true');
			}
		});
	}
	form.setAttribute('aria-busy', state === 'submitting' ? 'true' : 'false');
	form.querySelectorAll('button[type="submit"]').forEach((button) => {
		button.disabled = state === 'submitting';
	});
};

/** The form's message metas, in its success and fail states. */
const setMessage = (form, text) => {
	form.querySelectorAll('[kirki-ecom-meta="form-message"]').forEach((meta) => {
		meta.textContent = text;
	});
};

/** The control of a field that is on (not disabled): its input, or a rating's hidden input. */
const getControl = (form, field) => form.querySelector(`[name="${field}"]:not(:disabled)`);

/**
 * A field with a design per state (FieldStateItem: kirki-ecom-item type field-state, side by side in the
 * field's group) shows its error blocks while the field is invalid. The blocks of the other state hide and
 * their inputs are disabled, so one input is sent. The typed value (or the picked rating) and the focus move
 * to the input that shows.
 */
const setFieldState = (form, field, state) => {
	const groups = new Set();
	form.querySelectorAll('[data-field-state]').forEach((block) => {
		if (block.querySelector(`[name="${field}"]`)) groups.add(block.parentElement);
	});

	groups.forEach((group) => {
		const states = [...group.children].filter((block) => block.hasAttribute('data-field-state'));
		const next = states.find((block) => block.dataset.fieldState === state);
		if (!next) return;

		const previous = getControl(form, field);
		const focused = previous && document.activeElement === previous;
		const value = previous?.value;
		const caret = focused ? [previous.selectionStart, previous.selectionEnd] : null;

		states.forEach((block) => {
			const on = block === next;
			if (on) block.removeAttribute('data-element_hide');
			else block.setAttribute('data-element_hide', 'true');
			block.querySelectorAll('input, textarea').forEach((control) => {
				control.disabled = !on;
			});
		});

		const control = getControl(form, field);
		if (!control || control === previous) return;
		if (value !== undefined) control.value = value;
		const stars = control.closest('[kirki-ecom-input="rating"]');
		if (stars) setRating(stars, Number(value) || 0, false, false);
		if (focused) {
			control.focus();
			// An email input has no caret position (null) and throws on setSelectionRange.
			if (caret[0] !== null) control.setSelectionRange(caret[0], caret[1]);
		}
	});
};

const setError = (form, field, message) => {
	setFieldState(form, field, message ? 'error' : 'default');
	form.querySelectorAll(`[kirki-ecom-meta="field-error"][data-field="${field}"]`).forEach((meta) => {
		meta.textContent = message || '';
		if (message) {
			meta.removeAttribute('data-element_hide');
		} else {
			meta.setAttribute('data-element_hide', 'true');
		}
	});
	form.querySelectorAll(`[kirki-ecom-input][data-field="${field}"]`).forEach((input) => {
		input.setAttribute('aria-invalid', message ? 'true' : 'false');
	});
};

const clearErrors = (form) => {
	form.querySelectorAll('[kirki-ecom-meta="field-error"]').forEach((meta) => setError(form, meta.dataset.field, ''));
};

/** The first broken rule of a field, '' when it passes. Same rules as the server's request class. */
const checkField = (form, input) => {
	const field = input.dataset.field;
	const control = getControl(form, field);
	const value = (control?.value || '').trim();
	const min = Number(input.getAttribute('minlength') || 0);
	const max = Number(input.getAttribute('maxlength') || 0);

	if (input.getAttribute('aria-required') === 'true' && !value) {
		return input.getAttribute('kirki-ecom-input') === 'rating'
			? __('Please pick a rating.', 'kirki-ecommerce')
			: __('This field is required.', 'kirki-ecommerce');
	}
	if (value && min && value.length < min) {
		/* translators: %d: number of characters */
		return sprintf(__('Please write at least %d characters.', 'kirki-ecommerce'), min);
	}
	if (value && max && value.length > max) {
		/* translators: %d: number of characters */
		return sprintf(__('Please write at most %d characters.', 'kirki-ecommerce'), max);
	}
	if (value && input.getAttribute('type') === 'email' && !control.checkValidity()) {
		return __('Please enter a valid email address.', 'kirki-ecommerce');
	}
	return '';
};

/** The inputs of the fields as they show: those in a hidden field state (setFieldState) or form state are left out. */
const visibleInputs = (form) =>
	[...form.querySelectorAll('[kirki-ecom-input][data-field]')].filter(
		(input) => !input.closest('[data-field-state][data-element_hide], [data-form-state][data-element_hide]'),
	);

const checkForm = (form) => {
	let first = null;
	visibleInputs(form).forEach((input) => {
		const message = checkField(form, input);
		setError(form, input.dataset.field, message);
		if (message && !first) first = input;
	});
	if (first) {
		// A field with an error design swapped its input: focus the one that shows.
		(first.querySelector('[tabindex="0"]') || getControl(form, first.dataset.field) || first).focus();
	}
	return !first;
};

const getBody = (form) => {
	const body = {};
	new FormData(form).forEach((value, name) => {
		body[name] = typeof value === 'string' ? value.trim() : value;
	});
	if (body.rating !== undefined) body.rating = Number(body.rating) || null;
	if (!form.dataset.body) return body;

	const { key, item = {}, root = [] } = JSON.parse(form.dataset.body);
	const wrapped = { [key]: [{ ...item }] };
	Object.entries(body).forEach(([name, value]) => {
		if (root.includes(name)) wrapped[name] = value;
		else wrapped[key][0][name] = value;
	});
	return wrapped;
};

/** Shows a field's length ("42 / 1500"). */
const setCount = (form, field, value) => {
	form.querySelectorAll(`[kirki-ecom-meta="field-count"][data-field="${field}"]`).forEach((meta) => {
		meta.textContent = meta.dataset.max ? `${value.length} / ${meta.dataset.max}` : String(value.length);
	});
};

/** The submitting state holds a copy of the fields: puts the typed values in it and disables all of it. */
const fillSubmittingForm = (form) => {
	const copy = form.querySelector('[data-form-state="submitting"]');
	if (!copy) return;
	copy.querySelectorAll('[kirki-ecom-input][data-field]').forEach((input) => {
		const field = input.dataset.field;
		const value = getControl(form, field)?.value || '';
		if (input.getAttribute('kirki-ecom-input') === 'rating') setRating(input, Number(value) || 0, false, false);
		else input.value = value;
		setCount(copy, field, value);
	});
	copy.querySelectorAll('input, textarea, button').forEach((control) => {
		control.disabled = true;
	});
	// The stars are not form controls, so disabled does not stop them.
	copy.inert = true;
};

const handleSubmit = async (event) => {
	const form = event.target.closest(FORM_SELECTOR);
	if (!form) return;
	event.preventDefault();
	if (form.getAttribute('aria-busy') === 'true') return;

	clearErrors(form);
	setMessage(form, '');
	if (!checkForm(form)) return;

	const { nonce } = window.wp_kirki_ecommerce || {};
	const headers = { 'Content-Type': 'application/json', Accept: 'application/json' };
	if (nonce) headers['X-WP-Nonce'] = nonce;

	fillSubmittingForm(form);
	setState(form, 'submitting');
	try {
		const response = await fetch(form.dataset.endpoint, {
			method: form.dataset.method || 'POST',
			credentials: 'same-origin',
			headers,
			body: JSON.stringify(getBody(form)),
		});
		const answer = await response.json().catch(() => ({}));
		if (!response.ok) {
			Object.entries(answer.errors || {}).forEach(([field, messages]) => {
				// A listed field comes back as e.g. reviews.0.content.
				setError(form, field.replace(/^.*\.(?=[^.]+$)/, ''), Array.isArray(messages) ? messages[0] : String(messages));
			});
			setMessage(form, answer.message || __('Something went wrong. Please try again.', 'kirki-ecommerce'));
			setState(form, 'fail');
			return;
		}

		setMessage(form, answer.message || '');
		setState(form, 'success');
		form.dispatchEvent(
			new CustomEvent(FORM_EVENTS.SUBMITTED, {
				bubbles: true,
				detail: { type: form.getAttribute('kirki-ecom-form'), data: answer.data },
			}),
		);
	} catch (error) {
		setMessage(form, __('Something went wrong. Please try again.', 'kirki-ecommerce'));
		setState(form, 'fail');
	}
};

/** Updates a field's counter ("42 / 1500") and drops its error once it passes. */
const handleInput = (event) => {
	const input = event.target.closest?.('[kirki-ecom-input][data-field]');
	const form = input?.closest(FORM_SELECTOR);
	if (!form) return;
	const field = input.dataset.field;
	setCount(form, field, getControl(form, field)?.value || '');
	if (input.getAttribute('aria-invalid') === 'true' && !checkField(form, input)) {
		setError(form, field, '');
	}
};

/** form-retry: leaves the fail state and keeps the typed values. */
const handleRetry = (event) => {
	const button = event.target.closest?.('[kirki-ecom-action="form-retry"]');
	const form = button && getForm(button);
	if (!form) return;
	setMessage(form, '');
	setState(form, 'default');
};

/** form-cancel (Cancel, and Done of the success state): resets the form and closes the global asset (popup) it is in. */
const handleClick = (event) => {
	handleRetry(event);
	const button = event.target.closest?.('[kirki-ecom-action="form-cancel"]');
	const form = button && getForm(button);
	if (!form) return;
	form.reset();
	clearErrors(form);
	setMessage(form, '');
	setState(form, 'default');
	form
		.querySelectorAll('[kirki-ecom-input]')
		.forEach((input) => input.dispatchEvent(new Event('input', { bubbles: true })));
	const asset = getAsset(form);
	if (asset) closeGlobalAsset(asset.getAttribute(ASSET_ATTRIBUTE));
};

document.addEventListener('submit', handleSubmit);
document.addEventListener('input', handleInput);
document.addEventListener('click', handleClick);
