/** Keep a product gallery in sync with its thumbnails and selected variant. */
import { PRODUCT_DETAILS_EVENTS } from '../../customEvents';

const PRODUCT_SELECTOR = '[kirki-ecom-item="product"]';
const GALLERY_SELECTOR = '[kirki-ecom-items="gallery"]';
const THUMBNAIL_SELECTOR = '[kirki-ecom-item="product-image"]';
const ACTION_SELECTOR = '[kirki-ecom-action="previous-image"], [kirki-ecom-action="next-image"]';

const thumbnailsFor = (gallery) => Array.from(gallery.querySelectorAll(THUMBNAIL_SELECTOR));

const showImage = (gallery, index) => {
	const thumbnails = thumbnailsFor(gallery);
	const mainImage = gallery.querySelector('[data-ecom-main-image]');
	if (!mainImage || !thumbnails.length) return;

	const nextIndex = (index + thumbnails.length) % thumbnails.length;
	const selected = thumbnails[nextIndex];
	const url = selected.dataset.ecomImageUrl;
	if (!url) return;

	mainImage.src = url;
	mainImage.alt = selected.querySelector('img')?.alt || '';
	gallery.dataset.ecomActiveImage = String(nextIndex);
	thumbnails.forEach((thumbnail, position) => {
		const active = position === nextIndex;
		thumbnail.setAttribute('aria-pressed', String(active));
		thumbnail.style.boxShadow = active ? '0 0 0 2px #1680ff' : '';
	});
};

document.addEventListener('click', (event) => {
	const thumbnail = event.target?.closest?.(THUMBNAIL_SELECTOR);
	if (thumbnail) {
		const gallery = thumbnail.closest(GALLERY_SELECTOR);
		if (gallery) showImage(gallery, thumbnailsFor(gallery).indexOf(thumbnail));
		return;
	}

	const action = event.target?.closest?.(ACTION_SELECTOR);
	const gallery = action?.closest(GALLERY_SELECTOR);
	if (!gallery) return;
	const direction = action.getAttribute('kirki-ecom-action') === 'next-image' ? 1 : -1;
	showImage(gallery, (Number(gallery.dataset.ecomActiveImage) || 0) + direction);
});

document.addEventListener('keydown', (event) => {
	if (event.key !== 'Enter' && event.key !== ' ') return;
	const thumbnail = event.target?.closest?.(THUMBNAIL_SELECTOR);
	const gallery = thumbnail?.closest(GALLERY_SELECTOR);
	if (!gallery) return;
	event.preventDefault();
	showImage(gallery, thumbnailsFor(gallery).indexOf(thumbnail));
});

document.addEventListener(PRODUCT_DETAILS_EVENTS.VARIANT_CHANGE, (event) => {
	const product = event.target.closest(PRODUCT_SELECTOR);
	if (!product) return;
	const media = event.detail?.variant?.media;
	product.querySelectorAll(GALLERY_SELECTOR).forEach((gallery) => {
		if (gallery.closest(PRODUCT_SELECTOR) !== product) return;
		const thumbnails = thumbnailsFor(gallery);
		const selected = thumbnails.findIndex(
			(thumbnail) =>
				(media?.id && thumbnail.dataset.ecomMediaId === String(media.id)) ||
				(media?.url && thumbnail.dataset.ecomImageUrl === media.url),
		);
		showImage(gallery, selected >= 0 ? selected : 0);
	});
});

document.addEventListener('DOMContentLoaded', () => {
	document.querySelectorAll(GALLERY_SELECTOR).forEach((gallery) => {
		showImage(gallery, Number(gallery.dataset.ecomActiveImage) || 0);
	});
});
