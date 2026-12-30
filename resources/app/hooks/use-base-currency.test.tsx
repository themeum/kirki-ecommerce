import { renderHook } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import { useFormatCurrency } from '@/hooks/use-base-currency';

const settings = vi.hoisted(() => ({
  base_currency: { code: 'USD', symbol: '$' },
  currency_preferences: {
    decimal_separator: '.',
    thousand_separator: ',',
    currency_position: 'before',
    currency_format: 'long',
  },
}));

vi.mock('@/contexts/app-config-context', () => ({
  useAppConfig: () => ({ settings }),
}));

const format = (amount: number, position = 'before', currencyFormat = 'long') => {
  settings.currency_preferences.currency_position = position;
  settings.currency_preferences.currency_format = currencyFormat;

  return renderHook(() => useFormatCurrency()).result.current(amount);
};

describe('useFormatCurrency', () => {
  it('puts the minus sign before the symbol', () => {
    expect(format(-179.85)).toBe('-$179.85');
    expect(format(-20345, 'before', 'short')).toBe('-$20.3K');
  });

  it('keeps the minus sign in front when the symbol is after', () => {
    expect(format(-179.85, 'after')).toBe('-179.85$');
  });

  it('formats a positive amount as before', () => {
    expect(format(1234.5)).toBe('$1,234.50');
  });

  it('uses the given currency and never shortens it', () => {
    settings.currency_preferences.currency_position = 'before';
    settings.currency_preferences.currency_format = 'short';

    const { result } = renderHook(() => useFormatCurrency({ code: 'JPY', symbol: '¥' }));

    expect(result.current(20345)).toBe('¥20,345');
  });
});
