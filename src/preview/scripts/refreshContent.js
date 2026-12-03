import kirkiPreview from '../kirki';

// Stores the latest refresh request for each target HTML element.
// This helps prevent older asynchronous requests from overwriting content returned by newer requests.
const pendingRefreshes = new WeakMap();

/**
 * Refreshes a rendered element using the caller's loader.
 *
 * @param {HTMLElement} target The container element whose content needs refreshing.
 * @param {object} options
 * @param {Function} options.load 	Decides whether to replace the entire target or only its inner HTML.
 * @param {boolean} [options.replaceElement] Replace the target itself instead of updating its inner HTML.
 * @param {boolean} [options.markBusy] Set aria-busy until the latest refresh settles.
 * @param {Function} [options.isCurrent] Check whether the caller still wants to apply the response.
* For example, a floating cart may remain in the DOM even after it is closed.
* Use this check to ignore the response if the cart was closed or reopened
* while the request was still loading.
 */
export const refreshContent = async (target, { load, replaceElement = false, markBusy = false, isCurrent }) => {
	// check whether this element already has a refresh request running.
	const previous = pendingRefreshes.get(target);
	// Preserve the previous busy state so a newer request doesn't accidentally lose an existing loading state.
	const request = { busy: markBusy || previous?.busy };
	// Stores the new request object against the target element.
	pendingRefreshes.set(target, request);

	if (markBusy) {
		target.setAttribute('aria-busy', 'true');
	}

	try {
		const content = await load();

		// Before updating the DOM, make sure this response is still valid:
		// 1. This request must still be the latest request for the target.
		// 2. The target must still be connected to the document.
		// 3. If isCurrent is provided, the caller must still consider this request current.
		if (pendingRefreshes.get(target) !== request || !target.isConnected || (isCurrent?.() === false)) {
			return;
		}

		if (replaceElement) {
			if (!content) return;
			target.replaceWith(content);
		} else {
			if (typeof content !== 'string' || !content.trim()) return;
			target.innerHTML = content;
		}

		// If the entire element was replaced, initialize the new element.
		// Otherwise, initialize the existing target containing the new HTML.
		kirkiPreview?.initPreviewScripts?.(replaceElement ? content : target);
	} catch (error) {
		console.error(error);
	} finally {
		if (pendingRefreshes.get(target) === request) {
			pendingRefreshes.delete(target);
			if (request.busy) {
				target.removeAttribute('aria-busy');
			}
		}
	}
};
