import { getDrawerViewport, isDrawerVisibleOnCanvas } from './filterDrawerViewport.js';
import applyPreset from '../../../assets/prebuilts/filters/panel/elements/apply-button.json';
import { getParentElements } from '../utils';
import { resolveDrawerPanel } from '../../preview/scripts/filter/panel';

const { kirki } = window;
const canvasUpdates = new Map();
const elementStates = new WeakMap();

export const getDrawerCanvasState = (settings) =>
	(settings?.drawerVisibility ?? settings?.state) === 'show' ? 'show' : 'hide';

const findPanels = (element, matches, excluded = new Set(), visited = new Set()) => {
	if (!element?.id || excluded.has(element.id) || visited.has(element.id)) return [];
	visited.add(element.id);
	if (matches(element)) return [element];
	return (element.children || []).flatMap((id) =>
		findPanels(kirki.getCanvasElement(id), matches, excluded, visited),
	);
};

const isInlinePanel = (element) =>
	element.properties?.customAttributes?.['kirki-ecom-wrapper'] === 'filters-section';

export const ensureDrawerApplyButton = (panel) => {
	if (!panel || findPanels(panel, (element) =>
		element.name === 'kirki-ecom-action' && element.properties?.type === 'filter-apply',
	).length) return;

	const { blocks, root, styles } = applyPreset;
	const toTemplate = (id) => {
		const { name, title, customTitle, source, properties, styleIds, children } = blocks[id];
		return [name, {
			title: customTitle || title,
			source,
			properties: id === root
				? { ...properties, settings: { ...properties.settings, applyOn: '' } }
				: properties,
			styleVariant: styles[styleIds[0]]?.variant,
		}, children?.map(toTemplate)];
	};
	const elements = kirki.generateElementWithTemplate({}, panel.id, [toTemplate(root)]);
	const button = Object.values(elements).find((element) => element.parentId === panel.id);
	if (!button) return;

	kirki.addElements(elements);
	kirki.updateElement({ element: { ...panel, children: [...(panel.children || []), button.id] } });
};

const isOverlay = (element) =>
	element?.name === 'kirki-ecom-meta' && element.properties?.type === 'overlay';

const isDrawerFrame = (element) =>
	element?.properties?.customAttributes?.['data-filter-drawer-frame'] ||
	(element?.id && isInlinePanel(element) &&
		element.children?.some((id) => isOverlay(kirki.getCanvasElement(id))));

export const findDrawerPanel = (trigger, { includeInline = true } = {}) => {
	const panelId = trigger?.properties?.settings?.drawerPanelId;
	const linkedPanel = panelId && kirki.getCanvasElement(panelId);
	const ancestors = [...getParentElements(trigger)];
	const triggerBranch = new Set([trigger?.id, ...ancestors.map((element) => element.id)]);
	const matchers = {
		authored: (element) => element.properties?.customAttributes?.['data-filter-drawer-panel'],
		dedicated: (element) => element.properties?.type === 'filter-panel',
		inline: (element) => isInlinePanel(element) && !element.properties?.customAttributes?.['data-filter-drawer-frame'],
	};
	const sectionIndex = ancestors.findIndex((element) => (element.properties?.tag || element.name) === 'section');
	return resolveDrawerPanel({
		linkedPanel: linkedPanel?.id && !triggerBranch.has(linkedPanel.id) ? linkedPanel : null,
		scopes: ancestors.slice(sectionIndex, sectionIndex === -1 ? undefined : sectionIndex + 1),
		findCandidates: (scope, type) => findPanels(scope, (element) =>
			!triggerBranch.has(element.id) && matchers[type](element),
		),
		includeInline,
	});
};

export const getDrawerOverlayParentId = (trigger, panel) => {
	const parent = kirki.getCanvasElement(panel.parentId);
	return isDrawerFrame(parent) ? panel.parentId : panel.id;
};

