import { useState } from 'react';

import ConfirmationDialog from '@/components/modal/confirmation-dialog';
import Badge from '@/components/ui/badge';
import Button from '@/components/ui/button';
import Flex from '@/components/ui/flex';
import { Separator } from '@/components/ui/separator';
import Text from '@/components/ui/text';
import type { Order, Refund } from '@/features/orders/schemas/catalog/order';
import { useRefundActionMutation } from '@/features/orders/services/refund';
import { DATE_FORMATS, formatDateValue } from '@/libs/date';
import { theme } from '@/theme';
import { defineStyles, scoped } from '@/theme/mixins';
import { __, _n, sprintf } from '@/wpi18n';

type RefundListProps = {
  order: Order;
};

type PendingAction = {
  refund: Refund;
  action: 'complete' | 'cancel';
};

const getRefundedText = (refund: Refund): string => {
  const units = refund.items
    .filter((item) => item.type === 'order_item')
    .reduce((sum, item) => sum + item.quantity, 0);
  const hasShipping = refund.items.some((item) => item.type === 'shipping');

  if (units === 0) {
    return hasShipping
      ? __('Shipping', 'kirki-ecommerce')
      : __('An amount', 'kirki-ecommerce');
  }

  const items = sprintf(
    /* translators: %d: number of units */
    _n('%d item', '%d items', units, 'kirki-ecommerce'),
    units,
  );

  if (!hasShipping) {
    return items;
  }

  /* translators: %s: number of items, for example "1 item" */
  return sprintf(__('%s + shipping', 'kirki-ecommerce'), items);
};

const joinDetails = (...details: (string | null | undefined)[]): string => {
  return details.filter(Boolean).join(' · ');
};

const formatShortDate = (date: string | null | undefined): string | null => {
  return date ? formatDateValue(new Date(date), DATE_FORMATS.MONTH_DAY) : null;
};

const RefundList = ({ order }: RefundListProps) => {
  const [pendingAction, setPendingAction] = useState<PendingAction | null>(null);
  const refundAction = useRefundActionMutation();
  const refunds = order.refunds.filter((refund) => refund.status !== 'cancelled');
  const isOffline = Boolean(order.payment_provider_is_offline);

  if (refunds.length === 0) {
    return null;
  }

  const handleConfirm = () => {
    if (!pendingAction) {
      return;
    }

    refundAction.mutate({
      orderId: order.id,
      refundId: pendingAction.refund.id,
      action: pendingAction.action,
    });
    setPendingAction(null);
  };

  const amount = pendingAction?.refund.base_amount_money_object.display ?? '';
  const isCompleting = pendingAction?.action === 'complete';

  const provider = order.payment_provider_name ?? order.payment_provider ?? '';
  const completeText = isOffline
    ? __('Confirm that you paid the customer. You cannot undo this.', 'kirki-ecommerce')
    : sprintf(
        /* translators: %s: payment provider name */
        __('Check in %s that the money was sent. You cannot undo this.', 'kirki-ecommerce'),
        provider,
      );

  const summary = order.refund_summary;
  const hasPending = refunds.some((refund) => refund.status === 'pending');

  return (
    <Flex direction="column" gap={2}>
      <div css={scoped(styles.row)}>
        <Text variant="small">{__('Paid by customer', 'kirki-ecommerce')}</Text>
        <Text variant="small" color="secondary" cssOverride={styles.details}>
          {joinDetails(provider, formatShortDate(order.paid_at))}
        </Text>
        <Text variant="small">{order.totals?.base_total_money_object.display}</Text>
      </div>

      {refunds.map((refund) => (
        <div key={refund.id} css={scoped(styles.row)}>
          <Text variant="small">{__('Refunded', 'kirki-ecommerce')}</Text>
          <Flex gap={2} align="center" cssOverride={styles.meta}>
            <Text variant="small" color="secondary" cssOverride={styles.details}>
              {joinDetails(getRefundedText(refund), formatShortDate(refund.created_at), provider)}
            </Text>
            {refund.status === 'pending' && (
              <Badge variant="warning">
                {isOffline
                  ? __('Pending', 'kirki-ecommerce')
                  : __('Processing', 'kirki-ecommerce')}
              </Badge>
            )}
          </Flex>
          <Text variant="small">{`−${refund.base_amount_money_object.display}`}</Text>
          {refund.status === 'pending' && (
            <Flex gap={2} wrap="wrap" cssOverride={styles.actions}>
              <Button
                variant="secondary"
                size="sm"
                disabled={refundAction.isPending}
                onClick={() => setPendingAction({ refund, action: 'complete' })}
              >
                {__('Mark as refunded', 'kirki-ecommerce')}
              </Button>
              <Button
                variant="outline"
                size="sm"
                disabled={refundAction.isPending}
                onClick={() => setPendingAction({ refund, action: 'cancel' })}
              >
                {__('Cancel refund', 'kirki-ecommerce')}
              </Button>
            </Flex>
          )}
        </div>
      ))}

      {summary && (
        <>
          <Separator color={theme.colors.border.secondary} />
          <div css={scoped(styles.row)}>
            <Text variant="small" weight="semibold">
              {__('Net payment', 'kirki-ecommerce')}
            </Text>
            <Text variant="small" color="secondary" cssOverride={styles.details}>
              {hasPending &&
                sprintf(
                  isOffline
                    ? /* translators: %s: pending amount */
                      __('%s still pending', 'kirki-ecommerce')
                    : /* translators: %s: processing amount */
                      __('%s still processing', 'kirki-ecommerce'),
                  summary.base_pending_money_object.display,
                )}
            </Text>
            <Text variant="small" weight="semibold">
              {summary.base_net_payment_money_object.display}
            </Text>
          </div>
        </>
      )}

      {pendingAction && (
        <ConfirmationDialog
          variant={isCompleting ? 'success' : 'warning'}
          title={sprintf(
            isCompleting
              ? /* translators: %s: refund amount */
                __('Mark %s as refunded?', 'kirki-ecommerce')
              : /* translators: %s: refund amount */
                __('Cancel the %s refund?', 'kirki-ecommerce'),
            amount,
          )}
          subtitle={
            isCompleting
              ? completeText
              : __('The amount and the items can be refunded again.', 'kirki-ecommerce')
          }
          confirmText={
            isCompleting
              ? __('Mark as refunded', 'kirki-ecommerce')
              : __('Cancel refund', 'kirki-ecommerce')
          }
          cancelText={__('Go back', 'kirki-ecommerce')}
          onConfirm={handleConfirm}
          onCancel={() => setPendingAction(null)}
        />
      )}
    </Flex>
  );
};

RefundList.displayName = 'RefundList';

export default RefundList;

const styles = defineStyles({
  row: {
    display: 'grid',
    gridTemplateColumns: '10rem minmax(0, 1fr) auto',
    alignItems: 'center',
    rowGap: theme.spacing[2],
  },
  meta: {
    minWidth: 0,
  },
  details: {
    minWidth: 0,
    overflow: 'hidden',
    textOverflow: 'ellipsis',
    whiteSpace: 'nowrap',
  },
  actions: {
    gridColumn: '2 / -1',
  },
});
