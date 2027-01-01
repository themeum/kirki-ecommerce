import { fetchItems } from '../utils/items';

export function pagination(
  apiUrl: string,
  itemsGrid: string,
  paginationContainer: string,
  headerClass: string,
) {
  const { __ } = window.wp.i18n;

  return {
    isLoading: false,
    itemsGrid,
    paginationContainer,
    headerClass,
    apiUrl,

    init() {
      // Intercept pagination clicks dynamically
      const paginationContainer = document.querySelector(`.${this.paginationContainer}`);
      if (paginationContainer) {
        paginationContainer.addEventListener('click', (e: Event) => {
          const target = e.target as HTMLElement;
          const link = target.closest('a.kecom-page-link')!;
          if (link) {
            e.preventDefault();
            const urlObj = new URL((link as HTMLAnchorElement).href);
            // Links that come from the API repeat its own parameters.
            ['format', 'listing', 'listing_slug'].forEach((name) =>
              urlObj.searchParams.delete(name),
            );

            // Update the browser URL with the current page path and the query parameters from the pagination link
            window.history.pushState({}, '', window.location.pathname + urlObj.search);
            void fetchItems(this, this.itemsGrid, this.paginationContainer, this.headerClass, true);
          }
        });
      }
    },
  };
}
