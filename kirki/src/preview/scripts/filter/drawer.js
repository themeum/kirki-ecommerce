import { APPLY_SELECTOR, DRAWER_TRIGGER_SELECTOR, PANEL_SELECTOR, WRAPPER_SELECTOR } from './constants';
import { isDrawerViewportVisible } from '../../../Elements/EcomAction/filterDrawerViewport';
import { getSettings } from '../globalAssets/settings';
import { applySettingsStyles, playEnterAnimation, showAsset } from '../globalAssets/styles/globalAssetStyles';
import { getFilterValues } from './store';
import { getTargetCollections } from './collections';
import { rerenderOptions } from './options';
import { getWrapperSelection } from './selection';
import { writeSelection } from './sync';
import { syncApplyButtons } from './panel';
import { refreshSummaries } from './summary';

const findElement = (id) => id && document.querySelector(`[data-kirki="${CSS.escape(id)}"]`);

const INLINE_SELECTOR = '[kirki-ecom-wrapper="filters-section"]';
const DRAWER_PANEL_SELECTOR = `[data-filter-drawer-panel], ${PANEL_SELECTOR}`;
const DRAWER_FRAME_SELECTOR = `:is([data-filter-drawer-frame], ${INLINE_SELECTOR}:has(> [kirki-ecom-meta="overlay"]))`;
const DRAWER_SOURCE_SELECTOR = `${DRAWER_FRAME_SELECTOR}, [data-filter-drawer-source], [data-filter-drawer-content]`;
const OVERLAY_SELECTOR = ':scope > [kirki-ecom-meta="overlay"]';
const CLOSE_CONTROL_SELECTOR = '[data-ecom-close]';

const findInlinePanel = (trigger) => {
	const findAvailablePanel = (root) => {
		const panels = [...root.querySelectorAll(INLINE_SELECTOR)].filter((inlinePanel) =>
			!inlinePanel.contains(trigger) && !inlinePanel.closest(DRAWER_SOURCE_SELECTOR),
		);
		return panels.length === 1 ? panels[0] : null;
	};
	const page = trigger.closest('.kirki-page') || document;
	const section = trigger.closest('section');
	const sectionInlinePanel = section && findAvailablePanel(section);
	if (sectionInlinePanel) return sectionInlinePanel;

	const triggers = [...page.querySelectorAll(DRAWER_TRIGGER_SELECTOR)];
	const panelId = trigger.dataset.filterDrawerPanelId;
	if (triggers.length === 1 || (panelId && triggers.every((button) =>
		button.dataset.filterDrawerPanelId === panelId,
	))) {
		return findAvailablePanel(page);
	}
	return null;
};

const findDrawer = (trigger) => {
	const section = trigger.closest('section') || trigger.closest('.kirki-page') || document;
	const linkedPanel = findElement(trigger.dataset.filterDrawerPanelId);
	const panels = linkedPanel ? [linkedPanel] : [...section.querySelectorAll(DRAWER_PANEL_SELECTOR)];
	const availablePanels = panels.filter((panel) =>
		!panel.contains(trigger) && !panel.closest('[data-filter-drawer-content]') &&
		(linkedPanel || !panel.closest(INLINE_SELECTOR) || panel.closest(DRAWER_FRAME_SELECTOR)),
	);
	if (availablePanels.length === 1) {
		const [panel] = availablePanels;
		return { panel, source: panel.closest(DRAWER_FRAME_SELECTOR) || panel };
	}

	// Older Shop layouts use a dedicated sidebar frame with a direct overlay child.
	const frames = section.querySelectorAll(DRAWER_FRAME_SELECTOR);
	if (!availablePanels.length && frames.length === 1 && !frames[0].contains(trigger)) {
		const panel = frames[0].querySelector(`:scope > :has(${WRAPPER_SELECTOR})`);
		if (panel) return { panel, source: frames[0] };
	}

	const inlinePanel = findInlinePanel(trigger);
	return inlinePanel ? { panel: inlinePanel } : null;
};

const findDesignedCloseControl = (panel) => panel.querySelector(CLOSE_CONTROL_SELECTOR);

