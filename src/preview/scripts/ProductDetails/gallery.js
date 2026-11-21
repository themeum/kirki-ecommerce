/** Keep the main image, thumbnail selection, and selected variant in sync. */
import { PRODUCT_DETAILS_EVENTS } from '../../customEvents';

const PRODUCT_SELECTOR = '[kirki-ecom-item="product"]';
const GALLERY_SELECTOR = '[kirki-ecom-items="gallery"]';
const STRIP_SELECTOR = '[kirki-ecom-items="product-images"]';
const THUMBNAIL_SELECTOR = '[kirki-ecom-item="product-image"]';
const ACTION_SELECTOR = '[kirki-ecom-action="previous-image"], [kirki-ecom-action="next-image"]';

const thumbnailsFor = (gallery) => Array.from(gallery.querySelectorAll(THUMBNAIL_SELECTOR));

const imageCountFor = (gallery) => Number(gallery.dataset.ecomImageCount) || thumbnailsFor(gallery).length;

const showIndicator = (gallery, index) => {
	gallery.querySelectorAll('[data-ecom-indicator-dot]').forEach((dot) => {
		const active = Number(dot.dataset.ecomIndicatorDot) === index;
		dot.style.opacity = active ? '1' : '0.5';
		dot.setAttribute('aria-current', String(active));
	});

	const current = gallery.querySelector('[data-ecom-indicator-current]');
	if (current) current.textContent = String(index + 1);
};

const showArrows = (gallery, index, count) => {
	const hideAtEnds = gallery.dataset.ecomHideArrowsEnds === 'true';

	gallery.querySelectorAll(ACTION_SELECTOR).forEach((arrow) => {
		if (arrow.closest(GALLERY_SELECTOR) !== gallery) return;
		const atEnd = arrow.getAttribute('kirki-ecom-action') === 'next-image' ? index >= count - 1 : index <= 0;

		arrow.style.display = hideAtEnds && atEnd ? 'none' : '';
	});
};

const HIGHLIGHT_RING = 2;

// slide the prev/next img into strip's visible area if it was outside the strip length
const slideIntoView = (thumbnail, animate) => {
	const strip = thumbnail?.closest(STRIP_SELECTOR);
	if (!strip) return;

	const stripBox = strip.getBoundingClientRect();
	const thumbBox = thumbnail.getBoundingClientRect();
	// Negative short of the visible area, positive past it, 0 while already clear of both edges.
	const shift = (before, after) => (before < 0 ? before : Math.max(after, 0));
	const axis = (thumbStart, stripStart, thumbEnd, stripEnd) =>
		shift(thumbStart - stripStart - HIGHLIGHT_RING, thumbEnd - stripEnd + HIGHLIGHT_RING);

	strip.scrollTo({
		top: strip.scrollTop + axis(thumbBox.top, stripBox.top, thumbBox.bottom, stripBox.bottom),
		left: strip.scrollLeft + axis(thumbBox.left, stripBox.left, thumbBox.right, stripBox.right),
		behavior: animate ? 'smooth' : 'auto',
	});
};

/** Show an image and update the selected thumbnail; wrap arrow navigation at either end. */
const showImage = (gallery, index, animate = true) => {
	const thumbnails = thumbnailsFor(gallery);
	const mainImage = gallery.querySelector('[data-ecom-main-image]');
	const count = imageCountFor(gallery);
	if (!mainImage || !count) return;

	const nextIndex = (index + count) % count;
	const selected = thumbnails[nextIndex];

	const url = selected?.dataset.ecomImageUrl;

	if (url) {
		mainImage.src = url;
		mainImage.alt = selected.querySelector('img')?.alt || '';
	}

	gallery.dataset.ecomActiveImage = String(nextIndex);
	thumbnails.forEach((thumbnail, position) => {
		const active = position === nextIndex;
		thumbnail.setAttribute('aria-pressed', String(active));
		// need appropriate color from design team
		thumbnail.style.boxShadow = active ? '0 0 0 2px #1680ff' : '';
	});

	showIndicator(gallery, nextIndex);
	showArrows(gallery, nextIndex, count);
	slideIntoView(selected, animate);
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
		showImage(gallery, Number(gallery.dataset.ecomActiveImage) || 0, false);
	});
});
