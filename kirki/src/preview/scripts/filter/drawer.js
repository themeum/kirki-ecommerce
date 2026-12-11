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

const getDrawerTemplate = (trigger, name) =>
	trigger.nextElementSibling?.content?.querySelector(`template[data-filter-drawer-${name}]`)?.content;

const INLINE_SELECTOR = '[kirki-ecom-wrapper="filters-section"]';
const DRAWER_SOURCE_SELECTOR = '[data-filter-drawer-source], [data-filter-drawer-content]';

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
	const targets = trigger.dataset.filterDrawerTargets;
	if (triggers.length === 1 || (targets !== '[]' && triggers.every((button) =>
		button.dataset.filterDrawerTargets === targets,
	))) {
		return findAvailablePanel(page);
	}
	return null;
};

const findDrawer = (trigger) => {
	const targetIds = JSON.parse(trigger.dataset.filterDrawerTargets);
	const targets = targetIds.map(findElement).filter(Boolean);
	const design = getDrawerTemplate(trigger, 'design');
	const panelId = design && targetIds.find((id) =>
		design.querySelector(`[data-kirki="${CSS.escape(id)}"]`),
	);
	// The storefront interaction targets the panel, its overlay, and their parent.
	const panel = panelId ? findElement(panelId) : targets.find((target) =>
		target.querySelector(WRAPPER_SELECTOR) && !targets.some((other) => other !== target && target.contains(other)),
	);
	if (panel) {
		const parent = panel.parentElement;
		// Hide the original overlay together with the panel when they share a dedicated frame.
		const source = targets.includes(parent) && !parent.contains(trigger) ? parent : panel;
		return { panel, source, design };
	}
	if (panelId) return { panelId, design };

	const page = trigger.closest('.kirki-page') || document;
	const section = trigger.closest('section') || page;
	const dedicatedPanels = [...section.querySelectorAll(PANEL_SELECTOR)].filter((candidate) =>
		!candidate.contains(trigger) &&
		!candidate.closest(`${INLINE_SELECTOR}, [data-filter-drawer-content]`),
	);
	if (dedicatedPanels.length === 1) {
		const [panel] = dedicatedPanels;
		return { panel, source: panel };
	}

	// Shop templates can omit the legacy drawer frame while keeping the inline filters.
	const inlinePanel = findInlinePanel(trigger);
	return inlinePanel ? { panel: inlinePanel } : null;
};

const isShown = (trigger) =>
	isDrawerViewportVisible(trigger.dataset.filterShowOn, window.innerWidth, window.kirkiViewports);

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
const addDesktopDrawerStyles = (drawer, design) => {
	const tabletStyles = design.querySelectorAll('style[data="kirki-element-styles-tablet"]');
	if (!tabletStyles.length) return;

	const sheet = new CSSStyleSheet();
	sheet.replaceSync([...tabletStyles].map((style) => style.textContent).join('\n'));
	const css = [...sheet.cssRules]
		.filter((rule) => rule instanceof CSSMediaRule)
		.flatMap((rule) => [...rule.cssRules])
		.filter((rule) => rule instanceof CSSStyleRule)
		.map((rule) => `:where(.kirki-filter-drawer[data-desktop]) :is(${rule.selectorText}) { ${rule.style.cssText} }`);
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
const CLOSE_SELECTOR = '[data-ecom-close]';
const OVERLAY_SELECTOR = ':scope > [kirki-ecom-meta="overlay"]';

const openFilterDrawer = (trigger, { panel, panelId, design, source }) => {
	const inlinePanel = findInlinePanel(trigger);
	source?.setAttribute('data-filter-drawer-source', '');
	const drawer = document.createElement('div');
	drawer.className = 'kirki-filter-drawer';
	drawer.dataset.ecomSettings = trigger.dataset.ecomSettings ?? trigger.dataset.filterDrawerSettings ?? '{}';
	const settings = getSettings(drawer);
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

	let originalPosition;
	if (!panel && design) {
		const content = design.cloneNode(true);
		panel = content.querySelector(`[data-kirki="${CSS.escape(panelId)}"]`);
		drawer.append(content);
	} else {
		originalPosition = document.createComment('filter drawer content');
		panel.before(originalPosition);
		drawer.append(panel);
	}
	panel.setAttribute('data-filter-drawer-content', '');
	if (design) addDesktopDrawerStyles(drawer, design);

	const overlayDesign = settings.overlayBackground && !originalPosition &&
		getDrawerTemplate(trigger, 'overlay-design');
	if (overlayDesign) drawer.prepend(overlayDesign.cloneNode(true));

	const overlay = settings.overlayBackground && (
		source?.querySelector(OVERLAY_SELECTOR) ||
		drawer.querySelector(OVERLAY_SELECTOR) ||
		panel.querySelector(OVERLAY_SELECTOR)
	);
	let overlayPosition;
	if (overlay) {
		if (originalPosition) {
			overlayPosition = document.createComment('filter drawer overlay');
			overlay.before(overlayPosition);
		}
		panel.before(overlay);
	}

	let results;
	if (settings.apply === 'view-result' && !panel.querySelector(APPLY_SELECTOR)) {
		const template = getDrawerTemplate(trigger, 'results');
		if (template?.querySelector(APPLY_SELECTOR)) {
			results = document.createElement('div');
			results.className = 'kirki-filter-drawer-footer';
			results.append(template.cloneNode(true));
			panel.append(results);
		}
	}

	const designedClose = trigger.dataset.filterDrawerCloseId &&
		panel.querySelector(`[data-kirki="${CSS.escape(trigger.dataset.filterDrawerCloseId)}"]`);
	const closeControl = designedClose || panel.querySelector('[data-filter-drawer-close], [data-ecom-close]');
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

	const background = [...document.body.children].filter((element) => !element.inert);
	const close = () => {
		document.removeEventListener('keydown', onKeyDown, true);
		if (originalPosition) {
			if (settings.apply === 'view-result') restoreDraft(panel);
			addedAttributes.forEach((name) => closeControl.removeAttribute(name));
			panel.removeAttribute('data-filter-drawer-content');
			results?.remove();
			overlayPosition?.replaceWith(overlay);
			originalPosition.replaceWith(panel);
		}
		drawer.remove();
		background.forEach((element) => { element.inert = false; });
		trigger.setAttribute('aria-expanded', 'false');
		openDrawer = undefined;
		if (trigger.isConnected && isShown(trigger)) trigger.focus({ preventScroll: true });
		syncDrawerTriggers();
		syncApplyButtons();
		refreshSummaries();
	};

	drawer.addEventListener('click', (event) => {
		if (settings.closeButton !== false && event.target.closest?.(CLOSE_SELECTOR)) {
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
		const control = event.target.closest?.(CLOSE_SELECTOR);
		if (!control || control.matches('button, input') || settings.closeButton === false) return;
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
