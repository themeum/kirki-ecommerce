import { describe, expect, it } from 'vitest';

import { ProductsSettingsFormSchema } from '@/features/settings/products/schemas/forms/products-settings-form';

describe('ProductsSettingsFormSchema', () => {
  const base = {
    weight_unit: 'kg',
    dimension_unit: 'm',
    shop_page: null,
    is_enabled_reviews: false,
    review_permission: 'verified_buyers' as const,
    is_review_before_publishing: true,
    low_stock_threshold: null,
  };

  it('produces the exact payload for a fully filled form', () => {
    const result = ProductsSettingsFormSchema.parse({
      ...base,
      shop_page: '42',
      low_stock_threshold: '5',
    });
    expect(result.shop_page).toBe(42);
    expect(result.low_stock_threshold).toBe(5);
  });

  it('coerces an empty-string low_stock_threshold to null', () => {
    const result = ProductsSettingsFormSchema.parse({ ...base, low_stock_threshold: '' });
    expect(result.low_stock_threshold).toBeNull();
  });

  it('coerces an empty-string shop_page to null', () => {
    const result = ProductsSettingsFormSchema.parse({ ...base, shop_page: '' });
    expect(result.shop_page).toBeNull();
  });

  it('defaults reviews to off, verified buyers and manual moderation', () => {
    const result = ProductsSettingsFormSchema.parse({});
    expect(result.is_enabled_reviews).toBe(false);
    expect(result.review_permission).toBe('verified_buyers');
    expect(result.review_moderation).toBe('manual');
  });

  it('sends review_moderation auto when review before publishing is off', () => {
    const result = ProductsSettingsFormSchema.parse({
      ...base,
      is_review_before_publishing: false,
    });
    expect(result.review_moderation).toBe('auto');
    expect(result).not.toHaveProperty('is_review_before_publishing');
  });

  it('sends the chosen review permission and no star ratings key', () => {
    const result = ProductsSettingsFormSchema.parse({ ...base, review_permission: 'logged_in' });
    expect(result.review_permission).toBe('logged_in');
    expect(result).not.toHaveProperty('is_enabled_star_ratings');
  });

  it('refuses an unknown review permission', () => {
    expect(
      ProductsSettingsFormSchema.safeParse({ ...base, review_permission: 'anyone' }).success,
    ).toBe(false);
  });
});
