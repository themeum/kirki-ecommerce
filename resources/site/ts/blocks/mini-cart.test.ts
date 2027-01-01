import { describe, expect, it } from 'vitest';

import { allowInNavigation } from './mini-cart';

describe('mini cart block', () => {
  it('is added one time to the blocks that the navigation accepts', () => {
    const once = allowInNavigation({ allowedBlocks: ['core/search'] }, 'core/navigation');

    expect(once.allowedBlocks).toEqual(['core/search', 'kirki-ecommerce/mini-cart']);
    expect(allowInNavigation(once, 'core/navigation')).toBe(once);
  });

  it('does not change other blocks, or a navigation without a fixed list', () => {
    const buttons = { allowedBlocks: ['core/button'] };
    const open = {};

    expect(allowInNavigation(buttons, 'core/buttons')).toBe(buttons);
    expect(allowInNavigation(open, 'core/navigation')).toBe(open);
  });
});
