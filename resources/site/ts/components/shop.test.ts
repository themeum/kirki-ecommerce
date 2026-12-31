import { beforeEach, describe, expect, it, vi } from 'vitest';

import { pagination } from './pagination';
import { shop } from './shop';

const { apiRequest } = vi.hoisted(() => ({ apiRequest: vi.fn() }));

vi.mock('../api/client', () => ({ apiRequest }));
vi.mock('../services/toast/runtime', () => ({ toastManager: { error: vi.fn() } }));

const pushState = vi.fn();

function openPage(search: string) {
  Object.assign(window, {
    location: { pathname: '/brands/arden', search },
    history: { pushState },
  });
}

describe('shop list requests', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    apiRequest.mockResolvedValue({ success: true, data: {} });
    vi.stubGlobal('document', { querySelector: () => null });
  });

  it('keeps the request of the Shop page unchanged', () => {
    openPage('?sort_by=low_to_high');

    shop().search();

    expect(apiRequest).toHaveBeenCalledWith('/shop/products?format=html&sort_by=low_to_high');
  });

  it('names the listing on a category, brand or collection page', () => {
    openPage('');
    const page = shop('brands', 'arden & co');
    page.searchQuery = 'jacket';

    page.search();

    expect(apiRequest).toHaveBeenCalledWith(
      '/shop/products?listing=brands&listing_slug=arden+%26+co&format=html&',
    );
    expect(pushState).toHaveBeenCalledWith({}, '', '/brands/arden?search=jacket');
  });

  it('keeps the API parameters of a page link out of the address', () => {
    openPage('');
    let click: (event: unknown) => void = vi.fn();
    vi.stubGlobal('document', {
      querySelector: () => ({
        addEventListener: (_name: string, handler: typeof click) => (click = handler),
      }),
    });
    pagination('/shop/products?listing=brands&listing_slug=arden', 'grid', 'pages', 'top').init();
    const href =
      'https://example.test/wp-json/shop/products?listing=brands&listing_slug=arden&format=html&search=lamp&current_page=2';

    click({ target: { closest: () => ({ href }) }, preventDefault: vi.fn() });

    expect(pushState).toHaveBeenCalledWith({}, '', '/brands/arden?search=lamp&current_page=2');
  });
});
