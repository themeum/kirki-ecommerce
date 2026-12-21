import {
	DRAWER_FRAME_SELECTOR, DRAWER_PANEL_SELECTOR, DRAWER_TRIGGER_SELECTOR, FILTER_OVERLAY_SELECTOR,
	INLINE_FILTERS_SELECTOR, PANEL_SELECTOR, WRAPPER_SELECTOR,
} from './constants';
import { isShownOnViewport } from './viewport';
import { closesOnClickOutside, getSettings } from '../globalAssets/settings';
import { closeGlobalAsset, openMountedAsset } from '../globalAssets/globalAssets';
import { openAssets } from '../globalAssets/openAssets';
import { getFilterValues } from './store';
import { getTargetCollections } from './collections';
import { rerenderOptions } from './options';
import { getWrapperSelection } from './selection';
import { writeSelection } from './sync';
import { resolveDrawerPanel, syncApplyButtons } from './panel';
import { refreshSummaries } from './summary';

const findElement = (id) => id && document.querySelector(`[data-kirki="${CSS.escape(id)}"]`);

const OVERLAY_SELECTOR = `:scope > ${FILTER_OVERLAY_SELECTOR}`;
const DRAWER_ASSET_ID = 'filter-drawer';
const PANEL_SELECTORS = {
	authored: DRAWER_PANEL_SELECTOR,
	dedicated: PANEL_SELECTOR,
	inline: `${INLINE_FILTERS_SELECTOR}:not(${DRAWER_FRAME_SELECTOR})`,
};

const drawerTargets = new WeakMap();
const knownTriggers = new Set();
const hiddenSources = new Set();
const hiddenInlinePanels = new Set();

const makeDrawerTarget = (panel, trigger) => {
	if (!panel) return null;
	const parent = panel.parentElement;
	const overlay = panel.querySelector(OVERLAY_SELECTOR) || parent?.querySelector(OVERLAY_SELECTOR);
	const source = (parent?.matches(DRAWER_FRAME_SELECTOR) || parent?.querySelector(OVERLAY_SELECTOR)) &&
		!parent.contains(trigger) ? parent : panel;
	const section = source.closest('section');
	const inlinePanels = section ? [...section.querySelectorAll(PANEL_SELECTORS.inline)].filter((inline) =>
		inline.closest('section') === section && !inline.querySelector(DRAWER_TRIGGER_SELECTOR),
	) : [];
	return { panel, source, overlay, inlinePanels };
};

const resolveDrawer = (trigger) => {
	const linkedPanel = findElement(trigger.dataset.filterDrawerPanelId);
	const panel = resolveDrawerPanel({
		linkedPanel: linkedPanel && !linkedPanel.contains(trigger) ? linkedPanel : null,
		scopes: [trigger.closest('section') || document.body],
		findCandidates: (scope, type) => [...scope.querySelectorAll(PANEL_SELECTORS[type])]
			.filter((candidate) => !candidate.contains(trigger)),
	});
	return makeDrawerTarget(panel, trigger);
};

const isShown = (trigger) =>
	isShownOnViewport(
		trigger.dataset.filterShowOn || 'md',
		window.innerWidth,
		window.kirkiViewports,
	);

/** Full width leaves no outside to click, so the close button then shows even with its setting off. */
const syncDrawerWidth = (drawer) => {
	const isFullWidth = isShownOnViewport('mobileLandscape', window.innerWidth, window.kirkiViewports);
	drawer.toggleAttribute('data-full-width', isFullWidth);
	drawer.toggleAttribute('data-needs-close-button', isFullWidth || !closesOnClickOutside(drawer));
};

/**
 * @param {HTMLElement} panel
 * @returns {HTMLButtonElement|null} A close button added to a panel designed without one.
 */
const addCloseButton = (panel) => {
	if (panel.querySelector('[data-ecom-close]')) return null;

	const button = document.createElement('button');
	button.type = 'button';
	button.className = 'kirki-filter-drawer-close';
	button.dataset.ecomClose = '';
	button.setAttribute('aria-label', window.wp.i18n.__('Close filters', 'kirki-ecommerce'));
	button.textContent = '×';
	panel.prepend(button);
	return button;
};

export const closeFilterDrawer = (drawer) => {
	if (openAssets.get(DRAWER_ASSET_ID)?.container === drawer) closeGlobalAsset(DRAWER_ASSET_ID);
};

