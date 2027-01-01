/**
 * A filter's option list (its kirki-ecom-items with a data-page): re-render after a change,
 * load more, infinite scroll and the load more button (POST /filters/render-batch).
 */
import { renderFilterOptions } from '../../../utils/filterApi';
import { LOAD_MORE_SELECTOR, WRAPPER_SELECTOR } from './constants';
import { getWrapperSelection } from './selection';
import { restoreCollapsed } from './accordion';
import { isLatest } from './latestRequest';

/**
 * The option list of a filter: its kirki-ecom-items with a data-page.
 *
 * @param {HTMLElement} wrapper
 * @returns {HTMLElement|null}
 */
export const getOptionList = (wrapper) => wrapper.querySelector('[kirki-ecom-items][data-page]');

/**
 * Request params of a filter's option list.
 *
 * @param {HTMLElement} wrapper
 * @param {HTMLElement} list
 */
const getRenderParams = (wrapper, list) => ({
	type: list.getAttribute('kirki-ecom-items'),
	key: wrapper.dataset.filterKey,
	assetId: list.dataset.assetId,
	assetVariantId: list.dataset.assetVariantId,
	selected: getWrapperSelection(wrapper),
	parentId: wrapper.dataset.parentId,
	settings: {
		accordion: wrapper.dataset.accordion !== 'false',
		limit: wrapper.dataset.limit,
		limitEnabled: true,
		overflow: wrapper.dataset.overflow,
	},
});

/**
 * Shows the load more button when the option list has another page and overflow is load_more.
 *
 * @param {HTMLElement} wrapper
 */
export const syncLoadMore = (wrapper) => {
	const button = wrapper.querySelector(LOAD_MORE_SELECTOR);
	const list = getOptionList(wrapper);
	if (!button || !list || wrapper.hasAttribute('data-collapsed')) return;

	const show = wrapper.dataset.overflow === 'load_more' && list.dataset.hasMore === 'true';
	button.style.display = show ? '' : 'none';
};

/**
 * Re-renders the pages of options already shown, so states match the picked values.
 *
 * @param {HTMLElement} wrapper
 */
export const rerenderOptions = async (wrapper) => {
	const list = getOptionList(wrapper);
	if (!list?.dataset.assetId) return;

	// Per wrapper: copies of a filter (sync.js) re-render together, each with its own request.
	const stillLatest = isLatest(wrapper);
	const params = getRenderParams(wrapper, list);
	const pages = Number(list.dataset.page) || 1;

	const results = await Promise.all(
		Array.from({ length: pages }, (_, index) => renderFilterOptions({ ...params, page: index + 1 })),
	);
	if (!stillLatest()) return;

	list.innerHTML = results.map((result) => result.html).join('');
	list.dataset.hasMore = results[results.length - 1].hasMore ? 'true' : 'false';
	restoreCollapsed(wrapper);
	syncLoadMore(wrapper);
};

/**
 * Appends the next page of options.
 *
 * @param {HTMLElement} wrapper
 */
export const loadNextPage = async (wrapper) => {
	const list = getOptionList(wrapper);
	if (!list || list.dataset.hasMore !== 'true' || list.dataset.loading === 'true') return;

	list.dataset.loading = 'true';
	const page = (Number(list.dataset.page) || 1) + 1;

	try {
		const result = await renderFilterOptions({ ...getRenderParams(wrapper, list), page });
		list.insertAdjacentHTML('beforeend', result.html);
		list.dataset.page = String(page);
		list.dataset.hasMore = result.hasMore ? 'true' : 'false';
		restoreCollapsed(wrapper);
		syncLoadMore(wrapper);
		observeLastOption(wrapper);
	} finally {
		list.dataset.loading = 'false';
	}
};

const scrollObserver =
	'IntersectionObserver' in window
		? new IntersectionObserver((entries) => {
				entries.forEach((entry) => {
					if (!entry.isIntersecting) return;
					scrollObserver.unobserve(entry.target);
					const wrapper = entry.target.closest(WRAPPER_SELECTOR);
					if (wrapper) loadNextPage(wrapper);
				});
		  })
		: null;

/**
 * Infinite scroll: loads the next page when the last option scrolls into view.
 *
 * @param {HTMLElement} wrapper
 */
export const observeLastOption = (wrapper) => {
	const list = getOptionList(wrapper);
	if (!scrollObserver || wrapper.dataset.overflow !== 'infinite_scroll' || list?.dataset.hasMore !== 'true') return;

	if (list.lastElementChild) scrollObserver.observe(list.lastElementChild);
};
