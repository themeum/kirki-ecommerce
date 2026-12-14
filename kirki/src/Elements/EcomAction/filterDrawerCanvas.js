import { getDrawerViewport, isDrawerViewportVisible } from './filterDrawerViewport.js';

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

const isOverlay = (element) =>
	element?.name === 'kirki-ecom-meta' && element.properties?.type === 'overlay';

const getOverlayChildren = (element) => (element?.children || [])
	.map((id) => kirki.getCanvasElement(id))
	.filter(isOverlay);

const isDrawerFrame = (element) =>
	element?.properties?.customAttributes?.['data-filter-drawer-frame'] ||
	(element?.id && isInlinePanel(element) &&
		element.children?.some((id) => isOverlay(kirki.getCanvasElement(id))));

function* getParentElements(element) {
	const visited = new Set();
	let parent = kirki.getCanvasElement(element?.parentId);
	while (parent?.id && !visited.has(parent.id)) {
		visited.add(parent.id);
		yield parent;
		parent = kirki.getCanvasElement(parent.parentId);
	}
}

export const findDrawerPanel = (trigger, { includeInline = true } = {}) => {
	const panelId = trigger?.properties?.settings?.drawerPanelId;
	const linkedPanel = panelId && kirki.getCanvasElement(panelId);
	if (linkedPanel?.id && linkedPanel.id !== trigger.id) return linkedPanel;

	// Find the same dedicated or inline panel as the storefront, within the nearest shared ancestor.
	let inlinePanel = null;
	for (const scope of getParentElements(trigger)) {
		const authored = findPanels(scope, (element) =>
			element.properties?.customAttributes?.['data-filter-drawer-panel'],
		);
		if (authored.length === 1) return authored[0];

		const dedicated = findPanels(
			scope,
			(element) => element.properties?.type === 'filter-panel',
		);
		if (dedicated.length === 1) return dedicated[0];
		const frames = findPanels(scope, isDrawerFrame);
		if (frames.length === 1) {
			const panels = (frames[0].children || []).map((id) => kirki.getCanvasElement(id))
				.filter((element) => element?.children?.length && !isOverlay(element));
			if (panels.length === 1) return panels[0];
		}
		if (includeInline && !inlinePanel) {
			const inline = findPanels(scope, isInlinePanel);
			if (inline.length === 1) [inlinePanel] = inline;
		}
	}
	return inlinePanel;
};

export const getDrawerOverlayParentId = (trigger, panel) => {
	const parent = kirki.getCanvasElement(panel.parentId);
	return isDrawerFrame(parent) ? panel.parentId : panel.id;
};

const getDesktopDrawerDesign = (styleSheet, frameSelector) => {
	const tabletWidth = kirki.getViewPortList()?.tablet?.value ?? 991;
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
	const panel = findDrawerPanel(trigger, { includeInline: false });
	const elementSelector = (id) => `[data-kirki=${CSS.escape(id)}]`;
	const overlayParentId = panel && getDrawerOverlayParentId(trigger, panel);
	const inlineStyles = getDesktopInlineStyles(trigger, settings, panel, elementSelector);
	if (!panel) return inlineStyles;

	const selector = (id) =>
		`:is(#kirki-responsive-devices, :root) ${elementSelector(id)}`;
	const panelSelector = selector(panel.id);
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
	if (!frameSelector) return `${inlineStyles}\n${panelSelector} { ${visible} }\n${hiddenOverlays}\n${visibilityRules}`;

	// The legacy frame has no drawer positioning at desktop widths.
	const right = (settings?.position?.x ?? settings?.position) === 'right';
	const frameElement = elementSelector(frame.id);
	return `
		${inlineStyles}
		${hiddenOverlays}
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
	const style = doc.createElement('style');
	style.dataset.kirkiDrawerTrigger = trigger.id;
	const authoredStyles = doc.getElementById('kirki-canvas-responsive-styles');
	let settings = trigger.properties.settings;
	const render = (nextSettings = settings, activate = false) => {
		settings = nextSettings;
		style.textContent = getDrawerCanvasStyles(trigger, settings, authoredStyles?.sheet);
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
