import { APPLY_SELECTOR, DRAWER_TRIGGER_SELECTOR, PANEL_SELECTOR, WRAPPER_SELECTOR } from './constants';
import { isDrawerViewportVisible } from '../../../Elements/EcomAction/CustomSettings/filterDrawerViewport';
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

const findDrawer = (trigger) => {
	const targetIds = JSON.parse(trigger.dataset.filterDrawerTargets);
	const targets = targetIds.map(findElement).filter(Boolean);
	// The storefront interaction targets the panel, its overlay, and their parent.
	const panel = targets.find((target) =>
		target.querySelector(WRAPPER_SELECTOR) && !targets.some((other) => other !== target && target.contains(other)),
	);
	if (panel) {
		const parent = panel.parentElement;
		// Hide the original overlay together with the panel when they share a dedicated frame.
		const source = targets.includes(parent) && !parent.contains(trigger) ? parent : panel;
		return { panel, source };
	}

	const page = trigger.closest('.kirki-page') || document;
	const section = trigger.closest('section') || page;
	const findAvailablePanel = (root, selector) => {
		const panels = [...root.querySelectorAll(selector)].filter((candidate) =>
			!candidate.contains(trigger) && !candidate.hasAttribute('data-filter-drawer-content'),
		);
		return panels.length === 1 ? panels[0] : null;
	};
	const dedicatedPanel = findAvailablePanel(section, PANEL_SELECTOR);
	if (dedicatedPanel) return { panel: dedicatedPanel, source: dedicatedPanel };

	const design = getDrawerTemplate(trigger, 'design');
	if (design) {
		const panelId = targetIds.find((id) =>
			design.querySelector(`[data-kirki="${CSS.escape(id)}"]`),
		);
		if (panelId) return { panelId, design };
	}

	// Shop templates can omit the legacy drawer frame while keeping the inline filters.
	// Borrow that section while open and let its own breakpoint styles control it after close.
	const inlineSelector = '[kirki-ecom-wrapper="filters-section"]';
	const inlinePanel = findAvailablePanel(section, inlineSelector) || findAvailablePanel(page, inlineSelector);
	return inlinePanel ? { panel: inlinePanel } : null;
};

const isShown = (trigger) =>
	isDrawerViewportVisible(trigger.dataset.filterShowOn, window.innerWidth, window.kirkiViewports);

let openDrawer;

export const syncDrawerTriggers = () => {
	document.querySelectorAll(DRAWER_TRIGGER_SELECTOR).forEach((trigger) => {
		trigger.dataset.filterTriggerVisible = String(isShown(trigger));
	});
	if (openDrawer && (!openDrawer.trigger.isConnected || !isShown(openDrawer.trigger))) {
		openDrawer.dialog.close();
	}
};

export const initDrawerTriggers = () => {
	document.querySelectorAll(DRAWER_TRIGGER_SELECTOR).forEach((trigger) => {
		if (openDrawer?.trigger === trigger) return;
		findDrawer(trigger)?.source?.setAttribute('data-filter-drawer-source', '');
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

const CLOSE_SELECTOR = '[data-ecom-close]';
const OVERLAY_SELECTOR = ':scope > [kirki-ecom-meta="overlay"]';

const openFilterDrawer = (trigger, { panel, panelId, design, source }) => {
	source?.setAttribute('data-filter-drawer-source', '');
	const settings = JSON.parse(trigger.dataset.filterDrawerSettings);
	const dialog = document.createElement('dialog');
	dialog.className = 'kirki-filter-drawer';
	dialog.setAttribute('aria-label', settings.title);
	dialog.dataset.filterDrawerScope = settings.apply;
	dialog.dataset.position = settings.position;
	dialog.toggleAttribute('data-overlay', settings.overlayBackground === true);
	if (settings.closeButton === false) dialog.dataset.closeButton = 'false';

	let originalPosition;
	if (design) {
		const content = design.cloneNode(true);
		panel = content.querySelector(`[data-kirki="${CSS.escape(panelId)}"]`);
		dialog.append(content);
	} else {
		originalPosition = document.createComment('filter drawer content');
		panel.before(originalPosition);
		dialog.append(panel);
	}
	panel.setAttribute('data-filter-drawer-content', '');

	const overlay = settings.overlayBackground && panel.querySelector(OVERLAY_SELECTOR);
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

	dialog.addEventListener('click', (event) => {
		if (settings.closeButton !== false && event.target.closest?.(CLOSE_SELECTOR)) {
			event.preventDefault();
			event.stopPropagation();
			dialog.close();
		} else if (settings.closeOnClickOutside && (event.target === dialog || overlay && overlay.contains(event.target))) {
			dialog.close();
		}
	}, true);
	dialog.addEventListener('keydown', (event) => {
		const control = event.target.closest?.(CLOSE_SELECTOR);
		if (!control || control.matches('button, input') || settings.closeButton === false) return;
		if (event.key === 'Enter' || event.key === ' ') {
			event.preventDefault();
			control.click();
		}
	});

	dialog.addEventListener('close', () => {
		if (originalPosition) {
			if (settings.apply === 'view-result') restoreDraft(panel);
			addedAttributes.forEach((name) => closeControl.removeAttribute(name));
			panel.removeAttribute('data-filter-drawer-content');
			results?.remove();
			overlayPosition?.replaceWith(overlay);
			originalPosition.replaceWith(panel);
		}
		dialog.remove();
		trigger.setAttribute('aria-expanded', 'false');
		openDrawer = undefined;
		syncApplyButtons();
		refreshSummaries();
	}, { once: true });

	document.body.append(dialog);
	dialog.showModal();
	trigger.setAttribute('aria-expanded', 'true');
	openDrawer = { dialog, trigger };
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
