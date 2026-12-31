import { describe, expect, it } from 'vitest';

import { getText, toOptions } from './store-link';

const options = [{ value: 12, label: 'Arden' }];

describe('store link block', () => {
  it('offers only items that have a page', () => {
    const items = [
      { id: 12, name: 'Arden', url: 'https://example.test/brands/arden' },
      { id: 13, name: 'Closed', url: null },
      { id: 14, title: 'Winter Sale', url: 'https://example.test/collections/winter-sale' },
    ];

    expect(toOptions(items)).toEqual([
      { value: 12, label: 'Arden' },
      { value: 14, label: 'Winter Sale' },
    ]);
  });

  it('shows the own label, else the current name', () => {
    expect(getText({ listing: 'brands', id: 12, label: '' }, options)).toBe('Arden');
    expect(getText({ listing: 'brands', id: 12, label: 'Lamps' }, options)).toBe('Lamps');
    expect(getText({ listing: 'brands', id: 12, label: '' }, null)).toBe('…');
  });

  it('tells when nothing is selected or the page is gone', () => {
    expect(getText({ listing: 'brands', id: 0, label: 'Lamps' }, options)).toBe(
      'Select a store page',
    );
    expect(getText({ listing: 'brands', id: 99, label: 'Lamps' }, options)).toBe(
      'This store page is not available',
    );
  });
});
