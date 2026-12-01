import { Command as CommandPrimitive } from 'cmdk';
import { Check, Info, X } from 'lucide-react';
import { type ReactNode, useEffect, useRef, useState } from 'react';
import { useFormContext, useWatch } from 'react-hook-form';

import Alert from '@/components/ui/alert';
import Button from '@/components/ui/button';
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandItem,
  CommandList,
} from '@/components/ui/command';
import { FieldLabel } from '@/components/ui/field';
import Flex from '@/components/ui/flex';
import InfiniteScrollSentinel from '@/components/ui/infinite-scroll-sentinel';
import { Popover, PopoverAnchor, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Separator } from '@/components/ui/separator';
import Text from '@/components/ui/text';
import { useInfiniteCouponsQuery } from '@/features/coupons/services/coupon';
import { useOrderEdit } from '@/features/orders/hooks/use-order-edit';
import type { OrderFormInput } from '@/features/orders/schemas/forms/order-form';
import useDebounce from '@/hooks/use-debounce';
import { theme } from '@/theme';
import { defineStyles, scoped, uiFocusRing } from '@/theme/mixins';
import { displayMoney } from '@/utils/money';
import { __, sprintf } from '@/wpi18n';

const PAGE_SIZE = 20;

type SelectedCoupon = NonNullable<OrderFormInput['coupon_codes']>[number];

type DiscountPopoverProps = {
  children: ReactNode;
};

type CouponDraft = {
  selected: SelectedCoupon[];
  excluded: SelectedCoupon[];
};

const hasCode = (coupons: SelectedCoupon[], code: string | null | undefined) => {
  return coupons.some((coupon) => coupon.code === code);
};

const getCouponRows = (draft: CouponDraft, automaticCoupons: SelectedCoupon[]) => {
  const automaticRows = automaticCoupons.filter(
    (coupon) => !hasCode(draft.excluded, coupon.code) && !hasCode(draft.selected, coupon.code),
  );

  return [...draft.selected, ...automaticRows];
};

const getCouponSubtitle = (coupon: SelectedCoupon) => {
  if (coupon.discount_type === 'free-shipping') {
    return __('Free shipping', 'kirki-ecommerce');
  }

  if (coupon.discount_type === 'buy-x-get-y') {
    return coupon.title;
  }

  const amount =
    coupon.discount_value_type === 'percentage'
      ? `${coupon.base_discount_amount}%`
      : displayMoney('base_discount_amount', coupon);

  const scope =
    coupon.discount_target === 'products'
      ? __('selected products', 'kirki-ecommerce')
      : __('entire order', 'kirki-ecommerce');

  return sprintf(
    /* translators: %1$s: amount, %2$s: scope */
    __('%1$s off %2$s', 'kirki-ecommerce'),
    amount,
    scope,
  );
};

