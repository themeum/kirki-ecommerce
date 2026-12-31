import { describe, expect, it } from 'vitest';

import { BrandSchema } from '@/features/brands/schemas/catalog/brand';

describe('BrandSchema', () => {
  it.each(['https://example.test/brands/arden', null, undefined])(
    'accepts the page address %s',
    (url) => {
      const brand = { id: 1, name: 'Arden', slug: 'arden', url };

      expect(BrandSchema.parse(brand).url).toBe(url);
    },
  );
});
