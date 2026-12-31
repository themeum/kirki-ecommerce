/**
 * Reviews on a product page (core/Renderers/Actions/SubmitReviewAction.php, DeleteReviewAction.php):
 *
 * - [kirki-ecom-action="submit-review"]: data-ecom-state write scrolls to the review form on the page
 *   and focuses its first field; login goes to the login page; blocked does nothing.
 * - [kirki-ecom-action="edit-review"] ("Change your review", in a review item): scrolls to the review form.
 * - Delete opens the review popup. Only its confirmation sends the delete request.
 * - Show more reviews (the review collection's load_more button): loads the next page of the product page
 *   (PAGE_PARAM, ReviewCollection::items()) and appends its reviews. Kirki's own pagination would call its
 *   collection API, which refuses a product page's empty context.
 * - A pick in the rating filter (review_rating, the breakdown rows) scrolls to the review list it filters.
 * - After a review form is sent (FORM_EVENTS.SUBMITTED, type review) or a review is deleted, the review
 *   collections reload, and the summary, the write button and the review filters are replaced with the
 *   page's fresh HTML. The form gets the fresh endpoint, method and body shape, so a new review turns the
 *   form into an edit form (and a deleted one back into a new review form).
 */
import { apiRoute } from '../../../utils/apiRoute';
import { FORM_EVENTS } from '../../customEvents';
import kirkiPreview from '../../kirki';
import { fetchFreshPage, getCollections, getTargetCollections, reloadCollection } from '../filter/collections';
import { closeGlobalAsset, getGlobalAsset, openMountedAsset } from '../globalAssets/globalAssets';
import { DELETE_REVIEW_SELECTOR, INPUT_SELECTOR, REVIEWS_TYPE } from '../filter/constants';

const { __ } = window.wp.i18n;
const SUBMIT_SELECTOR = '[kirki-ecom-action="submit-review"]';
const EDIT_SELECTOR = '[kirki-ecom-action="edit-review"]';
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
// Only the breakdown: the review filter above the list (filter-list) has the same key.
const RATING_FILTER_SELECTOR = '[kirki-ecom-wrapper="filter-rating"][data-filter-key="review_rating"]';
const LOAD_MORE_SELECTOR = '[data-kirki-pagination] [data-kirki-type="load_more"]';
const WRAPPER_SELECTOR = '[kirki-collection="wrapper"]';
const PAGE_PARAM = 'review_page'; // ReviewCollection::PAGE_PARAM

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

const goToFilteredReviews = (event) => {
	const input = event.target instanceof Element ? event.target.closest(INPUT_SELECTOR) : null;
	const wrapper = input?.closest(RATING_FILTER_SELECTOR);
	if (!wrapper) return;
	const id = getTargetCollections(wrapper).find((collectionId) => reviewCollections().includes(collectionId));
	kirkiPreview.getHTMLElementByID(id, false)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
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
		if (!id) return;
		// Ids repeat in the items of a collection (product cards), so match by position too.
		const selector = `[${idAttribute}="${CSS.escape(id)}"]`;
		const next = fresh.querySelectorAll(selector)[[...document.querySelectorAll(selector)].indexOf(element)];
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
		// A new review is sent wrapped in a list (data-body), an edit is sent flat (no data-body).
		if (freshForm.dataset.body) form.dataset.body = freshForm.dataset.body;
		else delete form.dataset.body;
	});
};

/** Appends the next page of reviews to the review collection that the button belongs to. */
const loadMoreReviews = async (button) => {
	const pagination = button.closest('[data-kirki-pagination]');
	const { DATA_ATTRIBUTE_FOR_ELEMENT_ID: idAttribute, getHTMLElementByID, initPreviewScripts } = kirkiPreview;
	const id = reviewCollections().find((collectionId) => getHTMLElementByID(collectionId, false)?.contains(button));
	if (!pagination || !id || button.getAttribute('aria-busy') === 'true') return;

	const total = Number(pagination.dataset.totalPages) || 1;
	const page = (Number(pagination.dataset.currentPage) || 1) + 1;
	if (page > total) return;

	button.setAttribute('aria-busy', 'true');
	try {
		const fresh = await fetchFreshPage({ [PAGE_PARAM]: page });
		const next = fresh.querySelector(`[${idAttribute}="${CSS.escape(id)}"] ${WRAPPER_SELECTOR}`);
		const wrapper = getHTMLElementByID(id, false)?.querySelector(WRAPPER_SELECTOR);
		if (!next || !wrapper) return;

		[...next.children]
			.filter((child) => child.tagName === 'DIV')
			.forEach((child) => {
				const node = document.importNode(child, true);
				wrapper.appendChild(node);
				initPreviewScripts(node, window);
			});
		pagination.dataset.currentPage = String(page);
		if (page >= total) button.setAttribute('data-element_hide', 'true');
	} catch (error) {
		console.error(error);
	} finally {
		button.removeAttribute('aria-busy');
	}
};

