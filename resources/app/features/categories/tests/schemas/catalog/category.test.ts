import { describe, expect, it } from 'vitest';

import { CategorySchema } from '@/features/categories/schemas/catalog/category';

describe('CategorySchema', () => {
  it.each(['https://example.test/categories/arden', null, undefined])(
    'accepts the page address %s',
    (url) => {
      const category = { id: 1, name: 'Arden', slug: 'arden', url };

      expect(CategorySchema.parse(category).url).toBe(url);
    },
  );
});
