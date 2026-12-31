import { describe, expect, it } from 'vitest';

import { getText, getTexts, toOptions } from './listing-link';

const options = [{ value: 12, label: 'Arden' }];

describe('listing link blocks', () => {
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
    expect(getText('brands', { id: 12, label: '' }, options)).toBe('Arden');
    expect(getText('brands', { id: 12, label: 'Lamps' }, options)).toBe('Lamps');
    expect(getText('brands', { id: 12, label: '' }, null)).toBe('…');
  });

  it.each([
    ['categories', 'Category', 'Select a category', 'This category is not available'],
    ['brands', 'Brand', 'Select a brand', 'This brand is not available'],
    ['collections', 'Collection', 'Select a collection', 'This collection is not available'],
  ] as const)('names the type in the texts of %s', (listing, field, empty, missing) => {
    expect(getTexts(listing).field).toBe(field);
    expect(getText(listing, { id: 0, label: 'Lamps' }, options)).toBe(empty);
    expect(getText(listing, { id: 99, label: 'Lamps' }, options)).toBe(missing);
  });
});
