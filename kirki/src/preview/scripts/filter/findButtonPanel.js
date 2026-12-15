import { PANEL_SELECTOR } from './constants';

const INLINE_SELECTOR = '[kirki-ecom-wrapper="filters-section"]';
const FRAME_SELECTOR = `[data-filter-drawer-frame], ${INLINE_SELECTOR}`;
const OVERLAY_SELECTOR = ':scope > [kirki-ecom-meta="overlay"]';

const getPanelElements = (panel, trigger) => {
	const parent = panel.parentElement;
	const frame = parent?.matches(FRAME_SELECTOR) && !parent.contains(trigger) ? parent : null;
	const overlay = panel.querySelector(OVERLAY_SELECTOR) || frame?.querySelector(OVERLAY_SELECTOR);
	return { panel, inlineContainer: frame || panel, overlay };
};

const SECTION_SELECTOR = 'section, [data-kirki_name="section"]';

export const findButtonPanel = (trigger, linkedId = trigger.dataset.filterDrawerPanelId) => {
	const owner = trigger.closest('[kirki-ecom-global-asset]');
	const candidates = (root, selector) => [...root.querySelectorAll(selector)].filter((element) =>
		element !== trigger && !element.contains(trigger) && element.closest('[kirki-ecom-global-asset]') === owner,
	);
	if (linkedId) {
		const [linked] = candidates(owner || trigger.closest('[data-device-id]') || trigger.ownerDocument, `[data-kirki="${CSS.escape(linkedId)}"]`);
		return linked ? getPanelElements(linked, trigger) : null;
	}

	const section = trigger.closest(SECTION_SELECTOR);
	if (!section) return null;
	for (const selector of [`[data-filter-drawer-panel], ${PANEL_SELECTOR}`, INLINE_SELECTOR]) {
		const panels = candidates(section, selector).filter((element) => element.closest(SECTION_SELECTOR) === section);
		if (panels.length === 1) return getPanelElements(panels[0], trigger);
		if (panels.length > 1) break;
	}
	return null;
};