const DiscountPopover = ({ children }: DiscountPopoverProps) => {
  const { setValue, control } = useFormContext<OrderFormInput>();
  const selectedCoupons = useWatch({ control, name: 'coupon_codes' });
  const excludedCoupons = useWatch({ control, name: 'excluded_coupon_codes' });
  const { rejectedCouponCodes, automaticCoupons, isEdit, trackRestoredAutomaticCodes } =
    useOrderEdit();

  const [open, setOpen] = useState(false);
  const [draft, setDraft] = useState<CouponDraft>({ selected: [], excluded: [] });
  const [search, setSearch] = useState('');
  const [isDropdownOpen, setIsDropdownOpen] = useState(false);
  const [dismissedCodes, setDismissedCodes] = useState<string[]>([]);
  const inputRef = useRef<HTMLInputElement>(null);
  const debouncedSearch = useDebounce(search);

  const visibleRejectedCodes = rejectedCouponCodes.filter((code) => !dismissedCodes.includes(code));

  const { data, fetchNextPage, hasNextPage, isFetchingNextPage, isLoading } =
    useInfiniteCouponsQuery({
      limit: PAGE_SIZE,
      search: debouncedSearch,
      status: 'active',
    });

  const options = data?.pages.flatMap((page) => page.results) ?? [];
  const couponRows = getCouponRows(draft, automaticCoupons);
  const rowCodes = new Set(couponRows.map((coupon) => coupon.code));

  const resetDraft = () => {
    setDraft({ selected: selectedCoupons ?? [], excluded: excludedCoupons ?? [] });
  };

  useEffect(() => {
    setDraft({ selected: selectedCoupons ?? [], excluded: excludedCoupons ?? [] });
  }, [selectedCoupons, excludedCoupons]);

  const handleOpenChange = (next: boolean) => {
    if (next) {
      resetDraft();
      setSearch('');
      setDismissedCodes([]);
    }

    setIsDropdownOpen(false);
    setOpen(next);
  };

  const handleDismissRejectedCode = (code: string) => {
    setDismissedCodes((previous) => [...previous, code]);
  };

  const handleDiscard = () => {
    resetDraft();
    setOpen(false);
  };

  const handleConfirm = () => {
    setValue('coupon_codes', draft.selected);

    if (!isEdit) {
      trackRestoredAutomaticCodes(
        (excludedCoupons ?? [])
          .filter((coupon) => !hasCode(draft.excluded, coupon.code))
          .map((coupon) => coupon.code ?? ''),
      );
      setValue('excluded_coupon_codes', draft.excluded);
    }

    setOpen(false);
  };

  const handleRemove = (coupon: SelectedCoupon) => {
    if (hasCode(draft.selected, coupon.code)) {
      setDraft({
        ...draft,
        selected: draft.selected.filter((item) => item.code !== coupon.code),
      });
      return;
    }

    setDraft({ ...draft, excluded: [...draft.excluded, coupon] });
  };

  const handleToggle = (coupon: SelectedCoupon) => {
    if (rowCodes.has(coupon.code)) {
      handleRemove(coupon);
      return;
    }

    if (!isEdit && coupon.method === 'automatic') {
      setDraft({
        ...draft,
        excluded: draft.excluded.filter((excludedCoupon) => excludedCoupon.code !== coupon.code),
      });
    } else {
      setDraft({ ...draft, selected: [...draft.selected, coupon] });
    }

    setSearch('');
    setIsDropdownOpen(false);
  };

  return (
    <Popover open={open} onOpenChange={handleOpenChange}>
      <PopoverTrigger asChild>{children}</PopoverTrigger>
      <PopoverContent
        align="start"
        cssOverride={styles.content}
        onOpenAutoFocus={(event) => event.preventDefault()}
      >
        <Flex direction="column" gap={3}>
          <FieldLabel htmlFor="search-coupon">
            <Text variant="heading6" weight="semibold">
              {__('Edit discount', 'kirki-ecommerce')}
            </Text>
          </FieldLabel>

          <Command shouldFilter={false} cssOverride={styles.command}>
            <Popover open={isDropdownOpen} onOpenChange={setIsDropdownOpen}>
              <PopoverAnchor asChild>
                <CommandPrimitive.Input
                  id="search-coupon"
                  ref={inputRef}
                  value={search}
                  placeholder={__('Enter a discount code', 'kirki-ecommerce')}
                  css={scoped(styles.searchInput)}
                  onValueChange={(value) => {
                    setSearch(value);
                    setIsDropdownOpen(true);
                  }}
                  onFocus={() => setIsDropdownOpen(true)}
                />
              </PopoverAnchor>
              <PopoverContent
                align="start"
                sideOffset={4}
                cssOverride={styles.dropdown}
                onOpenAutoFocus={(event) => event.preventDefault()}
                onCloseAutoFocus={(event) => event.preventDefault()}
                onInteractOutside={(event) => {
                  if (inputRef.current?.contains(event.target as Node)) {
                    event.preventDefault();
                  }
                }}
              >
                <CommandList>
                  {isLoading && <CommandEmpty>{__('Searching..', 'kirki-ecommerce')}</CommandEmpty>}
                  {!isLoading && options.length === 0 && (
                    <CommandEmpty>{__('No coupons found.', 'kirki-ecommerce')}</CommandEmpty>
                  )}
                  <CommandGroup>
                    {options.map((coupon) => {
                      const isSelected = rowCodes.has(coupon.code);

                      return (
                        <CommandItem
                          key={coupon.id}
                          value={String(coupon.id)}
                          onSelect={() => handleToggle(coupon)}
                        >
                          <Flex justify="space-between" align="center" grow={1}>
                            <Flex direction="column">
                              <Text variant="small" weight="medium">
                                {coupon.method === 'code' ? coupon.code : coupon.title}
                              </Text>
                              <Text variant="tiny" color="secondary">
                                {getCouponSubtitle(coupon)}
                              </Text>
                            </Flex>
                            {isSelected && <Check size={14} aria-hidden="true" />}
                          </Flex>
                        </CommandItem>
                      );
                    })}
                  </CommandGroup>
                  <InfiniteScrollSentinel
                    hasMore={Boolean(hasNextPage)}
                    isLoading={isFetchingNextPage}
                    onLoadMore={() => void fetchNextPage()}
                  />
                </CommandList>
              </PopoverContent>
            </Popover>
          </Command>

          {visibleRejectedCodes.map((code) => (
            <Alert
              key={code}
              type="fail"
              icon={<Info color={theme.colors.icon.critical} />}
              text={
                <Flex justify="space-between" align="flex-start" grow={1}>
                  <Text variant="small" color="critical">
                    {sprintf(
                      /* translators: %s: rejected discount code */
                      __(
                        `"%s" discount code isn't valid for the items in your cart`,
                        'kirki-ecommerce',
                      ),
                      code,
                    )}
                  </Text>
                  <Button
                    variant="ghost"
                    size="icon"
                    aria-label={__('Dismiss', 'kirki-ecommerce')}
                    onClick={() => handleDismissRejectedCode(code)}
                  >
                    <X size={12} />
                  </Button>
                </Flex>
              }
              cssOverride={{ borderRadius: theme.radius.md, boxShadow: theme.shadow.card }}
            />
          ))}

          {couponRows.length > 0 && (
            <Flex direction="column" cssOverride={styles.appliedList}>
              {couponRows.map((coupon) => (
                <Flex
                  key={coupon.code}
                  justify="space-between"
                  align="center"
                  cssOverride={styles.appliedRow}
                >
                  <Flex direction="column">
                    <Text variant="small" weight="medium">
                      {coupon.method === 'code' ? coupon.code : coupon.title}
                    </Text>
                    <Text variant="tiny" color="secondary">
                      {getCouponSubtitle(coupon)}
                    </Text>
                  </Flex>
                  <Button
                    variant="link"
                    size="sm"
                    onClick={() => handleRemove(coupon)}
                    aria-label={__('Remove coupon', 'kirki-ecommerce')}
                  >
                    <X size={16} />
                  </Button>
                </Flex>
              ))}
            </Flex>
          )}

          <Separator negativeMargin={16} cssOverride={{ width: '100%' }} />
          <Flex gap={2} justify="flex-end">
            <Button variant="outline" onClick={handleDiscard}>
              {__('Cancel', 'kirki-ecommerce')}
            </Button>
            <Button variant="primary" onClick={handleConfirm}>
              {__('Apply', 'kirki-ecommerce')}
            </Button>
          </Flex>
        </Flex>
      </PopoverContent>
    </Popover>
  );
};

