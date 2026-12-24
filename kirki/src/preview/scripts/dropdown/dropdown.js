/**
 * Dropdowns: the sort and the currency wrapper (core/Renderers/Wrapper/Base/EcomWrapper::dropdown()). A trigger shows
 * a list. The wrapper's data-dropdown tells when the list opens (click, hover, always) and data-dropdown-dismiss when
 * it closes (click, mouseleave), as the Show on and Dismiss settings of a Kirki navigation item do. While the list is
 * open the wrapper has data-open; styles/dropdown.scss hides the list otherwise.
 * The trigger is [data-dropdown-trigger] (the sort's older [data-filter-dropdown] too), the list [data-dropdown-list]
 * (the sort's option list too).
 */
export const ROOT_SELECTOR = '[data-dropdown]';
const TRIGGER_SELECTOR = '[data-dropdown-trigger], [data-filter-dropdown]';
const LIST_SELECTOR = '[data-dropdown-list], [kirki-ecom-items][data-page]';
// Time to cross the gap between the trigger and the list, which is outside the wrapper.
const LEAVE_DELAY = 300;

/**
 * @param {HTMLElement} root The dropdown wrapper.
 * @param {boolean} open
 */
export const setDropdownOpen = (root, open) => {
	root.toggleAttribute('data-open', open);
	root.querySelector(TRIGGER_SELECTOR)?.setAttribute('aria-expanded', open ? 'true' : 'false');

	// A design that hides the list itself (display:none, as the first sort dropdown did) shows it while open.
	const list = root.querySelector(LIST_SELECTOR);
	if (!list) return;
	const hiddenByDesign = open && getComputedStyle(list).display === 'none';
	list.style.display = hiddenByDesign ? 'flex' : '';
	list.style.flexDirection = hiddenByDesign ? 'column' : '';
};

const isDismissOnClick = (root) => root.dataset.dropdownDismiss !== 'mouseleave';

document.addEventListener('click', (event) => {
	if (!(event.target instanceof Element)) return;

	document.querySelectorAll(`${ROOT_SELECTOR}[data-open]`).forEach((root) => {
		if (root.dataset.dropdown !== 'always' && !root.contains(event.target)) setDropdownOpen(root, false);
	});

	const root = event.target.closest(ROOT_SELECTOR);
	if (!root || root.dataset.dropdown === 'always') return;

	if (event.target.closest(TRIGGER_SELECTOR)) {
		setDropdownOpen(root, isDismissOnClick(root) ? !root.hasAttribute('data-open') : true);
	} else if (root.dataset.dropdown === 'hover' && isDismissOnClick(root)) {
		// Hover opened it and Dismiss is Click: a click inside closes it.
		setDropdownOpen(root, false);
	}
});

document.addEventListener('mouseover', (event) => {
	const root = event.target instanceof Element ? event.target.closest(ROOT_SELECTOR) : null;
	if (root?.dataset.dropdown === 'hover' && !root.contains(event.relatedTarget)) setDropdownOpen(root, true);
});

document.addEventListener('mouseout', (event) => {
	const root = event.target instanceof Element ? event.target.closest(ROOT_SELECTOR) : null;
	if (!root || root.dataset.dropdown === 'always' || isDismissOnClick(root) || root.contains(event.relatedTarget)) return;
	setTimeout(() => {
		if (!root.matches(':hover')) setDropdownOpen(root, false);
	}, LEAVE_DELAY);
});

document.addEventListener('keydown', (event) => {
	if (!(event.target instanceof Element)) return;

	if (event.key === 'Escape') {
		document.querySelectorAll(`${ROOT_SELECTOR}[data-open]`).forEach((root) => {
			if (root.dataset.dropdown === 'always') return;
			if (root.contains(document.activeElement)) document.activeElement.blur();
			setDropdownOpen(root, false);
		});
		return;
	}

	// Enter / Space on a trigger that is not a button acts as a click.
	const trigger = event.target.closest(TRIGGER_SELECTOR);
	if ((event.key === 'Enter' || event.key === ' ') && trigger === event.target && !trigger.matches('button, summary')) {
		event.preventDefault();
		trigger.click();
	}
});
