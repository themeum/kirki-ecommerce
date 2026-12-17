import { DRAWER_TRIGGER_SELECTOR, PANEL_SELECTOR, WRAPPER_SELECTOR } from './constants';
import { isShownOnViewport } from './viewport';
import { getSettings } from '../globalAssets/settings';
import { applySettingsStyles, playEnterAnimation, showAsset } from '../globalAssets/styles/globalAssetStyles';
import { holdPageScroll, releasePageScroll } from '../globalAssets/scrollLock';
import { getFilterValues } from './store';
import { getTargetCollections } from './collections';
import { rerenderOptions } from './options';
import { getWrapperSelection } from './selection';
import { writeSelection } from './sync';
import { syncApplyButtons } from './panel';
import { refreshSummaries } from './summary';

const findElement = (id) => id && document.querySelector(`[data-kirki="${CSS.escape(id)}"]`);

const INLINE_SELECTOR = '[kirki-ecom-wrapper="filters-section"]';
const AUTHORED_PANEL_SELECTOR = '[data-filter-drawer-panel]';
const DRAWER_FRAME_SELECTOR = '[data-filter-drawer-frame]';
const OVERLAY_SELECTOR = ':scope > [kirki-ecom-meta="overlay"]';
const CLOSE_CONTROL_SELECTOR = '[data-ecom-close]';

const drawerTargets = new WeakMap();
const knownTriggers = new Set();
const sourceInitialState = new WeakMap();
const hiddenInlinePanels = new Set();

const makeDrawerTarget = (panel, trigger) => {
	if (!panel) return null;
	const parent = panel.parentElement;
	const overlay = panel.querySelector(OVERLAY_SELECTOR) || parent?.querySelector(OVERLAY_SELECTOR);
	const source = (parent?.matches(DRAWER_FRAME_SELECTOR) || parent?.querySelector(OVERLAY_SELECTOR)) &&
		!parent.contains(trigger) ? parent : panel;
	return { panel, source, overlay };
};

const resolveDrawer = (trigger) => {
	const linkedPanel = findElement(trigger.dataset.filterDrawerPanelId);
	if (linkedPanel && linkedPanel !== trigger && !linkedPanel.contains(trigger)) {
		return makeDrawerTarget(linkedPanel, trigger);
	}

	for (let scope = trigger.closest('section') || document.body; scope; scope = scope.parentElement) {
		for (const selector of [AUTHORED_PANEL_SELECTOR, PANEL_SELECTOR,
			`${DRAWER_FRAME_SELECTOR} > :not([kirki-ecom-meta="overlay"])`,
			`${INLINE_SELECTOR}:not(${DRAWER_FRAME_SELECTOR})`]) {
			const panels = [...scope.querySelectorAll(selector)].filter((panel) => !panel.contains(trigger));
			if (panels.length === 1) return makeDrawerTarget(panels[0], trigger);
			if (panels.length > 1) return null;
		}
	}
	return null;
};

const isShown = (trigger) =>
	isShownOnViewport(
		trigger.dataset.filterShowOn || 'md',
		window.innerWidth,
		window.kirkiViewports,
	);

const syncDrawerWidth = (drawer) => {
	drawer.toggleAttribute('data-full-width',
		isShownOnViewport('mobileLandscape', window.innerWidth, window.kirkiViewports),
	);
	drawer.toggleAttribute('data-desktop',
		!isShownOnViewport('tablet', window.innerWidth, window.kirkiViewports),
	);
};

// Storefront templates author the drawer at the tablet breakpoint. Reuse those
// rules above that breakpoint, scoped to the drawer so the shop layout stays intact.
const addDesktopDrawerStyles = (drawer) => {
	const tabletStyles = [...document.querySelectorAll('style[data="kirki-element-styles-tablet"]')];
	const css = tabletStyles
		.flatMap((style) => [...(style.sheet?.cssRules || [])])
		.filter((rule) => rule instanceof CSSMediaRule)
		.flatMap((rule) => [...rule.cssRules])
		.filter((rule) => rule instanceof CSSStyleRule)
		.map((rule) => `:where(.kirki-filter-drawer[data-desktop]) :is(${rule.selectorText}) { ${rule.style.cssText} }`);
	if (!css.length) return;

	const style = document.createElement('style');
	style.textContent = css.join('\n');
	drawer.append(style);
};

let openDrawer;

