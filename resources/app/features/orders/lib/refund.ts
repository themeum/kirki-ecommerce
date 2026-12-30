import type { BadgeVariant } from '@/components/ui/badge';
import type {
  Order,
  Refundable,
  RefundReasonType,
} from '@/features/orders/schemas/catalog/order';
import { __, sprintf } from '@/wpi18n';

type RefundSelectionPayload = {
  items: { order_item_id: number; quantity: number }[];
  include_shipping: boolean;
};

type RefundReasonPayload = {
  reason_type?: RefundReasonType;
  reason?: string;
};

type RefundRequestPayload = (
  | (RefundSelectionPayload & { should_restock: boolean })
  | { base_amount: number }
) &
  RefundReasonPayload;

type RefundAmounts = {
  items: Record<number, number>;
  shipping: number;
  total: number;
};

const getRefundReasons = (): { value: RefundReasonType; label: string }[] => [
  { value: 'does_not_fit', label: __("Doesn't fit", 'kirki-ecommerce') },
  { value: 'damaged_or_faulty', label: __('Damaged or faulty', 'kirki-ecommerce') },
  { value: 'not_as_described', label: __('Not as described', 'kirki-ecommerce') },
  { value: 'wrong_item_sent', label: __('Wrong item sent', 'kirki-ecommerce') },
  { value: 'changed_mind', label: __('Changed mind', 'kirki-ecommerce') },
  { value: 'arrived_late', label: __('Arrived late', 'kirki-ecommerce') },
  { value: 'lost_in_transit', label: __('Lost in transit', 'kirki-ecommerce') },
  { value: 'other', label: __('Other', 'kirki-ecommerce') },
];

const buildRefundReason = (reason: string, note: string): RefundReasonPayload => {
  const type = getRefundReasons().find((option) => option.value === reason)?.value;

  if (!type) {
    return {};
  }

  if (type === 'other') {
    return { reason_type: type, reason: note.trim() };
  }

  return { reason_type: type };
};

const getShare = (total: number, units: number, quantity: number): number => {
  return Math.floor((2 * total * units + quantity) / (2 * quantity));
};

const getRefundAmounts = (
  refundable: Refundable,
  selection: RefundSelectionPayload,
  decimals: number,
): RefundAmounts => {
  const scale = 10 ** decimals;
  const toMinor = (raw: number | string) => Math.round(Number(raw) * scale);
  let left = toMinor(refundable.base_refundable_money_object.raw);
  let total = 0;

  const take = (amount: number) => {
    const taken = Math.min(amount, left);
    left -= taken;
    total += taken;

    return taken / scale;
  };

  const items = Object.fromEntries(
    selection.items.map(({ order_item_id, quantity }) => {
      const item = refundable.items.find((entry) => entry.order_item_id === order_item_id)!;
      const itemTotal = toMinor(item.base_total_money_object.raw);
      const ordered = Math.max(1, item.quantity);
      const amount =
        getShare(itemTotal, item.refunded_quantity + quantity, ordered) -
        getShare(itemTotal, item.refunded_quantity, ordered);

      return [order_item_id, take(amount)];
    }),
  );

  const shipping = selection.include_shipping
    ? take(toMinor(refundable.shipping.base_total_money_object.raw))
    : 0;

  return { items, shipping, total: total / scale };
};

const normalizeSeparators = (value: string): string => {
  const lastDot = value.lastIndexOf('.');
  const lastComma = value.lastIndexOf(',');

  if (lastDot > -1 && lastComma > -1) {
    return lastDot > lastComma
      ? value.replace(/,/g, '')
      : value.replace(/\./g, '').replace(',', '.');
  }

  if (lastComma > -1) {
    const isGrouping = value.indexOf(',') !== lastComma || value.length - lastComma - 1 === 3;

    return isGrouping ? value.replace(/,/g, '') : value.replace(',', '.');
  }

  return value.indexOf('.') === lastDot ? value : value.replace(/\./g, '');
};

const parseRefundAmount = (raw: string, decimals: number): number | null => {
  const value = raw.replace(/\s/g, '');

  if (!value || /[^0-9.,]/.test(value)) {
    return null;
  }

  const normalized = normalizeSeparators(value);
  const fraction = normalized.split('.')[1] ?? '';
  const amount = Number(normalized);

  if (fraction.length > decimals || !Number.isFinite(amount) || amount <= 0) {
    return null;
  }

  return amount;
};

const buildSelectionPayload = (
  quantities: Record<number, number>,
  includeShipping: boolean,
): RefundSelectionPayload | null => {
  const items = Object.entries(quantities)
    .filter(([, quantity]) => quantity > 0)
    .map(([id, quantity]) => ({ order_item_id: Number(id), quantity }));

  if (items.length === 0 && !includeShipping) {
    return null;
  }

  return { items, include_shipping: includeShipping };
};

const getRefundableAmount = (order: Order): number => {
  return Number(order.refund_summary?.base_refundable_money_object.raw ?? 0);
};

const canRefund = (order: Order): boolean => {
  return ['paid', 'refunded'].includes(order.payment_status) && getRefundableAmount(order) > 0;
};

const hasPendingRefund = (order: Order): boolean => {
  return order.refunds.some((refund) => refund.status === 'pending');
};

const getShippingRefundNote = (order: Order, shippingTotal: number): string => {
  const codes = (order.coupons ?? [])
    .filter(
      (coupon) =>
        coupon.discount_type === 'free-shipping' &&
        Number(coupon.base_discount_amount_money_object.raw) > 0,
    )
    .map((coupon) => coupon.code);

  if (codes.length > 0) {
    /* translators: %s: coupon codes */
    return sprintf(__('Free with %s', 'kirki-ecommerce'), codes.join(', '));
  }

  if (order.shipping_method_type === 'local_pickup') {
    return __('Local pickup, no charge', 'kirki-ecommerce');
  }

  if (shippingTotal > 0) {
    return __('Already refunded', 'kirki-ecommerce');
  }

  return __('No shipping charge', 'kirki-ecommerce');
};

const getRefundPaymentBadge =(order: Order): { variant: BadgeVariant; text: string } | null => {
  if (hasPendingRefund(order)) {
    return {
      variant: 'warning',
      text: order.payment_provider_is_offline
        ? __('Refund pending', 'kirki-ecommerce')
        : __('Refund processing', 'kirki-ecommerce'),
    };
  }

  if (order.payment_status === 'paid' && order.refund_summary?.refund_status === 'partial') {
    return { variant: 'warning', text: __('Partially refunded', 'kirki-ecommerce') };
  }

  return null;
};

export type { RefundAmounts, RefundRequestPayload, RefundSelectionPayload };

export {
  buildRefundReason,
  buildSelectionPayload,
  canRefund,
  getRefundableAmount,
  getRefundAmounts,
  getRefundPaymentBadge,
  getRefundReasons,
  getShippingRefundNote,
  hasPendingRefund,
  parseRefundAmount,
};