const isShown = (trigger) =>
	isDrawerViewportVisible(
		trigger.dataset.filterShowOn || 'md',
		window.innerWidth,
		window.kirkiViewports,
	);

const syncDrawerWidth = (drawer) => {
	drawer.toggleAttribute('data-full-width',
		isDrawerViewportVisible('mobileLandscape', window.innerWidth, window.kirkiViewports),
	);
	drawer.toggleAttribute('data-desktop',
		!isDrawerViewportVisible('tablet', window.innerWidth, window.kirkiViewports),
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
let hiddenInlinePanels = new Set();

export const closeFilterDrawer = (drawer) => {
	if (openDrawer?.drawer === drawer) openDrawer.close();
};

export const syncDrawerTriggers = () => {
	const nextHiddenPanels = new Set();
	document.querySelectorAll(DRAWER_TRIGGER_SELECTOR).forEach((trigger) => {
		const visible = isShown(trigger);
		trigger.dataset.filterTriggerVisible = String(visible);
		if (!visible || trigger.disabled) return;

		const inlinePanel = openDrawer?.trigger === trigger ? openDrawer.inlinePanel : findInlinePanel(trigger);
		if (inlinePanel) nextHiddenPanels.add(inlinePanel);
	});
	hiddenInlinePanels.forEach((panel) => {
		if (!nextHiddenPanels.has(panel)) panel.removeAttribute('data-filter-inline-hidden');
	});
	nextHiddenPanels.forEach((panel) => panel.setAttribute('data-filter-inline-hidden', ''));
	hiddenInlinePanels = nextHiddenPanels;

	if (openDrawer && (!openDrawer.trigger.isConnected || !isShown(openDrawer.trigger))) {
		openDrawer.close();
	} else if (openDrawer) {
		syncDrawerWidth(openDrawer.drawer);
	}
};

export const initDrawerTriggers = () => {
	document.querySelectorAll(DRAWER_TRIGGER_SELECTOR).forEach((trigger) => {
		if (openDrawer?.trigger === trigger) return;
		const drawer = findDrawer(trigger);
		if (!drawer?.panel?.hasAttribute('data-filter-drawer-content')) {
			drawer?.source?.setAttribute('data-filter-drawer-source', '');
		}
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
const openFilterDrawer = (trigger, { panel, source }) => {
	const inlinePanel = findInlinePanel(trigger);
	const sourceWasHidden = source?.hasAttribute('data-filter-drawer-source');
	source?.setAttribute('data-filter-drawer-source', '');
	const drawer = document.createElement('div');
	drawer.className = 'kirki-filter-drawer';
	drawer.dataset.ecomSettings = trigger.dataset.ecomSettings ?? trigger.dataset.filterDrawerSettings ?? '{}';
	const settings = getSettings(drawer);
	const authoredOverlay = source?.querySelector(OVERLAY_SELECTOR) || panel.querySelector(OVERLAY_SELECTOR);
	if (typeof settings.position === 'string') {
		settings.position = { x: settings.position };
		drawer.dataset.ecomSettings = JSON.stringify(settings);
	}
	drawer.setAttribute('role', 'dialog');
	drawer.setAttribute('aria-modal', 'true');
	drawer.setAttribute('aria-label', settings.title);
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
	if (authoredOverlay) delete drawer.dataset.overlay;
	const originalOverlayHidden = authoredOverlay?.hidden;
	let overlayPosition;
	if (overlay) {
		overlayPosition = document.createComment('filter drawer overlay');
		overlay.before(overlayPosition);
		panel.before(overlay);
	}

	let results;
	if (settings.apply === 'view-result' && !panel.querySelector(APPLY_SELECTOR)) {
		results = document.createElement('div');
		results.className = 'kirki-filter-drawer-footer';
		const button = document.createElement('button');
		button.type = 'button';
		button.setAttribute('kirki-ecom-action', 'filter-apply');
		const defaultState = document.createElement('span');
		defaultState.dataset.filterApplyState = 'default';
		defaultState.innerHTML = '<span>Show</span> <span kirki-ecom-meta="filter-result-count"></span> <span>results</span>';
		const disabledState = document.createElement('span');
		disabledState.dataset.filterApplyState = 'disabled';
		disabledState.textContent = 'Apply filter';
		button.append(defaultState, disabledState);
		results.append(button);
		panel.append(results);
	}

	const closeControl = findDesignedCloseControl(panel);
	const originalCloseControlHidden = closeControl?.hidden;
	let fallbackClose;
	if (!closeControl && settings.closeButton === true) {
		fallbackClose = document.createElement('button');
		fallbackClose.type = 'button';
		fallbackClose.className = 'kirki-filter-drawer-close';
		fallbackClose.setAttribute('data-ecom-close', 'true');
		fallbackClose.setAttribute('aria-label', settings.closeLabel);
		fallbackClose.textContent = '×';
		panel.prepend(fallbackClose);
	}
	const addedAttributes = [];
	if (closeControl) {
		const attributes = { 'data-ecom-close': 'true', 'aria-label': settings.closeLabel };
		if (!closeControl.matches('button, input')) {
			attributes.role = 'button';
			attributes.tabindex = '0';
		}
		Object.entries(attributes).forEach(([name, value]) => {
			if (closeControl.hasAttribute(name)) return;
			closeControl.setAttribute(name, value);
			addedAttributes.push(name);
		});
	}
	if (closeControl && settings.closeButton === false) closeControl.hidden = true;

	const background = [...document.body.children].filter((element) => !element.inert);
	const close = () => {
		document.removeEventListener('keydown', onKeyDown, true);
		overlay?.removeEventListener('click', onOverlayClick, true);
		if (closeControl) closeControl.hidden = originalCloseControlHidden;
		if (settings.apply === 'view-result') restoreDraft(panel);
		addedAttributes.forEach((name) => closeControl.removeAttribute(name));
		panel.removeAttribute('data-filter-drawer-content');
		results?.remove();
		fallbackClose?.remove();
		if (!sourceWasHidden) source?.removeAttribute('data-filter-drawer-source');
		if (overlayPosition) {
			overlayPosition.replaceWith(overlay);
			overlay.hidden = originalOverlayHidden;
		}
		originalPosition.replaceWith(panel);
		drawer.remove();
		syncDrawerWidth(drawer);
		background.forEach((element) => { element.inert = false; });
		trigger.setAttribute('aria-expanded', 'false');
		openDrawer = undefined;
		if (trigger.isConnected && isShown(trigger)) trigger.focus({ preventScroll: true });
		syncDrawerTriggers();
		syncApplyButtons();
		refreshSummaries();
	};

	drawer.addEventListener('click', (event) => {
		if (settings.closeButton !== false && closeControl?.contains(event.target)) {
			event.preventDefault();
			event.stopPropagation();
			close();
		} else if (settings.closeOnClickOutside && (event.target === drawer || overlay && overlay.contains(event.target))) {
			close();
		}
	}, true);
	const onOverlayClick = (event) => {
		if (!settings.closeOnClickOutside) return;
		event.preventDefault();
		event.stopPropagation();
		close();
	};
	overlay?.addEventListener('click', onOverlayClick, true);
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
		if (!control || !panel.contains(control) || control.matches('button, input') || settings.closeButton === false) return;
		if (event.key === 'Enter' || event.key === ' ') {
			event.preventDefault();
			control.click();
		}
	};

	document.body.append(drawer);
	background.forEach((element) => { element.inert = true; });
	showAsset(drawer);
	playEnterAnimation(drawer);
	trigger.setAttribute('aria-expanded', 'true');
	openDrawer = { drawer, trigger, inlinePanel, close };
	document.addEventListener('keydown', onKeyDown, true);
	(drawer.querySelector('[autofocus]') || drawer).focus({ preventScroll: true });
	syncApplyButtons();
	refreshSummaries();
};

document.addEventListener('click', (event) => {
	const trigger = event.target?.closest?.(DRAWER_TRIGGER_SELECTOR);
	if (!trigger || trigger.hasAttribute('disabled') || !isShown(trigger) || openDrawer) return;

	const drawer = findDrawer(trigger);
	if (!drawer) return;

	event.preventDefault();
	event.stopPropagation();
	openFilterDrawer(trigger, drawer);
}, true);