// A panel can be shared by multiple triggers. Removing one trigger restores
// the most recently applied state from the triggers that still own it.
const applyCanvasState = (element, owner, state, activate) => {
	let owners = elementStates.get(element);
	if (!owners) {
		owners = new Map();
		elementStates.set(element, owners);
	}
	const previous = [...owners.values()].at(-1) || {};
	if (!state || activate) owners.delete(owner);
	if (state) owners.set(owner, state);

	const next = [...owners.values()].at(-1) || {};
	Object.keys(previous).forEach((attribute) => {
		if (!(attribute in next)) element.removeAttribute(attribute);
	});
	Object.entries(next).forEach(([attribute, value]) => element.setAttribute(attribute, value));
	if (!owners.size) elementStates.delete(element);
};

const loadCanvasStyles = (doc) => {
	if (doc.getElementById('kirki-filter-drawer-canvas-css')) return;
	const href = window.wp_kirki_ecommerce?.previewStyleUrl;
	if (!href) return;

	const link = doc.createElement('link');
	link.id = 'kirki-filter-drawer-canvas-css';
	link.rel = 'stylesheet';
	link.href = href;
	doc.head.append(link);
};

export const mountDrawerCanvas = (node, trigger) => {
	const doc = node.ownerDocument;
	loadCanvasStyles(doc);
	doc.documentElement.setAttribute('data-filter-drawer-canvas', '');
	const owner = {};
	let marked = new Set();
	let settings = trigger.properties.settings;

	const render = (nextSettings = settings, activate = false) => {
		settings = nextSettings;
		const current = kirki.getCanvasElement(trigger.id);
		const viewports = kirki.getViewPortList();
		const showOn = getDrawerViewport({ ...current?.properties, settings }, viewports);
		const shown = Boolean(current && current.visibility !== false &&
			isDrawerVisibleOnCanvas(node, showOn, viewports, kirki.getActiveViewportName()));
		node.setAttribute('data-filter-canvas-trigger', String(shown));

		const scope = node.closest('[data-device-id]') || doc;
		const locate = (id) => scope.querySelector(`[data-kirki="${CSS.escape(id)}"]`);
		const panel = shown && findDrawerPanel({ ...current, properties: { ...current.properties, settings } });
		const panelNode = panel && locate(panel.id);
		const next = new Set();
		const mark = (element, state) => {
			if (!element) return;
			next.add(element);
			applyCanvasState(element, owner, state, activate);
		};

		if (panelNode) {
			const frame = panelNode.parentElement?.matches('[data-filter-drawer-frame]') ? panelNode.parentElement : null;
			const open = getDrawerCanvasState(settings);
			mark(panelNode, {
				'data-filter-canvas-panel': open,
				'data-filter-canvas-side': settings?.position?.x === 'right' ? 'right' : 'left',
				'data-filter-canvas-apply': String(settings?.apply === 'view-result'),
				'data-filter-canvas-close': String(settings?.closeButton !== false),
				'data-filter-canvas-overlay': String(settings?.overlayBackground !== false),
			});
			mark(frame, {
				'data-filter-canvas-frame': open,
				'data-filter-canvas-overlay': String(settings?.overlayBackground !== false),
			});

			const section = panelNode.closest('section');
			section?.querySelectorAll('[kirki-ecom-wrapper="filters-section"]:not([data-filter-drawer-frame])').forEach((inline) => {
				if (inline.closest('section') === section && !inline.contains(node) && !inline.contains(panelNode)) {
					mark(inline, { 'data-filter-canvas-inline-hidden': '' });
				}
			});
		}
		marked.forEach((element) => {
			if (!next.has(element)) applyCanvasState(element, owner);
		});
		marked = next;
	};

	const updates = canvasUpdates.get(trigger.id) || new Set();
	updates.add(render);
	canvasUpdates.set(trigger.id, updates);
	render();
	const observer = new doc.defaultView.MutationObserver(() => render());
	observer.observe(node.closest('[data-device-id]') || doc.body, { childList: true, subtree: true });
	return () => {
		observer.disconnect();
		marked.forEach((element) => applyCanvasState(element, owner));
		updates.delete(render);
		if (!updates.size) canvasUpdates.delete(trigger.id);
	};
};

export const updateDrawerCanvas = (trigger, settings) => {
	canvasUpdates.get(trigger.id)?.forEach((render) => render(settings, true));
};
