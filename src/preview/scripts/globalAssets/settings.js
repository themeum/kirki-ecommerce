/**
 * Reads a global asset's own settings: the custom settings of its kirki-ecom-wrapper, printed as
 * data-ecom-settings, e.g. {"dismiss":"after-3-seconds","closeOnClickOutside":true}.
 */
const SETTINGS_SELECTOR = '[data-ecom-settings]';
const WRAPPER_TYPE_SELECTOR = '[data-ecom-wrapper-type]';

/** Seconds per "dismiss" setting value. Values not listed here never close by themselves. */
const DISMISS_SECONDS = {
	'after-3-seconds': 3,
	'after-5-seconds': 5,
	'after-8-seconds': 8,
};

/**
 * @param {HTMLElement} container
 * @returns {object} The asset's wrapper settings, {} when it has none.
 */
export const getSettings = (container) => {
	const wrapper = container.querySelector(SETTINGS_SELECTOR);
	if (!wrapper) {
		return {};
	}

	try {
		return JSON.parse(wrapper.dataset.ecomSettings);
	} catch (error) {
		return {};
	}
};

/**
 * @param {HTMLElement} container
 * @returns {number|undefined} After how many seconds the asset closes by itself, undefined for never.
 */
export const getDismissSeconds = (container) => {
	const settings = getSettings(container);
	return DISMISS_SECONDS[settings.dismiss];
};

/**
 * @param {HTMLElement} container
 * @returns {boolean} True when a click outside the asset closes it.
 */
export const closesOnClickOutside = (container) => {
	const settings = getSettings(container);
	// Quick view wrappers name it closeOnOutsideClick.
	const closeOnClick = settings.closeOnClickOutside === true || settings.closeOnOutsideClick === true;
	return closeOnClick || settings.dismiss === 'on-click-outside';
};

/**
 * @param {HTMLElement} container
 * @returns {string} The asset's wrapper type ('top-right', 'center', ...), '' when it has none.
 */
export const getWrapperType = (container) => {
	const wrapper = container.querySelector(WRAPPER_TYPE_SELECTOR);
	return wrapper?.dataset.ecomWrapperType || '';
};
