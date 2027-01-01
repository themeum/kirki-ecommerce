/** Folding a whole filter with its [data-filter-collapse] heading. */
import { syncLoadMore } from './options';

/**
 * Folds a filter: everything but its [data-filter-collapse] heading hides, and the heading's
 * icon turns to point right.
 *
 * @param {HTMLElement} wrapper
 * @param {HTMLElement} heading
 */
export const toggleCollapsed = (wrapper, heading) => {
	const collapse = !wrapper.hasAttribute('data-collapsed');
	wrapper.toggleAttribute('data-collapsed', collapse);
	heading.setAttribute('aria-expanded', collapse ? 'false' : 'true');

	const icon = heading.querySelector('svg');
	if (icon) icon.style.transform = collapse ? 'rotate(-90deg)' : '';

	[...wrapper.children].forEach((child) => {
		if (child !== heading) child.style.display = collapse ? 'none' : '';
	});
	if (!collapse) syncLoadMore(wrapper);
};