export const syncDrawerTriggers = () => {
	const openDrawer = openAssets.get(DRAWER_ASSET_ID)?.container;
	if (openDrawer) syncDrawerWidth(openDrawer);

	const nextHiddenPanels = new Set();
	const nextHiddenSources = new Set();
	knownTriggers.forEach((trigger) => {
		if (!trigger.isConnected) {
			knownTriggers.delete(trigger);
			return;
		}
		const visible = isShown(trigger);
		trigger.dataset.filterTriggerVisible = String(visible);
		if (visible && !trigger.hasAttribute('disabled')) {
			const target = drawerTargets.get(trigger);
			target?.inlinePanels.forEach((panel) => nextHiddenPanels.add(panel));
			if (target && !target.source.matches(PANEL_SELECTORS.inline)) nextHiddenSources.add(target.source);
		}
	});

	if (!openAssets.has(DRAWER_ASSET_ID)) {
		hiddenSources.forEach((source) => {
			if (nextHiddenSources.has(source)) return;
			source.removeAttribute('data-filter-drawer-source');
			hiddenSources.delete(source);
		});
		nextHiddenSources.forEach((source) => {
			if (source.hasAttribute('data-filter-drawer-source')) return;
			source.setAttribute('data-filter-drawer-source', '');
			hiddenSources.add(source);
		});
	}

	nextHiddenPanels.forEach((panel) => panel.setAttribute('data-filter-inline-hidden', ''));
	hiddenInlinePanels.forEach((panel) => {
		if (!nextHiddenPanels.has(panel)) panel.removeAttribute('data-filter-inline-hidden');
	});
	hiddenInlinePanels.clear();
	nextHiddenPanels.forEach((panel) => hiddenInlinePanels.add(panel));
};

export const initDrawerTriggers = () => {
	if (openAssets.has(DRAWER_ASSET_ID)) return;

	document.querySelectorAll(DRAWER_TRIGGER_SELECTOR).forEach((trigger) => {
		knownTriggers.add(trigger);
		drawerTargets.set(trigger, resolveDrawer(trigger));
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

const openFilterDrawer = (trigger, { panel, source, overlay: authoredOverlay }) => {
	const sourceWasHidden = source?.hasAttribute('data-filter-drawer-source');
	source?.setAttribute('data-filter-drawer-source', '');
	const drawer = document.createElement('div');
	drawer.className = 'kirki-filter-drawer';
	drawer.dataset.ecomSettings = trigger.dataset.ecomSettings ?? '{}';
	const settings = getSettings(drawer);
	drawer.setAttribute('role', 'dialog');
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
	syncDrawerWidth(drawer);

	const originalPosition = document.createComment('filter drawer content');
	panel.before(originalPosition);
	drawer.append(panel);
	panel.setAttribute('data-filter-drawer-content', '');
	const addedCloseButton = addCloseButton(panel);

	const overlay = settings.overlayBackground ? authoredOverlay : null;
	const originalOverlayHidden = authoredOverlay?.hidden;
	let overlayPosition;
	if (overlay) {
		overlayPosition = document.createComment('filter drawer overlay');
		overlay.before(overlayPosition);
		panel.before(overlay);
	}

	const close = () => {
		if (settings.apply === 'view-result') restoreDraft(panel);
		panel.removeAttribute('data-filter-drawer-content');
		addedCloseButton?.remove();
		if (!sourceWasHidden) source?.removeAttribute('data-filter-drawer-source');
		if (overlayPosition) {
			overlayPosition.replaceWith(overlay);
			overlay.hidden = originalOverlayHidden;
		}
		originalPosition.replaceWith(panel);
		if (heading && !originalHeadingId) heading.removeAttribute('id');
		drawer.remove();
		trigger.setAttribute('aria-expanded', 'false');
		initDrawerTriggers();
		syncApplyButtons();
		refreshSummaries();
	};

	document.body.append(drawer);
	trigger.setAttribute('aria-expanded', 'true');
	openMountedAsset(DRAWER_ASSET_ID, drawer, trigger, close);
	(drawer.querySelector('[autofocus]') || drawer).focus({ preventScroll: true });
	syncApplyButtons();
	refreshSummaries();
};

document.addEventListener('click', (event) => {
	const trigger = event.target?.closest?.(DRAWER_TRIGGER_SELECTOR);
	if (!trigger || trigger.hasAttribute('disabled') || !isShown(trigger) || openAssets.has(DRAWER_ASSET_ID)) return;

	const drawer = drawerTargets.get(trigger);
	if (!drawer?.panel.isConnected) return;

	event.preventDefault();
	event.stopPropagation();
	openFilterDrawer(trigger, drawer);
}, true);
