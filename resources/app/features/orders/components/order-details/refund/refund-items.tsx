import { ChevronDown, MinusIcon, PlusIcon, Truck } from 'lucide-react';

import Checkbox from '@/components/ui/checkbox';
import type { RefundableItem } from '@/features/orders/schemas/catalog/order';
import { theme } from '@/theme';
import { defineStyles, flexCenter, scoped, scopedMerge } from '@/theme/mixins';
import { __, sprintf } from '@/wpi18n';

const NARROW_SCREEN = '@media (max-width: 520px)';
const REDUCED_MOTION = '@media (prefers-reduced-motion: reduce)';

type RefundItemsProps = {
  isOpen: boolean;
  onOpenChange: (isOpen: boolean) => void;
  items: RefundableItem[];
  quantities: Record<number, number>;
  onQuantitiesChange: (quantities: Record<number, number>) => void;
  lineAmounts: Record<number, string>;
  isShippingRefundable: boolean;
  isShippingSelected: boolean;
  onShippingChange: (isSelected: boolean) => void;
  shippingAmount: string;
  shippingNote: string;
  total: string | null;
};

const getSummary = (
  items: RefundableItem[],
  quantities: Record<number, number>,
  isShippingSelected: boolean,
) => {
  const refundableUnits = items.reduce((sum, item) => sum + item.refundable_quantity, 0);
  const selectedUnits = items.reduce((sum, item) => sum + (quantities[item.order_item_id] ?? 0), 0);
  const names = [
    ...new Set(
      items.filter((item) => quantities[item.order_item_id] > 0).map((item) => item.product_name),
    ),
  ];

  let title = sprintf(
    /* translators: %1$d: selected units, %2$d: refundable units */
    __('%1$d of %2$d items', 'kirki-ecommerce'),
    selectedUnits,
    refundableUnits,
  );

  if (selectedUnits === refundableUnits) {
    title = sprintf(
      /* translators: %d: number of units */
      __('All items (%d)', 'kirki-ecommerce'),
      refundableUnits,
    );
  }

  if (selectedUnits === 0) {
    title = __('No items selected', 'kirki-ecommerce');
  }

  let list = names.slice(0, 2).join(', ');

  if (names.length === 0) {
    list = __('Select the items to refund', 'kirki-ecommerce');
  }

  if (names.length > 2) {
    list = sprintf(
      /* translators: %1$s: item names, %2$d: number of other items */
      __('%1$s +%2$d more', 'kirki-ecommerce'),
      list,
      names.length - 2,
    );
  }

  if (isShippingSelected) {
    list = `${list} + ${__('shipping', 'kirki-ecommerce')}`;
  }

  return { title, names: list };
};

