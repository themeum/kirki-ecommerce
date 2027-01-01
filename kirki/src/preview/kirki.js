/**
 * The only door from ecommerce preview scripts into Kirki. Never import Kirki's source
 * (builder/...): this module will ship outside the Kirki plugin. Kirki's kirki.min.js sets
 * window.kirkiPreview before this script runs (builder/src/preview/scripts/externalPreviewAccessVariables.js).
 *
 * @typedef {object} KirkiPreview
 * @property {string} DATA_ATTRIBUTE_FOR_ELEMENT_ID Attribute holding an element's id ('data-kirki').
 * @property {(name: string, context?: Window) => any} getOwnElementConfig
 *   A window-level config by key, e.g. 'kirkiCollections' ({ [collectionId]: config }). null when missing.
 * @property {(id: string, cache?: boolean) => HTMLElement|null} getHTMLElementByID
 *   Element by its Kirki id. Pass cache=false after the DOM was replaced.
 * @property {(parentWrapper: HTMLElement, context?: Window) => void} initPreviewScripts
 *   Runs Kirki's element scripts (sliders, interactions, ...) inside freshly inserted HTML.
 * @property {(args: {pageNo: number, collectionId: string, collectionConfig: object, collectionElement: HTMLElement, query?: string}) => Promise<string|undefined>} handleCollectionApiCall
 *   Renders a collection on the server. Resolves to its HTML (styles + the collection element).
 *   Sends collectionConfig.externalFilters as the external filters.
 * @property {(collectionId: string) => void} maybeInitiateCollectionPagination
 *   Re-binds a collection's pagination after it was re-rendered.
 */

/** @type {KirkiPreview} */
const kirkiPreview = window.kirkiPreview;

/** @returns {object|null} A slider element's settings, null when the id is not a slider. */
const getSliderConfig = (id) => kirkiPreview.getOwnElementConfig('kirkiSliders')?.[id] || null;

/**
 * @param {string} id Element id.
 * @returns {boolean}
 */
export const isSlider = (id) => Boolean(getSliderConfig(id));

/**
 * Starts a slider again after its HTML was replaced; Kirki removes the old instance. Does nothing for other elements.
 *
 * @param {string} id Element id.
 */
export const restartSlider = (id) => {
	const properties = getSliderConfig(id);
	if (properties) window.loadSliderUsingElementID?.({ id, properties, devMode: false });
};

export default kirkiPreview;
