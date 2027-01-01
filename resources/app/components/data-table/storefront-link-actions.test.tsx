import { describe, expect, it, vi } from 'vitest';

import { getStorefrontLinkActions } from '@/components/data-table/storefront-link-actions';
import { copyToClipboard } from '@/utils';

vi.mock('@/utils', () => ({ copyToClipboard: vi.fn() }));

const url = 'https://example.test/brands/arden';

describe('getStorefrontLinkActions', () => {
  it('opens and copies the page address', () => {
    const open = vi.spyOn(window, 'open').mockReturnValue(null);
    const [view, copy] = getStorefrontLinkActions(url);

    view?.onClick?.();
    copy?.onClick?.();

    expect(view?.label).toBe('View page');
    expect(open).toHaveBeenCalledWith(url, '_blank');
    expect(copy?.label).toBe('Copy link');
    expect(copyToClipboard).toHaveBeenCalledWith(url);
  });

  it('gives no actions for an item without a page', () => {
    expect(getStorefrontLinkActions(null)).toEqual([]);
    expect(getStorefrontLinkActions(undefined)).toEqual([]);
  });
});