const RefundItems = ({
  isOpen,
  onOpenChange,
  items,
  quantities,
  onQuantitiesChange,
  lineAmounts,
  isShippingRefundable,
  isShippingSelected,
  onShippingChange,
  shippingAmount,
  shippingNote,
  total,
}: RefundItemsProps) => {
  const summary = getSummary(items, quantities, isShippingSelected);
  const selectable = items.filter((item) => item.refundable_quantity > 0);
  const isAllSelected =
    selectable.length > 0 &&
    selectable.every((item) => quantities[item.order_item_id] === item.refundable_quantity);
  const isNoneSelected = selectable.every((item) => !quantities[item.order_item_id]);

  const setQuantity = (id: number, quantity: number) => {
    onQuantitiesChange({ ...quantities, [id]: quantity });
  };

  const handleSelectAll = () => {
    onQuantitiesChange(
      Object.fromEntries(
        selectable.map((item) => [
          item.order_item_id,
          isAllSelected ? 0 : item.refundable_quantity,
        ]),
      ),
    );
  };

  return (
    <div css={scoped(styles.box)}>
      <div css={scopedMerge(styles.top, isOpen && styles.topOpen)}>
        {isOpen && (
          <Checkbox
            aria-label={__('Select all items', 'kirki-ecommerce')}
            checked={isAllSelected}
            isPartialChecked={!isAllSelected && !isNoneSelected}
            disabled={selectable.length === 0}
            onChange={handleSelectAll}
          />
        )}
        <button
          type="button"
          css={scoped(styles.toggle)}
          aria-expanded={isOpen}
          onClick={() => onOpenChange(!isOpen)}
        >
          <span css={scopedMerge(styles.title, isOpen && styles.titleOpen)}>
            {summary.title}
            <ChevronDown
              size={14}
              aria-hidden="true"
              css={scopedMerge(styles.chevron, isOpen && styles.chevronOpen)}
            />
          </span>
          {!isOpen && <span css={scoped(styles.summary)}>{summary.names}</span>}
        </button>
        <span css={scoped(styles.total)}>{total}</span>
      </div>

      <div css={scopedMerge(styles.collapse, isOpen && styles.collapseOpen)}>
        <div css={scoped(styles.collapseInner)}>
          <ul css={scoped(styles.list)}>
            {items.map((item) => {
              const quantity = quantities[item.order_item_id] ?? 0;
              const name = item.product_name ?? '';
              const isRefunded = item.refundable_quantity === 0;

              return (
                <li
                  key={item.order_item_id}
                  css={scopedMerge(styles.row, isRefunded && styles.rowMuted)}
                >
                  <span css={scoped(styles.check)}>
                    {!isRefunded && (
                      <Checkbox
                        aria-label={sprintf(
                          /* translators: %s: item name */
                          __('Refund %s', 'kirki-ecommerce'),
                          name,
                        )}
                        checked={quantity > 0}
                        onChange={(checked) =>
                          setQuantity(item.order_item_id, checked ? item.refundable_quantity : 0)
                        }
                      />
                    )}
                  </span>
                  <span css={scoped(styles.name)}>
                    <span css={scoped(styles.productName)}>{name}</span>
                    <span css={scoped(styles.note)}>{item.variant_name}</span>
                  </span>
                  <span
                    css={scopedMerge(
                      styles.quantity,
                      item.refundable_quantity === 1 && styles.hiddenWhenNarrow,
                    )}
                  >
                    {isRefunded && (
                      <span css={scoped(styles.tag)}>{__('Refunded', 'kirki-ecommerce')}</span>
                    )}
                    {item.refundable_quantity === 1 && (
                      <span css={scoped(styles.single)}>×1</span>
                    )}
                    {item.refundable_quantity > 1 && (
                      <span
                        css={scoped(styles.stepper)}
                        data-stepper=""
                        role="group"
                        aria-label={sprintf(
                          /* translators: %s: item name */
                          __('Quantity for %s', 'kirki-ecommerce'),
                          name,
                        )}
                      >
                        <button
                          type="button"
                          css={scoped(styles.step)}
                          disabled={quantity === 0}
                          aria-label={sprintf(
                            /* translators: %s: item name */
                            __('Decrease quantity of %s', 'kirki-ecommerce'),
                            name,
                          )}
                          onClick={() => setQuantity(item.order_item_id, quantity - 1)}
                        >
                          <MinusIcon size={14} aria-hidden="true" />
                        </button>
                        <output css={scoped(styles.count)}>{quantity}</output>
                        <button
                          type="button"
                          css={scoped(styles.step)}
                          disabled={quantity === item.refundable_quantity}
                          aria-label={sprintf(
                            /* translators: %s: item name */
                            __('Increase quantity of %s', 'kirki-ecommerce'),
                            name,
                          )}
                          onClick={() => setQuantity(item.order_item_id, quantity + 1)}
                        >
                          <PlusIcon size={14} aria-hidden="true" />
                        </button>
                        <span css={scoped(styles.of)}>
                          {sprintf(
                            /* translators: %d: refundable quantity */
                            __('of %d', 'kirki-ecommerce'),
                            item.refundable_quantity,
                          )}
                        </span>
                      </span>
                    )}
                  </span>
                  <span css={scoped(styles.amount)}>
                    {quantity > 0 ? lineAmounts[item.order_item_id] : ''}
                  </span>
                </li>
              );
            })}
            <li
              css={scopedMerge(
                styles.row,
                styles.shippingRow,
                !isShippingRefundable && styles.rowMuted,
              )}
            >
              <span css={scoped(styles.check)}>
                {isShippingRefundable && (
                  <Checkbox
                    aria-label={__('Refund shipping', 'kirki-ecommerce')}
                    checked={isShippingSelected}
                    onChange={onShippingChange}
                  />
                )}
              </span>
              <span css={scoped(styles.name)}>
                <span
                  css={scopedMerge(
                    styles.productName,
                    styles.shippingName,
                    !isShippingRefundable && styles.shippingNameMuted,
                  )}
                >
                  <Truck size={14} aria-hidden="true" css={scoped(styles.truck)} />
                  {__('Shipping', 'kirki-ecommerce')}
                </span>
                {!isShippingRefundable && <span css={scoped(styles.note)}>{shippingNote}</span>}
              </span>
              <span css={scoped(styles.quantity)} />
              <span
                css={scopedMerge(styles.amount, !isShippingRefundable && styles.amountMuted)}
              >
                {isShippingSelected || !isShippingRefundable ? shippingAmount : ''}
              </span>
            </li>
          </ul>
        </div>
      </div>
    </div>
  );
};

