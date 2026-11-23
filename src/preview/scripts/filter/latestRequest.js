/** Only the latest request per collection / filter may update the page. */
const latestRequest = {};

/**
 * Starts a request for the key.
 *
 * @param {string} key A collection id, or 'filter:<key>'.
 * @returns {Function} Returns true while no newer request for the key has started.
 */
export const isLatest = (key) => {
	const request = (latestRequest[key] || 0) + 1;
	latestRequest[key] = request;
	return () => request === latestRequest[key];
};