DiscountPopover.displayName = 'DiscountPopover';

export default DiscountPopover;

const styles = defineStyles({
  content: {
    minWidth: '334px',
    maxWidth: '334px',
    padding: theme.spacing[4],
  },
  command: {
    overflow: 'visible',
    backgroundColor: 'transparent',
    borderRadius: theme.radius.none,
  },
  searchInput: {
    width: '100%',
    minHeight: '32px',
    maxHeight: '32px',
    margin: 0,
    padding: `${theme.spacing[2]} ${theme.spacing[3]}`,
    border: `1px solid ${theme.colors.border.secondary}`,
    borderRadius: theme.radius.lg,
    backgroundColor: theme.colors.background.fill,
    outline: 'none',
    ...theme.typography.small('medium'),
    color: theme.colors.text.primary,
    '&::placeholder': {
      color: theme.colors.text.subdued,
      opacity: 0.8,
    },
    '&:focus': {
      border: `1px solid ${theme.colors.border.secondary}`,
      ...uiFocusRing(theme),
    },
  },
  dropdown: {
    minWidth: 'var(--radix-popover-trigger-width)',
    maxWidth: 'none',
    padding: 0,
    overflow: 'hidden',
  },
  appliedList: {
    maxHeight: '240px',
    overflowY: 'auto',
    border: `1px solid ${theme.colors.border.default}`,
    borderRadius: theme.radius.md,
  },
  appliedRow: {
    padding: theme.spacing[3],
    '&:not(:last-of-type)': {
      borderBottom: `1px solid ${theme.colors.border.default}`,
    },
  },
});
