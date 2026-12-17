import { getDrawerViewport, isDrawerViewportVisible, isDrawerVisibleOnCanvas } from './filterDrawerViewport.js';
import applyPreset from '../../../assets/prebuilts/filters/panel/elements/apply-button.json';
import { getParentElements } from '../utils';
import { resolveDrawerPanel } from '../../preview/scripts/filter/panel';

const { kirki } = window;
const canvasStyles = new Map();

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

const getOverlayChildren = (element) => (element?.children || [])
	.map((id) => kirki.getCanvasElement(id))
	.filter(isOverlay);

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
		frame: (element) => !isOverlay(element) &&
			kirki.getCanvasElement(element.parentId)?.properties?.customAttributes?.['data-filter-drawer-frame'],
		inline: (element) => isInlinePanel(element) && !element.properties?.customAttributes?.['data-filter-drawer-frame'],
	};
	const sectionIndex = ancestors.findIndex((element) => (element.properties?.tag || element.name) === 'section');
	return resolveDrawerPanel({
		linkedPanel: linkedPanel?.id && !triggerBranch.has(linkedPanel.id) ? linkedPanel : null,
		scopes: ancestors.slice(sectionIndex),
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

const getDesktopDrawerDesign = (styleSheet, frameSelector) => {
	const tabletWidth = kirki.getViewPortList()?.tablet?.value;
	if (tabletWidth == null) return '';
	const condition = `(max-width: ${tabletWidth}px)`;
	const tabletRules = [...(styleSheet?.cssRules || [])].find((rule) =>
		(rule.containerName === 'kirki-device-canvas' && rule.containerQuery === condition) ||
		rule.conditionText === `kirki-device-canvas ${condition}` ||
		rule.conditionText === `only screen and ${condition}`,
	);
	return [...(tabletRules?.cssRules || [])]
		.filter((rule) => rule.selectorText)
		.map((rule) =>
			`[data-device-id="md"] :where(${frameSelector}, ${frameSelector} *):is(${rule.selectorText}) { ${rule.style.cssText} }`,
		).join('\n');
};

const getDesktopInlineStyles = (trigger, settings, panel, elementSelector) => {
	if (getDrawerViewport({ ...trigger.properties, settings }, kirki.getViewPortList()) !== 'md') return '';

	const excluded = new Set([trigger.id, panel?.id]);
	const ancestors = new Set();
	for (const scope of getParentElements(trigger)) {
		ancestors.add(scope.id);
		const sections = findPanels(scope, (element) =>
			isInlinePanel(element) && !ancestors.has(element.id), excluded,
		);
		if (sections.length > 1) break;
		if (sections.length === 1) {
			const button = elementSelector(trigger.id);
			const drawer = panel ? `, ${elementSelector(panel.id)}` : '';
			const sidebar = elementSelector(sections[0].id);
			return `
				[data-device-id="md"]:has(${button}) ${sidebar}:not(:has(${button}${drawer})) {
					display: none !important;
				}
			`;
		}
	}
	return '';
};

const getDrawerCanvasStyles = (trigger, settings, styleSheet) => {
	const panel = findDrawerPanel({ ...trigger, properties: { ...trigger.properties, settings } });
	const elementSelector = (id) => `[data-kirki=${CSS.escape(id)}]`;
	const overlayParentId = panel && getDrawerOverlayParentId(trigger, panel);
	const inlineStyles = getDesktopInlineStyles(trigger, settings, panel, elementSelector);
	if (!panel) return inlineStyles;

	const selector = (id) =>
		`:is(#kirki-responsive-devices, :root) ${elementSelector(id)}`;
	const panelSelector = selector(panel.id);
	const actionStyles = `
		${settings?.apply !== 'view-result' ? `${panelSelector} [data-filter-apply-button] { display: none !important; }` : ''}
		${settings?.closeButton === false ? `${panelSelector} [data-ecom-close] { display: none !important; }` : ''}
	`;
	const frame = overlayParentId !== panel.id && kirki.getCanvasElement(overlayParentId);
	const showOn = getDrawerViewport({ ...trigger.properties, settings }, kirki.getViewPortList());
	const visibilityRules = [
		['md', Infinity],
		...Object.entries(kirki.getViewPortList() || {}).map(([id, viewport]) => [id, viewport.value]),
	].filter(([id], index, all) => all.findIndex(([candidate]) => candidate === id) === index)
		.filter(([, width]) => !isDrawerViewportVisible(showOn, width, kirki.getViewPortList()))
		.map(([id]) => `:is(#kirki-responsive-devices, :root) [data-device-id="${id}"] ${elementSelector(frame?.id || panel.id)} { display: none !important; }`)
		.join('\n');
	const overlays = [
		...getOverlayChildren(panel),
		...(frame ? getOverlayChildren(frame) : []),
	];
	const hiddenOverlays = settings?.overlayBackground === false
		? overlays.map((overlay) => `${selector(overlay.id)} { display: none !important; }`).join('\n')
		: '';
	const frameSelector = frame?.children?.every((id) =>
		id === panel.id ||
		kirki.getCanvasElement(id)?.properties?.customAttributes?.['data-filter-drawer-overlay'],
	) ? selector(frame.id) : null;

	if (getDrawerCanvasState(settings) === 'hide') {
		return `${inlineStyles}\n${frameSelector || panelSelector} { display: none !important; }\n${hiddenOverlays}\n${visibilityRules}`;
	}

	// The authored drawer and its frame can start offscreen for storefront interactions.
	const visible = `
		display: block !important;
		visibility: visible !important;
		transform: none !important;
		translate: none !important;
		animation: none !important;
		transition: none !important;
	`;
	if (!frameSelector) return `${inlineStyles}\n${panelSelector} { ${visible} }\n${hiddenOverlays}\n${visibilityRules}\n${actionStyles}`;

	// The legacy frame has no drawer positioning at desktop widths.
	const right = settings?.position?.x === 'right';
	const frameElement = elementSelector(frame.id);
	return `
		${inlineStyles}
		${hiddenOverlays}
		${actionStyles}
		${getDesktopDrawerDesign(styleSheet, frameElement)}
		[data-device-id="md"] ${elementSelector(frame.parentId)}:has(> ${frameElement}) {
			position: relative;
		}
		${frameSelector} {
			${visible}
			position: absolute !important;
			inset: 0 !important;
			width: auto !important;
			height: auto !important;
			z-index: 10 !important;
			pointer-events: none !important;
		}
		${frameSelector} > ${elementSelector(panel.id)} {
			${visible}
			position: absolute !important;
			inset: 0 ${right ? '0 auto auto' : 'auto auto 0'} !important;
			max-width: 100%;
			pointer-events: auto !important;
			z-index: 1 !important;
		}
		${frameSelector} > [data-filter-drawer-overlay] {
			${settings?.overlayBackground === false ? 'display: none !important;' : visible}
			position: absolute !important;
			inset: 0 !important;
			width: auto !important;
			height: auto !important;
		}
		${visibilityRules}
	`;
};

export const mountDrawerCanvasStyles = (node, trigger) => {
	const doc = node.ownerDocument;
	if (!doc.getElementById('kirki-filter-drawer-canvas-defaults')) {
		const defaults = doc.createElement('style');
		defaults.id = 'kirki-filter-drawer-canvas-defaults';
		defaults.textContent = ':where([data-filter-drawer-frame], [data-filter-drawer-panel]) { display: none !important; }';
		doc.head.append(defaults);
	}
	const style = doc.createElement('style');
	style.dataset.kirkiDrawerTrigger = trigger.id;
	const authoredStyles = doc.getElementById('kirki-canvas-responsive-styles');
	let settings = trigger.properties.settings;
	const render = (nextSettings = settings, activate = false) => {
		settings = nextSettings;
		const currentTrigger = kirki.getCanvasElement(trigger.id);
		if (!currentTrigger || currentTrigger.visibility === false) {
			style.textContent = '';
			return;
		}
		const viewports = kirki.getViewPortList();
		const showOn = getDrawerViewport({ ...currentTrigger.properties, settings }, viewports);
		const shown = isDrawerVisibleOnCanvas(node, showOn, viewports, kirki.getActiveViewportName());
		node.style.setProperty('display', shown ? 'inline-flex' : 'none', 'important');
		style.textContent = shown ? getDrawerCanvasStyles(currentTrigger, settings, authoredStyles?.sheet) : '';
		if (activate) doc.head.append(style);
	};
	const styles = canvasStyles.get(trigger.id) || new Set();
	styles.add(render);
	canvasStyles.set(trigger.id, styles);
	doc.head.append(style);
	render();
	const observer = authoredStyles && new doc.defaultView.MutationObserver(() => render());
	observer?.observe(authoredStyles, { childList: true, characterData: true, subtree: true });
	return () => {
		observer?.disconnect();
		style.remove();
		styles.delete(render);
		if (!styles.size) canvasStyles.delete(trigger.id);
	};
};

export const updateDrawerCanvasStyles = (trigger, settings) => {
	canvasStyles.get(trigger.id)?.forEach((render) => render(settings, true));
};
