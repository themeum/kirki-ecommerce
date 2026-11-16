/** Keep the main image, thumbnail selection, and selected variant in sync. */
import { PRODUCT_DETAILS_EVENTS } from '../../customEvents';

const PRODUCT_SELECTOR = '[kirki-ecom-item="product"]';
const GALLERY_SELECTOR = '[kirki-ecom-items="gallery"]';
const THUMBNAIL_SELECTOR = '[kirki-ecom-item="product-image"]';
const ACTION_SELECTOR = '[kirki-ecom-action="previous-image"], [kirki-ecom-action="next-image"]';

const thumbnailsFor = (gallery) => Array.from(gallery.querySelectorAll(THUMBNAIL_SELECTOR));

/** Show an image and update the selected thumbnail; wrap arrow navigation at either end. */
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

// This click handler is used for both thumbnail selection and arrow navigation. 
// It uses event delegation to avoid adding a click handler to every thumbnail and arrow button.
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

// This keydown handler allows users to select a thumbnail using the keyboard. 
// It also uses event delegation to avoid adding a keydown handler to every thumbnail.
document.addEventListener('keydown', (event) => {
	if (event.key !== 'Enter' && event.key !== ' ') return;
	const thumbnail = event.target?.closest?.(THUMBNAIL_SELECTOR);
	const gallery = thumbnail?.closest(GALLERY_SELECTOR);
	if (!gallery) return;
	event.preventDefault();
	showImage(gallery, thumbnailsFor(gallery).indexOf(thumbnail));
});

// Switch to the selected variant's image within this product's gallery.
// and update the selected thumbnail. If the variant has no image, show the first image.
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

// On page load, show the first image in each gallery or the image indicated 
// by the data-ecom-active-image attribute.
document.addEventListener('DOMContentLoaded', () => {
	document.querySelectorAll(GALLERY_SELECTOR).forEach((gallery) => {
		showImage(gallery, Number(gallery.dataset.ecomActiveImage) || 0);
	});
});
