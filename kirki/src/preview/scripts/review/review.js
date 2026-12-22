/**
 * Reviews on a product page (core/Renderers/Actions/SubmitReviewAction.php, DeleteReviewAction.php):
 *
 * - [kirki-ecom-action="submit-review"]: data-ecom-state write scrolls to the review form on the page
 *   and focuses its first field; login goes to the login page; blocked does nothing.
 * - [kirki-ecom-action="edit-review"] ("Change your review", in a review item): scrolls to the review form.
 * - [kirki-ecom-action="delete-review"] data-review-id: the first click shows its confirm state, the second
 *   deletes the review. The confirm state goes back after CONFIRM_TIMEOUT ms.
 * - After a review form is sent (FORM_EVENTS.SUBMITTED, type review) or a review is deleted, the review
 *   collections reload, and the summary, the write button and the review filters are replaced with the
 *   page's fresh HTML. The form gets the fresh endpoint, so a new review turns the form into an edit form.
 */
import kirkiPreview from '../../kirki';
import { FORM_EVENTS } from '../../customEvents';
import { apiRoute } from '../../../utils/apiRoute';
import { fetchFreshPage, getCollections, reloadCollection } from '../filter/collections';
import { REVIEWS_TYPE } from '../filter/constants';

const SUBMIT_SELECTOR = '[kirki-ecom-action="submit-review"]';
const EDIT_SELECTOR = '[kirki-ecom-action="edit-review"]';
const DELETE_SELECTOR = '[kirki-ecom-action="delete-review"]';
const FORM_SELECTOR = 'form[kirki-ecom-form="review"]';
const FIELD_SELECTOR = '[kirki-ecom-input]:is(input, textarea, select), [kirki-ecom-input] [tabindex="0"]';
const REFRESH_SELECTOR = [
	SUBMIT_SELECTOR,
	'[kirki-ecom-instance="rating"]',
	'[kirki-ecom-meta="rating"]',
	'[kirki-ecom-meta="rating-average"]',
	'[kirki-ecom-meta="rating-count"]',
	'[kirki-ecom-wrapper][data-filter-key^="review_"]',
].join(', ');
const CONFIRM_TIMEOUT = 5000;

/** Shows one state of a stateful action (its data-action-state children). */
const setState = (action, state) => {
	action.dataset.ecomState = state;
	action.querySelectorAll('[data-action-state]').forEach((item) => {
		if (item.closest('[kirki-ecom-action]') !== action) return;
		if (item.dataset.actionState === state) item.removeAttribute('data-element_hide');
		else item.setAttribute('data-element_hide', 'true');
	});
};

const goToForm = () => {
	const form = document.querySelector(FORM_SELECTOR);
	if (!form) return;
	form.scrollIntoView({ behavior: 'smooth', block: 'start' });
	form.querySelector(FIELD_SELECTOR)?.focus({ preventScroll: true });
};

const reviewCollections = () => {
	const collections = getCollections();
	return Object.keys(collections).filter((id) => collections[id]?.collectionType === REVIEWS_TYPE);
};

/** Reloads the review collections and replaces the review parts of the page with fresh HTML. */
const refreshReviews = async () => {
	const ids = reviewCollections();
	const fresh = await fetchFreshPage();
	ids.forEach((id) => reloadCollection(id, fresh));
	const { DATA_ATTRIBUTE_FOR_ELEMENT_ID: idAttribute, getHTMLElementByID, initPreviewScripts } = kirkiPreview;
	const collections = ids.map((id) => getHTMLElementByID(id, false)).filter(Boolean);

	document.querySelectorAll(REFRESH_SELECTOR).forEach((element) => {
		// Inside a review item: the collection reload replaces it. Its ids repeat per item.
		if (collections.some((collection) => collection.contains(element))) return;
		// Inside a rating instance that was replaced just before.
		if (!element.isConnected) return;
		const id = element.getAttribute(idAttribute);
		const next = id && fresh.querySelector(`[${idAttribute}="${CSS.escape(id)}"]`);
		if (!next) return;
		const node = document.importNode(next, true);
		element.replaceWith(node);
		initPreviewScripts(node, window);
	});

	const freshForm = fresh.querySelector(FORM_SELECTOR);
	document.querySelectorAll(FORM_SELECTOR).forEach((form) => {
		if (!freshForm) return;
		form.dataset.endpoint = freshForm.dataset.endpoint;
		form.dataset.method = freshForm.dataset.method;
	});
};

const deleteReview = async (action) => {
	const { nonce } = window.wp_kirki_ecommerce || {};
	const { method, url } = apiRoute('reviews.delete', { id: action.dataset.reviewId });
	const headers = { Accept: 'application/json' };
	if (nonce) headers['X-WP-Nonce'] = nonce;

	action.setAttribute('aria-busy', 'true');
	try {
		const response = await fetch(url, { method, credentials: 'same-origin', headers });
		if (!response.ok) throw new Error(`Review delete failed: ${response.status}`);
		await refreshReviews();
	} catch (error) {
		console.error(error);
		setState(action, 'default');
	} finally {
		action.removeAttribute('aria-busy');
	}
};

const confirmTimers = new WeakMap();

const handleClick = (event) => {
	const target = event.target instanceof Element ? event.target : null;

	const submit = target?.closest(SUBMIT_SELECTOR);
	if (submit) {
		const { ecomState } = submit.dataset;
		if (ecomState === 'write') {
			event.preventDefault();
			goToForm();
		} else if (ecomState === 'login' && window.wp_kirki_ecommerce?.loginUrl) {
			event.preventDefault();
			window.location.href = window.wp_kirki_ecommerce.loginUrl;
		}
		return;
	}

	if (target?.closest(EDIT_SELECTOR)) {
		event.preventDefault();
		goToForm();
		return;
	}

	const remove = target?.closest(DELETE_SELECTOR);
	if (!remove || !remove.dataset.reviewId || remove.getAttribute('aria-busy') === 'true') return;
	event.preventDefault();
	clearTimeout(confirmTimers.get(remove));
	if (remove.dataset.ecomState !== 'confirm') {
		setState(remove, 'confirm');
		confirmTimers.set(remove, setTimeout(() => setState(remove, 'default'), CONFIRM_TIMEOUT));
		return;
	}
	deleteReview(remove);
};

document.addEventListener('click', handleClick);
document.addEventListener(FORM_EVENTS.SUBMITTED, (event) => {
	if (event.detail?.type !== 'review') return;
	refreshReviews().catch((error) => console.error(error));
});