const deleteReview = async (action, container, confirm, errorMessage) => {
	const { nonce } = window.wp_kirki_ecommerce || {};
	const { method, url } = apiRoute('reviews.delete', { id: action.dataset.reviewId });
	const headers = { Accept: 'application/json' };
	if (nonce) headers['X-WP-Nonce'] = nonce;

	if (errorMessage) errorMessage.textContent = '';
	action.setAttribute('aria-busy', 'true');
	container.setAttribute('aria-busy', 'true');
	confirm.disabled = true;

	try {
		const response = await fetch(url, { method, credentials: 'same-origin', headers });
		if (!response.ok) throw new Error(`Review delete failed: ${response.status}`);
	} catch (error) {
		action.removeAttribute('aria-busy');
		console.error(error);
		if (errorMessage) {
			errorMessage.textContent = __('Could not delete your review. Please try again.', 'kirki-ecommerce');
		}
		return;
	} finally {
		container.removeAttribute('aria-busy');
		confirm.disabled = false;
	}

	try {
		closeGlobalAsset(action.dataset.ecomPopup);
		await refreshReviews();
	} catch (error) {
		console.error(error);
		const message = document.createElement('p');
		message.setAttribute('role', 'alert');
		message.textContent = __('Your review was deleted. Reload the page to see the updated reviews.', 'kirki-ecommerce');
		if (action.isConnected) {
			action.replaceWith(message);
		} else {
			document.querySelector(FORM_SELECTOR)?.before(message);
		}
	} finally {
		action.removeAttribute('aria-busy');
	}
};

const openDeletePopup = (action) => {
	const assetId = action.dataset.ecomPopup;
	if (!assetId) return;

	const container = getGlobalAsset(assetId);
	const popup = container?.querySelector('[kirki-ecom-wrapper="delete-review"]');
	const confirm = popup?.querySelector('[data-ecom-confirm]');
	if (!confirm || container.hasAttribute('data-open')) return;

	// Older popups may have had their error block switched off.
	const errorMessage = popup.querySelector('[kirki-ecom-meta="popup-error"]') || document.createElement('div');
	if (!errorMessage.parentNode) {
		errorMessage.setAttribute('role', 'alert');
		confirm.before(errorMessage);
	}
	const onConfirm = () => deleteReview(action, container, confirm, errorMessage);
	confirm.addEventListener('click', onConfirm);
	openMountedAsset(assetId, container, action, () => {
		confirm.removeEventListener('click', onConfirm);
		if (errorMessage) errorMessage.textContent = '';
	});
	popup.querySelector('[data-ecom-cancel]')?.focus();
};

const handleClick = (event) => {
	const target = event.target instanceof Element ? event.target : null;

	const more = target?.closest(LOAD_MORE_SELECTOR);
	if (more && reviewCollections().some((id) => kirkiPreview.getHTMLElementByID(id, false)?.contains(more))) {
		// Before Kirki's own handler on the button, which would call its collection API.
		event.preventDefault();
		event.stopImmediatePropagation();
		loadMoreReviews(more);
		return;
	}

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

	const remove = target?.closest(DELETE_REVIEW_SELECTOR);
	if (!remove || !remove.dataset.reviewId || remove.getAttribute('aria-busy') === 'true') return;
	event.preventDefault();
	openDeletePopup(remove);
};

document.addEventListener('click', handleClick, true);
document.addEventListener('change', goToFilteredReviews);
document.addEventListener(FORM_EVENTS.SUBMITTED, (event) => {
	if (event.detail?.type !== 'review') return;
	refreshReviews().catch((error) => console.error(error));
});
