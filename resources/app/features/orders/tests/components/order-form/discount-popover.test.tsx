import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { FormProvider, useForm, type UseFormReturn } from 'react-hook-form';
import { afterEach, describe, expect, it, vi } from 'vitest';

import type { CouponListItem } from '@/features/coupons/schemas/catalog/coupon';
import { useInfiniteCouponsQuery } from '@/features/coupons/services/coupon';
import DiscountPopover from '@/features/orders/components/order-form/payment/discount-popover';
import { useOrderEdit } from '@/features/orders/hooks/use-order-edit';
import type { OrderFormInput } from '@/features/orders/schemas/forms/order-form';
import type { MoneyObject } from '@/schemas/shared/api';

vi.mock('@/features/orders/hooks/use-order-edit', () => ({ useOrderEdit: vi.fn() }));
vi.mock('@/features/coupons/services/coupon', () => ({ useInfiniteCouponsQuery: vi.fn() }));

const money = (raw: number): MoneyObject => ({
  raw,
  display: `$${raw}`,
  currency: { code: 'USD', symbol: '$' },
});

const buildCoupon = (code: string, method: 'code' | 'automatic'): CouponListItem => ({
  id: code.length,
  method,
  title: `${code} title`,
  code,
  discount_type: 'amount-off',
  discount_target: 'order',
  discount_value_type: 'fixed',
  base_discount_amount: 5,
  base_discount_amount_money_object: money(5),
  display_discount_amount: 5,
  display_discount_amount_money_object: money(5),
  has_end_datetime: false,
  has_usage_limit: false,
  current_usage_count: 0,
  is_active: true,
  status: 'active',
});

type SetupOptions = {
  isEdit?: boolean;
  selected?: CouponListItem[];
  excluded?: CouponListItem[];
  automaticCoupons?: CouponListItem[];
  searchResults?: CouponListItem[];
};

const setup = ({
  isEdit = false,
  selected = [],
  excluded = [],
  automaticCoupons = [],
  searchResults = [],
}: SetupOptions = {}) => {
  const trackRestoredAutomaticCodes = vi.fn();

  vi.mocked(useOrderEdit).mockReturnValue({
    rejectedCouponCodes: [],
    automaticCoupons,
    isEdit,
    trackRestoredAutomaticCodes,
  } as unknown as ReturnType<typeof useOrderEdit>);

  vi.mocked(useInfiniteCouponsQuery).mockReturnValue({
    data: { pages: [{ results: searchResults }] },
    fetchNextPage: vi.fn(),
    hasNextPage: false,
    isFetchingNextPage: false,
    isLoading: false,
  } as unknown as ReturnType<typeof useInfiniteCouponsQuery>);

  let form: UseFormReturn<OrderFormInput> | undefined;

  const Harness = () => {
    const methods = useForm<OrderFormInput>({
      defaultValues: { items: [], coupon_codes: selected, excluded_coupon_codes: excluded },
    });
    form = methods;

    return (
      <FormProvider {...methods}>
        <DiscountPopover>
          <button type="button">Edit Discount</button>
        </DiscountPopover>
      </FormProvider>
    );
  };

  render(<Harness />);
  fireEvent.click(screen.getByRole('button', { name: 'Edit Discount' }));

  return {
    getForm: () => form!,
    trackRestoredAutomaticCodes,
  };
};

const getRemoveButtons = () => screen.getAllByRole('button', { name: 'Remove coupon' });

const clickApply = () => fireEvent.click(screen.getByRole('button', { name: 'Apply' }));

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

describe('DiscountPopover on a new order', () => {
  it('Typed code and automatic coupon: lists both rows', () => {
    setup({
      selected: [buildCoupon('SAVE10', 'code')],
      automaticCoupons: [buildCoupon('AUTO5', 'automatic')],
    });

    expect(screen.getByText('SAVE10')).toBeTruthy();
    expect(screen.getByText('AUTO5 title')).toBeTruthy();
  });

  it('Shows each amount from the base money object', () => {
    setup({ automaticCoupons: [buildCoupon('AUTO5', 'automatic')] });

    expect(screen.getByText('$5 off entire order')).toBeTruthy();
  });

  it('Admin removes the automatic coupon: Apply adds it to excluded_coupon_codes only', () => {
    const { getForm } = setup({
      selected: [buildCoupon('SAVE10', 'code')],
      automaticCoupons: [buildCoupon('AUTO5', 'automatic')],
    });

    fireEvent.click(getRemoveButtons()[1]);
    clickApply();

    expect(getForm().getValues('excluded_coupon_codes')).toEqual([
      buildCoupon('AUTO5', 'automatic'),
    ]);
    expect(getForm().getValues('coupon_codes')?.map((coupon) => coupon.code)).toEqual(['SAVE10']);
  });

  it('Admin removes a typed code: Apply drops it from coupon_codes', () => {
    const { getForm } = setup({ selected: [buildCoupon('SAVE10', 'code')] });

    fireEvent.click(getRemoveButtons()[0]);
    clickApply();

    expect(getForm().getValues('coupon_codes')).toEqual([]);
    expect(getForm().getValues('excluded_coupon_codes')).toEqual([]);
  });

  it('Admin selects an excluded automatic coupon in search: Apply restores it', () => {
    const automaticCoupon = buildCoupon('AUTO5', 'automatic');
    const { getForm, trackRestoredAutomaticCodes } = setup({
      excluded: [automaticCoupon],
      searchResults: [automaticCoupon],
    });

    fireEvent.focus(screen.getByPlaceholderText('Enter a discount code'));
    fireEvent.click(screen.getByText('AUTO5 title'));
    clickApply();

    expect(getForm().getValues('excluded_coupon_codes')).toEqual([]);
    expect(getForm().getValues('coupon_codes')).toEqual([]);
    expect(trackRestoredAutomaticCodes).toHaveBeenCalledWith(['AUTO5']);
  });

  it('Admin selects an excluded automatic coupon in search: its row shows before Apply', () => {
    const automaticCoupon = buildCoupon('AUTO5', 'automatic');
    setup({
      excluded: [automaticCoupon],
      automaticCoupons: [automaticCoupon],
      searchResults: [automaticCoupon],
    });

    expect(screen.queryByText('AUTO5 title')).toBeNull();

    fireEvent.focus(screen.getByPlaceholderText('Enter a discount code'));
    fireEvent.click(screen.getByText('AUTO5 title'));

    expect(screen.getByText('AUTO5 title')).toBeTruthy();
  });

  it('Admin removes a coupon and cancels: the form does not change', () => {
    const { getForm } = setup({ automaticCoupons: [buildCoupon('AUTO5', 'automatic')] });

    fireEvent.click(getRemoveButtons()[0]);
    fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));

    expect(getForm().getValues('excluded_coupon_codes')).toEqual([]);
  });
});

describe('DiscountPopover on an order edit', () => {
  it('Admin removes a stored automatic coupon: Apply drops it from coupon_codes and excludes nothing', () => {
    const { getForm, trackRestoredAutomaticCodes } = setup({
      isEdit: true,
      selected: [buildCoupon('AUTO5', 'automatic')],
    });

    fireEvent.click(getRemoveButtons()[0]);
    clickApply();

    expect(getForm().getValues('coupon_codes')).toEqual([]);
    expect(getForm().getValues('excluded_coupon_codes')).toEqual([]);
    expect(trackRestoredAutomaticCodes).not.toHaveBeenCalled();
  });
});
