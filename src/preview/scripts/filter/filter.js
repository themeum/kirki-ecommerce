import kirkiPreview from '../../kirki';

const {
	DATA_ATTRIBUTE_FOR_ELEMENT_ID,
	getHTMLElementByID,
	getOwnElementConfig,
	initPreviewScripts,
	handleCollectionApiCall,
	maybeInitiateCollectionPagination,
} = kirkiPreview;

/**
 * Ecommerce filter action on the frontend.
 *
 * - A filter is a collection (e.g. categories) whose config in window.kirkiCollections has
 *   `collectionFilter.collectionId`: the product collection it filters. Nested levels
 *   (subcategories) are collections inside it and belong to the same filter.
 * - Every filter option is a kirki-ecom-item label holding a kirki-ecom-meta title and the
 *   checkbox: a kirki-ecom-action of type "filter", rendered by
 *   Ecommerce/controller/Renderers/Actions/FilterAction.php as
 *   <input kirki-ecom-action="filter" type="checkbox" name="<collection type>" value="<item id>">.
 *
 * When an option changes, the checked values of every filter linked to the same product
 * collection are grouped by name, written to the URL (?filter[ecommerce_categories]=1,2)
 * and only that product collection is re-rendered. The filters themselves are left alone.
 */

const ACTION_SELECTOR = '[kirki-ecom-action="filter"]';
const URL_PARAM = 'filter';

// URL keys drop the 'kirki_' prefix: kirki_ecommerce_categories -> ecommerce_categories.
const toUrlKey = (collectionType) => collectionType.replace(/^kirki_/, '');

const getCollections = () => getOwnElementConfig('kirkiCollections') || {};

/**
 * Root elements of the filters linked to a product collection.
 *
 * @param {string} collectionId
 * @returns {HTMLElement[]}
 */
const getFilterElements = (collectionId) => {
	return Object.entries(getCollections())
		.filter(([, config]) => {
			const link = config?.collectionFilter;
			return link?.type === 'filter' && link.collectionId === collectionId;
		})
		.map(([filterId]) => getHTMLElementByID(filterId, false))
		.filter(Boolean);
};

/**
 * The product collection a filter option belongs to: the link of the nearest enclosing
 * filter root (nested levels have no link of their own).
 *
 * @param {HTMLElement} actionElement
 * @returns {string}
 */
const getLinkedCollectionId = (actionElement) => {
	const collections = getCollections();
	const idSelector = `[${DATA_ATTRIBUTE_FOR_ELEMENT_ID}]`;
	let element = actionElement.parentElement?.closest(idSelector);

	while (element) {
		const link = collections[element.getAttribute(DATA_ATTRIBUTE_FOR_ELEMENT_ID)]?.collectionFilter;
		if (link?.type === 'filter') {
			return link.collectionId;
		}

		element = element.parentElement?.closest(idSelector);
	}

	return '';
};

/**
 * @param {string} collectionId
 * @returns {object|null} e.g. { kirki_ecommerce_categories: ['1', '2'] }, null when nothing is checked.
 */
const getCheckedFilters = (collectionId) => {
	const filters = {};

	getFilterElements(collectionId).forEach((filterElement) => {
		filterElement.querySelectorAll(`input${ACTION_SELECTOR}:checked`).forEach((checkbox) => {
			if (!checkbox.name || !checkbox.value) return;

			filters[checkbox.name] = filters[checkbox.name] || [];
			if (!filters[checkbox.name].includes(checkbox.value)) {
				filters[checkbox.name].push(checkbox.value);
			}
		});
	});

	return Object.keys(filters).length ? filters : null;
};

/**
 * Replaces the filter params in the URL, without reloading the page.
 *
 * @param {object|null} filters
 */
const updateUrl = (filters) => {
	const url = new URL(window.location.href);

	[...url.searchParams.keys()]
		.filter((key) => key.startsWith(`${URL_PARAM}[`))
		.forEach((key) => url.searchParams.delete(key));

	// Results change, so the old page number no longer applies.
	url.searchParams.delete('page');

	Object.entries(filters || {}).forEach(([name, values]) => {
		url.searchParams.set(`${URL_PARAM}[${toUrlKey(name)}]`, values.join(','));
	});

	window.history.replaceState(window.history.state, '', url);
};

// Only the latest request per collection may update the page.
const latestRequest = {};

/**
 * Re-renders the product collection with its current externalFilters.
 *
 * @param {string} collectionId
 */
const reloadCollection = async (collectionId) => {
	const collectionConfig = getCollections()[collectionId];
	const collectionElement = getHTMLElementByID(collectionId, false);
	if (!collectionConfig || !collectionElement) return;

	const request = (latestRequest[collectionId] || 0) + 1;
	latestRequest[collectionId] = request;

	const html = await handleCollectionApiCall({ pageNo: 1, collectionId, collectionConfig, collectionElement });
	if (request !== latestRequest[collectionId] || !html || typeof html !== 'string') return;

	const div = document.createElement('div');
	div.innerHTML = html;

	// The response is the whole collection element (plus its styles); the first match is the collection.
	const newCollectionElement = div.querySelector(`[${DATA_ATTRIBUTE_FOR_ELEMENT_ID}="${collectionId}"]`);
	if (!newCollectionElement) return;

	getHTMLElementByID(collectionId, false)?.replaceWith(newCollectionElement);
	maybeInitiateCollectionPagination(collectionId);
	initPreviewScripts(newCollectionElement, window);
};

/**
 * @param {Event} event
 */
const handleFilterChange = (event) => {
	if (event.target?.type !== 'checkbox') return;

	const actionElement = event.target.closest(ACTION_SELECTOR);
	if (!actionElement) return;

	const collectionId = getLinkedCollectionId(actionElement);
	const collectionConfig = getCollections()[collectionId];
	if (!collectionConfig) return;

	const filters = getCheckedFilters(collectionId);
	collectionConfig.externalFilters = filters;

	updateUrl(filters);
	reloadCollection(collectionId);
};

const init = () => {
	const collections = getCollections();

	// Options are rendered checked from the URL; keep those filters for pagination.
	Object.values(collections).forEach((config) => {
		const link = config?.collectionFilter;
		if (link?.type === 'filter' && collections[link.collectionId]) {
			collections[link.collectionId].externalFilters = getCheckedFilters(link.collectionId);
		}
	});

	// Delegated, so nested and later-loaded options (infinite scroll) work too.
	document.addEventListener('change', handleFilterChange);
};

try {
	init();
} catch (error) {
	console.error(error);
}
