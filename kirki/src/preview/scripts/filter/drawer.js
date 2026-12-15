import { DRAWER_TRIGGER_SELECTOR, WRAPPER_SELECTOR } from './constants';
import { isDrawerViewportVisible } from './filterDrawerViewport';
import { findButtonPanel } from './findButtonPanel';
import { handleClick } from '../globalAssets/events/handleClick';
import { getSettings } from '../globalAssets/settings';
import { closeGlobalAsset, openGlobalAssetElement } from '../globalAssets/globalAssets';
import { openAssets } from '../globalAssets/openAssets';
import { GLOBAL_ASSET_EVENTS } from '../../customEvents';
import { getFilterValues } from './store';
import { getTargetCollections } from './collections';
import { rerenderOptions } from './options';
import { getWrapperSelection } from './selection';
import { writeSelection } from './sync';
import { syncApplyButtons } from './panel';
import { refreshSummaries } from './summary';

const CLOSE_CONTROL_SELECTOR = '[data-ecom-close]';
const FILTER_DRAWER_ID = 'filter-drawer';
const panelsByButton = new Map();

const isFilterButtonVisible = (trigger) =>
	isDrawerViewportVisible(trigger.dataset.filterShowOn || 'md');

const updateDrawerSize = (drawer) => {
	drawer.toggleAttribute('data-full-width',
		isDrawerViewportVisible('mobileLandscape'),
	);
};

export const closeFilterDrawer = () => closeGlobalAsset(FILTER_DRAWER_ID);

export const syncDrawerTriggers = () => {
	const openButton = openAssets.get(FILTER_DRAWER_ID)?.trigger;
	if (openButton) {
		if (!openButton.isConnected || !isFilterButtonVisible(openButton))
			closeFilterDrawer();
		else
			updateDrawerSize(
				document.getElementById(`kirki-ecom-${FILTER_DRAWER_ID}`),
			);
	}

	// Several buttons can open the same panel at different breakpoints.
	const hideInlineContainer = new Map();
	for (const [button, target] of panelsByButton) {
		const container = target?.inlineContainer;
		if (container && !hideInlineContainer.has(container))
			hideInlineContainer.set(container, false);
		if (!button.isConnected) {
			panelsByButton.delete(button);
			continue;
		}
		const visible = isFilterButtonVisible(button);
		button.dataset.filterTriggerVisible = String(visible);
		if (container && visible && !button.disabled)
			hideInlineContainer.set(container, true);
	}
	for (const [container, hidden] of hideInlineContainer) {
		container.classList.toggle('kirki-filter-drawer-source-hidden', hidden);
	}
};

export const initDrawerTriggers = () => {
	document.querySelectorAll(DRAWER_TRIGGER_SELECTOR).forEach((button) => {
		const target = panelsByButton.get(button);
		if (target?.panel.isConnected) return;
		target?.inlineContainer.classList.remove(
			'kirki-filter-drawer-source-hidden',
		);
		panelsByButton.set(button, findButtonPanel(button));
	});
	syncDrawerTriggers();
};

const discardUnappliedFilters = (panel) => {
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

const openFilterDrawer = (trigger, { panel, overlay: authoredOverlay }) => {
	const drawer = document.createElement('div');
	drawer.className = 'kirki-filter-drawer';
	drawer.id = `kirki-ecom-${FILTER_DRAWER_ID}`;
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
	updateDrawerSize(drawer);

	const panelPlaceholder = document.createComment('filter drawer content');
	panel.before(panelPlaceholder);
	panel.setAttribute('data-filter-drawer-content', '');
	// Mark it before detaching: on subsequent opens its source may be display:none,
	// and Kirki's preview observers can otherwise capture that hidden state while moving it.
	drawer.append(panel);

	const overlay = settings.overlayBackground ? authoredOverlay : null;
	let overlayPlaceholder;
	if (overlay) {
		overlayPlaceholder = document.createComment('filter drawer overlay');
		overlay.before(overlayPlaceholder);
		panel.before(overlay);
	}

	const closeControl = panel.querySelector(CLOSE_CONTROL_SELECTOR);
	let fallbackClose;
	if (!closeControl) {
		fallbackClose = document.createElement('button');
		fallbackClose.type = 'button';
		fallbackClose.className = 'kirki-filter-drawer-close';
		fallbackClose.setAttribute('data-ecom-close', 'true');
		fallbackClose.setAttribute('aria-label', heading?.textContent.trim()
			? `Close ${heading.textContent.trim()}`
			: 'Close filters');
		fallbackClose.textContent = '×';
		panel.prepend(fallbackClose);
	}
	const restorePanel = (event) => {
		if (event.detail?.assetId !== FILTER_DRAWER_ID) return;
		document.removeEventListener('keydown', keepFocusInDrawer, true);
		if (settings.apply === 'view-result') discardUnappliedFilters(panel);
		panel.removeAttribute('data-filter-drawer-content');
		fallbackClose?.remove();
		if (overlayPlaceholder) {
			overlayPlaceholder.replaceWith(overlay);
		}
		panelPlaceholder.replaceWith(panel);
		if (heading && !originalHeadingId) heading.removeAttribute('id');
		drawer.remove();
		trigger.setAttribute('aria-expanded', 'false');
		syncApplyButtons();
		refreshSummaries();
	};
	const keepFocusInDrawer = (event) => {
		if (event.key !== 'Tab') return;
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
	};

	// Run the shared close handler before a saved interaction on the panel can slide it offscreen.
	drawer.addEventListener('click', (event) => {
		if (event.target.closest?.(CLOSE_CONTROL_SELECTOR)) {
			event.stopPropagation();
			handleClick(event);
		}
	}, true);
	drawer.addEventListener(GLOBAL_ASSET_EVENTS.CLOSE, restorePanel);
	document.body.append(drawer);
	openGlobalAssetElement(drawer, FILTER_DRAWER_ID, { trigger });
	trigger.setAttribute('aria-expanded', 'true');
	document.addEventListener('keydown', keepFocusInDrawer, true);
	(drawer.querySelector('[autofocus]') || drawer).focus({ preventScroll: true });
	syncApplyButtons();
	refreshSummaries();
};

document.addEventListener('click', (event) => {
	const trigger = event.target?.closest?.(DRAWER_TRIGGER_SELECTOR);
	if (!trigger || trigger.hasAttribute('disabled') || !isFilterButtonVisible(trigger) || openAssets.has(FILTER_DRAWER_ID)) return;

	const target = panelsByButton.get(trigger);
	if (!target) return;

	event.preventDefault();
	event.stopPropagation();
	openFilterDrawer(trigger, target);
}, true);
