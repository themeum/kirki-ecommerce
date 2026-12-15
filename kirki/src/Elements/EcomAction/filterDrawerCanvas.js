import { findButtonPanel } from '../../preview/scripts/filter/findButtonPanel';
import {
	getDrawerViewport,
	isDrawerViewportVisible,
} from '../../preview/scripts/filter/filterDrawerViewport';

const { kirki } = window;

export const getDrawerCanvasState = (settings) =>
	(settings?.drawerVisibility ?? settings?.state) === 'show' ? 'show' : 'hide';

const canvasStyles = new Map();

export const mountDrawerCanvasStyles = (node, trigger) => {
	const doc = node.ownerDocument;
	const style = doc.createElement('style');
	style.dataset.kirkiDrawerTrigger = trigger.id;
	const authoredStyles = doc.getElementById('kirki-canvas-responsive-styles');
	let settings = trigger.properties.settings || {};
	let disposed = false;
	const render = (nextSettings = settings, activate = false) => {
		settings = nextSettings || {};
		const target = findButtonPanel(node, settings.drawerPanelId);
		let css = '';
		if (target) {
			const { panel, inlineContainer } = target;
			const elementSelector = (id) => `[data-kirki="${CSS.escape(id)}"]`;
			const selector = (id) => `:is(#kirki-responsive-devices, :root) ${elementSelector(id)}`;
			const panelSelector = selector(panel.dataset.kirki);
			const frame = inlineContainer !== panel ? inlineContainer : null;
			const frameSelector = frame && [...frame.children].every((child) => child === panel || child.hasAttribute('data-filter-drawer-overlay')) ? selector(frame.dataset.kirki) : null;
			const showOn = getDrawerViewport({ ...trigger.properties, settings }, kirki.getViewPortList());
			const hiddenDevices = [
				['md', Infinity],
				...Object.entries(kirki.getViewPortList() || {}).map(([id, viewport]) => [id, viewport.value]),
			].filter(([, width]) => !isDrawerViewportVisible(showOn, width, kirki.getViewPortList()));
			const visibility = hiddenDevices.map(([id]) => `:is(#kirki-responsive-devices, :root) [data-device-id="${id}"] ${elementSelector(frame?.dataset.kirki || panel.dataset.kirki)} { display: none !important; }`).join('\n');
			const targetSelector = frameSelector || panelSelector;
			if (getDrawerCanvasState(settings) === 'hide') {
				css = `${targetSelector} { display: none !important; }\n${visibility}`;
			} else {
				css = `${targetSelector} { display:block !important; visibility:visible !important; transform:none !important; translate:none !important; animation:none !important; transition:none !important; }\n${visibility}`;
			}
			// A standalone inline section stays in the authored page layout above its breakpoint.
			if (!frame && !panel.hasAttribute('data-filter-drawer-panel') && showOn !== 'md') {
				css += `\n:is(#kirki-responsive-devices, :root) ${elementSelector(panel.dataset.kirki)} { display: revert !important; }`;
			}
		}
		style.textContent = css;
		if (!disposed && (activate || style.isConnected)) doc.head.append(style);
	};
	const styles = canvasStyles.get(trigger.id) || new Set();
	styles.add(render);
	canvasStyles.set(trigger.id, styles);
	doc.head.append(style);
	const observer = authoredStyles && new doc.defaultView.MutationObserver(() => render());
	observer?.observe(authoredStyles, { childList: true, characterData: true, subtree: true });
	render();
	return () => {
		disposed = true;
		observer?.disconnect();
		style.remove();
		styles.delete(render);
		if (!styles.size) canvasStyles.delete(trigger.id);
	};
};

export const updateDrawerCanvasStyles = (trigger, settings) =>
	canvasStyles.get(trigger.id)?.forEach((render) => render(settings, true));
