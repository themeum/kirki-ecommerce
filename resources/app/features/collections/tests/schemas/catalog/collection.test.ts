import { describe, expect, it } from 'vitest';

import { CollectionSchema } from '@/features/collections/schemas/catalog/collection';

describe('CollectionSchema', () => {
  it.each(['https://example.test/collections/arden', null, undefined])(
    'accepts the page address %s',
    (url) => {
      const collection = { id: 1, title: 'Arden', slug: 'arden', url };

      expect(CollectionSchema.parse(collection).url).toBe(url);
    },
  );
});
