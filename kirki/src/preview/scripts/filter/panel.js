/**
 * Filter panels and the Apply button. A kirki-ecom-wrapper="filter-panel" groups filters with their
 * Apply button, Clear all, chips and counts (all designed with Kirki elements; the panel's toggle too).
 *
 * Each of these elements works on a scope: the filter panel it is in, or outside a panel the whole page.
 *
 * The Apply button's settings (data-apply-on) choose from which device it shows, like the navigation's
 * hamburger "Show on": a viewport id, 'md' for every device, '' never. While an Apply button shows, the
 * filters of its scope wait for it: picks in them stay a draft (the filters' own options show them), and
 * Apply applies them all at once. Otherwise every change applies at once.
 */
import {
	APPLY_SELECTOR,
	DRAWER_SCOPE_SELECTOR,
	PANEL_SELECTOR,
	WRAPPER_SELECTOR,
} from './constants';
import { getPicked } from './store';
import { getWrapperSelection } from './selection';
import { isShownOnViewport } from './viewport';

/** Resolve the nearest drawer panel using the caller's canvas or DOM tree access. */
export const resolveDrawerPanel = ({ linkedPanel, scopes, findCandidates, includeInline = true }) => {
	if (linkedPanel) return linkedPanel;

	const types = ['authored', 'dedicated', 'frame'];
	if (includeInline) types.push('inline');

	for (const scope of scopes) {
		for (const type of types) {
			const panels = findCandidates(scope, type);
			if (panels.length === 1) return panels[0];
			if (panels.length > 1) return null;
		}
	}
	return null;
};

/**
 * @param {Element} element
 * @returns {HTMLElement|Document} The drawer or filter panel the element is in, or the page.
 */
export const getScope = (element) =>
	element.closest(DRAWER_SCOPE_SELECTOR) ||
	element.closest(PANEL_SELECTOR) ||
	document;

/**
 * @param {HTMLElement|Document} scope
 * @returns {HTMLElement[]} The filters in it.
 */
export const getScopeWrappers = (scope) => [...scope.querySelectorAll(WRAPPER_SELECTOR)];

/**
 * @param {HTMLElement} button An Apply button.
 * @returns {boolean} Whether it shows on this screen width.
 */
const isShown = (button) => {
	const drawer = button.closest(DRAWER_SCOPE_SELECTOR);
	if (drawer) return drawer.dataset.filterDrawerScope === 'view-result';
	const applyOn = button.dataset.applyOn || '';
	return Boolean(applyOn) && isShownOnViewport(applyOn, window.innerWidth);
};

/**
 * @param {Element} element A filter, or a button of a scope.
 * @returns {HTMLElement|Document|null} The scope of a shown Apply button covering the element, if any:
 *     its changes then wait for that button.
 */
export const getWaitingScope = (element) => {
	const drawer = element.closest(DRAWER_SCOPE_SELECTOR);
	if (drawer) {
		const applyButton = drawer.querySelector(APPLY_SELECTOR);
		return applyButton && isShown(applyButton) ? drawer : null;
	}

	const button = [...document.querySelectorAll(APPLY_SELECTOR)].find(
		(apply) => isShown(apply) && getScope(apply).contains(element),
	);
	return button ? getScope(button) : null;
};

/**
 * The picked values with a scope's draft: the page's values, its filters' replaced by what they show.
 *
 * @param {HTMLElement|Document} scope
 * @returns {object} e.g. { category: ['1'], color: ['2'] }
 */
export const getDraftPicked = (scope) => {
	const picked = getPicked();
	getScopeWrappers(scope).forEach((wrapper) => {
		if (scope === document && wrapper.closest(DRAWER_SCOPE_SELECTOR)) return;

		const values = getWrapperSelection(wrapper);
		if (values.length) {
			picked[wrapper.dataset.filterKey] = values;
		} else {
			delete picked[wrapper.dataset.filterKey];
		}
	});
	return picked;
};

/** Shows each Apply button only from the device its settings choose. */
export const syncApplyButtons = () => {
	document.querySelectorAll(APPLY_SELECTOR).forEach((button) => {
		button.style.display = isShown(button) ? '' : 'none';
	});
};