export const closeFilterDrawer = (drawer) => {
	if (openDrawer?.drawer === drawer) openDrawer.close();
};

export const syncDrawerTriggers = () => {
	const sectionsWithDrawers = new Set();
	knownTriggers.forEach((trigger) => {
		if (!trigger.isConnected) {
			knownTriggers.delete(trigger);
			return;
		}
		const visible = isShown(trigger);
		trigger.dataset.filterTriggerVisible = String(visible);
		const section = drawerTargets.get(trigger)?.source.closest('section');
		if (section && visible && !trigger.hasAttribute('disabled')) {
			sectionsWithDrawers.add(section);
		}
	});

	const nextHiddenPanels = new Set();
	sectionsWithDrawers.forEach((section) => {
		section.querySelectorAll(INLINE_SELECTOR).forEach((panel) => {
			if (panel.closest('section') !== section || panel.hasAttribute('data-filter-drawer-frame') ||
				panel.querySelector(DRAWER_TRIGGER_SELECTOR)) return;
			panel.setAttribute('data-filter-inline-hidden', '');
			nextHiddenPanels.add(panel);
		});
	});
	hiddenInlinePanels.forEach((panel) => {
		if (!nextHiddenPanels.has(panel)) panel.removeAttribute('data-filter-inline-hidden');
	});
	hiddenInlinePanels.clear();
	nextHiddenPanels.forEach((panel) => hiddenInlinePanels.add(panel));
};

export const initDrawerTriggers = () => {
	if (openDrawer) return;

	document.querySelectorAll(DRAWER_TRIGGER_SELECTOR).forEach((trigger) => {
		knownTriggers.add(trigger);
		if (!drawerTargets.has(trigger) || !drawerTargets.get(trigger)?.panel?.isConnected) {
			drawerTargets.set(trigger, resolveDrawer(trigger));
		}
	});
	const sourceVisibility = new Map();
	knownTriggers.forEach((trigger) => {
		if (!trigger.isConnected) return;
		const target = drawerTargets.get(trigger);
		const source = target?.source;
		if (!source || (source.matches(INLINE_SELECTOR) && !source.hasAttribute('data-filter-drawer-frame'))) return;
		sourceVisibility.set(source, (sourceVisibility.get(source) || false) || (isShown(trigger) && !trigger.disabled));
	});
	sourceVisibility.forEach((visible, source) => {
		if (!sourceInitialState.has(source)) sourceInitialState.set(source, source.hasAttribute('data-filter-drawer-source'));
		if (visible) source.setAttribute('data-filter-drawer-source', '');
		else if (!sourceInitialState.get(source)) source.removeAttribute('data-filter-drawer-source');
	});
	syncDrawerTriggers();
};

const restoreDraft = (panel) => {
	panel.querySelectorAll(WRAPPER_SELECTOR).forEach((wrapper) => {
		const [collectionId] = getTargetCollections(wrapper);
		if (!collectionId) return;

		const applied = getFilterValues(collectionId, wrapper.dataset.filterKey);
		if (JSON.stringify(getWrapperSelection(wrapper)) === JSON.stringify(applied)) return;

		writeSelection(wrapper, applied);
		rerenderOptions(wrapper);
	});
};

const FOCUSABLE_SELECTOR = 'a[href], button, input, select, textarea, summary, [contenteditable], [tabindex]';
const findDesignedCloseControl = (panel) => panel.querySelector(CLOSE_CONTROL_SELECTOR);

