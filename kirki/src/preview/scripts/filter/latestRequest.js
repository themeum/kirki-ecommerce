/** Only the latest request per collection / filter may update the page. */
const latestRequest = new Map();

/**
 * Starts a request for the key.
 *
 * @param {string|HTMLElement} key A collection id, or a filter wrapper.
 * @returns {Function} Returns true while no newer request for the key has started.
 */
export const isLatest = (key) => {
	const request = (latestRequest.get(key) || 0) + 1;
	latestRequest.set(key, request);
	return () => request === latestRequest.get(key);
};