RefundItems.displayName = 'RefundItems';

export default RefundItems;

const styles = defineStyles({
  box: {
    border: `1px solid ${theme.colors.border.default}`,
    borderRadius: theme.radius.xl,
    overflow: 'hidden',
    flexShrink: 0,
  },
  top: {
    display: 'flex',
    alignItems: 'center',
    gap: theme.spacing[3],
    padding: `${theme.spacing[3]} ${theme.spacing[4]}`,
    borderBottom: '1px solid transparent',
  },
  topOpen: {
    backgroundColor: theme.colors.background.surfaceAlt,
    borderBottomColor: theme.colors.border.default,
  },
  toggle: {
    flex: 1,
    minWidth: 0,
    display: 'grid',
    gap: '2px',
    padding: 0,
    border: 0,
    background: 'none',
    color: 'inherit',
    textAlign: 'left',
    cursor: 'pointer',
    '&:focus-visible': {
      outline: `2px solid ${theme.colors.background.fillBrand}`,
      outlineOffset: '3px',
      borderRadius: theme.radius.sm,
    },
  },
  title: {
    ...theme.typography.small('medium'),
    display: 'inline-flex',
    alignItems: 'center',
    gap: '6px',
  },
  titleOpen: {
    ...theme.typography.small('semibold'),
  },
  chevron: {
    color: theme.colors.text.subdued,
    transition: 'transform 0.15s',
    [REDUCED_MOTION]: {
      transition: 'none',
    },
  },
  chevronOpen: {
    transform: 'rotate(180deg)',
  },
  summary: {
    ...theme.typography.small(),
    color: theme.colors.text.subdued,
    whiteSpace: 'nowrap',
    overflow: 'hidden',
    textOverflow: 'ellipsis',
  },
  total: {
    fontSize: '17px',
    fontWeight: 600,
    letterSpacing: '-0.01em',
    fontVariantNumeric: 'tabular-nums',
  },
  collapse: {
    display: 'grid',
    gridTemplateRows: '0fr',
    opacity: 0,
    visibility: 'hidden',
    transition:
      'grid-template-rows 140ms cubic-bezier(0.4, 0, 1, 1), opacity 140ms cubic-bezier(0.4, 0, 1, 1), visibility 0s 140ms',
    [REDUCED_MOTION]: {
      transition: 'none',
    },
  },
  collapseOpen: {
    gridTemplateRows: '1fr',
    opacity: 1,
    visibility: 'visible',
    transition:
      'grid-template-rows 180ms cubic-bezier(0, 0, 0.2, 1), opacity 180ms cubic-bezier(0, 0, 0.2, 1)',
  },
  collapseInner: {
    minHeight: 0,
    overflow: 'hidden',
  },
  list: {
    listStyle: 'none',
    margin: 0,
    padding: 0,
    maxHeight: '300px',
    overflow: 'auto',
  },
  row: {
    display: 'grid',
    gridTemplateColumns: '16px 1fr auto 84px',
    alignItems: 'center',
    gap: theme.spacing[3],
    margin: 0,
    padding: `10px ${theme.spacing[4]}`,
    borderTop: `1px solid ${theme.colors.border.default}`,
    '&:first-of-type': {
      borderTop: 0,
    },
    '&:hover [data-stepper], & [data-stepper]:focus-within': {
      borderColor: theme.colors.border.default,
    },
    [NARROW_SCREEN]: {
      gridTemplateColumns: '16px 1fr 70px',
    },
  },
  rowMuted: {
    color: theme.colors.text.subdued,
  },
  shippingRow: {
    backgroundColor: theme.colors.background.surfaceAlt,
    borderTop: `1px dashed ${theme.colors.border.default}`,
  },
  check: {
    ...flexCenter(),
    width: '16px',
  },
  name: {
    display: 'grid',
    minWidth: 0,
  },
  productName: {
    ...theme.typography.small('medium'),
  },
  shippingName: {
    display: 'inline-flex',
    alignItems: 'center',
    gap: '6px',
  },
  shippingNameMuted: {
    ...theme.typography.small(),
  },
  truck: {
    color: theme.colors.text.subdued,
  },
  note: {
    ...theme.typography.tiny(),
    color: theme.colors.text.subdued,
  },
  quantity: {
    [NARROW_SCREEN]: {
      gridColumn: 2,
    },
  },
  hiddenWhenNarrow: {
    [NARROW_SCREEN]: {
      display: 'none',
    },
  },
  single: {
    ...theme.typography.small(),
    color: theme.colors.text.subdued,
    paddingRight: '10px',
  },
  tag: {
    ...theme.typography.tiny(),
    padding: `2px ${theme.spacing[2]}`,
    borderRadius: theme.radius.full,
    backgroundColor: theme.colors.background.surfaceSecondary,
  },
  stepper: {
    display: 'inline-flex',
    alignItems: 'center',
    gap: '2px',
    padding: `2px ${theme.spacing[2]} 2px 2px`,
    border: '1px solid transparent',
    borderRadius: theme.radius.lg,
    transition: 'border-color 0.12s',
  },
  step: {
    ...flexCenter(),
    width: '28px',
    height: '28px',
    padding: 0,
    border: 0,
    borderRadius: theme.radius.md,
    background: 'none',
    color: 'inherit',
    cursor: 'pointer',
    '&:disabled': {
      opacity: 0.35,
      cursor: 'default',
    },
    '&:not(:disabled):hover': {
      backgroundColor: theme.colors.background.surfaceSecondary,
    },
  },
  count: {
    ...theme.typography.small(),
    minWidth: '18px',
    textAlign: 'center',
    fontVariantNumeric: 'tabular-nums',
  },
  of: {
    ...theme.typography.small(),
    marginLeft: theme.spacing[1],
    color: theme.colors.text.subdued,
  },
  amount: {
    ...theme.typography.small(),
    color: theme.colors.text.secondary,
    textAlign: 'right',
    fontVariantNumeric: 'tabular-nums',
    [NARROW_SCREEN]: {
      gridRow: 1,
      gridColumn: 3,
    },
  },
  amountMuted: {
    color: theme.colors.text.subdued,
  },
});