const openFilterDrawer = (trigger, { panel, source, overlay: authoredOverlay }) => {
	const sourceWasHidden = source?.hasAttribute('data-filter-drawer-source');
	source?.setAttribute('data-filter-drawer-source', '');
	const drawer = document.createElement('div');
	drawer.className = 'kirki-filter-drawer';
	drawer.dataset.ecomSettings = trigger.dataset.ecomSettings ?? '{}';
	const settings = getSettings(drawer);
	drawer.setAttribute('role', 'dialog');
	drawer.setAttribute('aria-modal', 'true');
	const heading = panel.querySelector('[data-filter-drawer-heading], h1, h2, h3, h4, h5, h6, [role="heading"]') ||
		panel.querySelector(':scope > :first-child [data-kirki]');
	const originalHeadingId = heading?.id;
	if (heading) {
		if (!heading.id) heading.id = `kirki-filter-drawer-heading-${Math.random().toString(36).slice(2)}`;
		drawer.setAttribute('aria-labelledby', heading.id);
	} else if (panel.hasAttribute('aria-label')) {
		drawer.setAttribute('aria-label', panel.getAttribute('aria-label'));
	}
	drawer.tabIndex = -1;
	drawer.dataset.filterDrawerScope = settings.apply;
	applySettingsStyles(drawer);
	syncDrawerWidth(drawer);

	const originalPosition = document.createComment('filter drawer content');
	panel.before(originalPosition);
	drawer.append(panel);
	panel.setAttribute('data-filter-drawer-content', '');
	if (source) addDesktopDrawerStyles(drawer);

	const overlay = settings.overlayBackground ? authoredOverlay : null;
	const originalOverlayHidden = authoredOverlay?.hidden;
	let overlayPosition;
	if (overlay) {
		overlayPosition = document.createComment('filter drawer overlay');
		overlay.before(overlayPosition);
		panel.before(overlay);
	}

	const closeControl = findDesignedCloseControl(panel);
	const background = [...document.body.children].filter((element) => !element.inert);
	const close = () => {
		document.removeEventListener('keydown', onKeyDown, true);
		releasePageScroll();
		if (settings.apply === 'view-result') restoreDraft(panel);
		panel.removeAttribute('data-filter-drawer-content');
		if (!sourceWasHidden) source?.removeAttribute('data-filter-drawer-source');
		if (overlayPosition) {
			overlayPosition.replaceWith(overlay);
			overlay.hidden = originalOverlayHidden;
		}
		originalPosition.replaceWith(panel);
		if (heading && !originalHeadingId) heading.removeAttribute('id');
		drawer.remove();
		background.forEach((element) => { element.inert = false; });
		trigger.setAttribute('aria-expanded', 'false');
		openDrawer = undefined;
		if (trigger.isConnected && isShown(trigger)) trigger.focus({ preventScroll: true });
		initDrawerTriggers();
		syncApplyButtons();
		refreshSummaries();
	};

	drawer.addEventListener('click', (event) => {
		if (closeControl?.contains(event.target)) {
			event.preventDefault();
			event.stopPropagation();
			close();
		} else if (settings.closeOnClickOutside && (event.target === drawer || overlay && overlay.contains(event.target))) {
			close();
		}
	}, true);
	const onKeyDown = (event) => {
		if (event.key === 'Escape') {
			event.preventDefault();
			event.stopPropagation();
			close();
			return;
		}
		if (event.key === 'Tab') {
			const focusable = [...drawer.querySelectorAll(FOCUSABLE_SELECTOR)].filter((element) =>
				element.tabIndex >= 0 && !element.matches(':disabled') && element.getClientRects().length &&
				getComputedStyle(element).visibility === 'visible',
			);
			const first = focusable[0];
			const last = focusable[focusable.length - 1];
			const active = document.activeElement;
			if (!first || !focusable.includes(active) || active === (event.shiftKey ? first : last)) {
				event.preventDefault();
				((event.shiftKey ? last : first) || drawer).focus();
			}
			return;
		}
		const control = event.target.closest?.(CLOSE_CONTROL_SELECTOR);
		if (!control || !panel.contains(control) || control.matches('button, input')) return;
		if (event.key === 'Enter' || event.key === ' ') {
			event.preventDefault();
			control.click();
		}
	};

	document.body.append(drawer);
	background.forEach((element) => { element.inert = true; });
	showAsset(drawer);
	holdPageScroll(drawer);
	playEnterAnimation(drawer);
	trigger.setAttribute('aria-expanded', 'true');
	openDrawer = { drawer, trigger, close };
	document.addEventListener('keydown', onKeyDown, true);
	(drawer.querySelector('[autofocus]') || drawer).focus({ preventScroll: true });
	syncApplyButtons();
	refreshSummaries();
};

document.addEventListener('click', (event) => {
	const trigger = event.target?.closest?.(DRAWER_TRIGGER_SELECTOR);
	if (!trigger || trigger.hasAttribute('disabled') || !isShown(trigger) || openDrawer) return;

	// Use the panel in its restored position, especially when another trigger just closed it.
	const drawer = resolveDrawer(trigger);
	if (!drawer) return;
	drawerTargets.set(trigger, drawer);

	event.preventDefault();
	event.stopPropagation();
	openFilterDrawer(trigger, drawer);
}, true);
