import { useState } from 'react';

import Button from '@/components/ui/button';
import Checkbox from '@/components/ui/checkbox';
import {
  Dialog,
  DialogBody,
  DialogCloseButton,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { ORDER_ACTIONS } from '@/features/orders/lib/order-actions';
import { buildSelectionPayload, type RefundRequestPayload } from '@/features/orders/lib/refund';
import type { Order, Refundable } from '@/features/orders/schemas/catalog/order';
import { useOrderActionMutation } from '@/features/orders/services/order';
import { useCreateRefundMutation, useRefundableQuery } from '@/features/orders/services/refund';
import { toastMutationError } from '@/services/helpers';
import { theme } from '@/theme';
import { __, sprintf } from '@/wpi18n';

type CancelOrderDialogProps = {
  order: Order;
  onClose: () => void;
};

const buildRemainingPayload = (refundable: Refundable): RefundRequestPayload => {
  const selection = buildSelectionPayload(
    Object.fromEntries(
      refundable.items.map((item) => [item.order_item_id, item.refundable_quantity]),
    ),
    refundable.shipping.is_refundable,
  );

  if (!selection) {
    return { base_amount: Number(refundable.base_refundable_money_object.raw) };
  }

  return { ...selection, should_restock: false };
};

const CancelOrderDialog = ({ order, onClose }: CancelOrderDialogProps) => {
  const [shouldRefund, setShouldRefund] = useState(true);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const { data: refundable } = useRefundableQuery(order.id);
  const orderAction = useOrderActionMutation();
  const createRefund = useCreateRefundMutation();

  const amount = order.refund_summary?.base_refundable_money_object.display ?? '';
  const provider = order.payment_provider_name ?? order.payment_provider ?? '';

  const handleConfirm = async () => {
    const payload = shouldRefund && refundable ? buildRemainingPayload(refundable) : null;
    setIsSubmitting(true);

    try {
      await orderAction.mutateAsync({ id: order.id, action: ORDER_ACTIONS.CANCEL_ORDER });
    } catch {
      setIsSubmitting(false);
      return;
    }

    if (payload) {
      await createRefund
        .mutateAsync({ orderId: order.id, data: payload })
        .catch(toastMutationError);
    }

    onClose();
  };

  return (
    <Dialog
      open
      onOpenChange={(open) => {
        if (!open && !isSubmitting) {
          onClose();
        }
      }}
    >
      <DialogContent cssOverride={{ width: '440px' }}>
        <DialogHeader>
          <DialogTitle>
            {sprintf(
              /* translators: %s: order number */
              __('Cancel order #%s?', 'kirki-ecommerce'),
              order.order_number?.replace(/^#/, '') ?? '',
            )}
          </DialogTitle>
          <DialogCloseButton />
        </DialogHeader>
        <DialogBody cssOverride={{ rowGap: theme.spacing[3], paddingBlock: theme.spacing[3] }}>
          <DialogDescription>
            {__(
              'The items go back in stock. The cancellation email follows its setting.',
              'kirki-ecommerce',
            )}
          </DialogDescription>
          <Checkbox
            checked={shouldRefund}
            onChange={setShouldRefund}
            label={sprintf(
              order.payment_provider_is_offline
                ? /* translators: %1$s: amount, %2$s: payment method */
                  __('Refund %1$s (pay back by %2$s)', 'kirki-ecommerce')
                : /* translators: %1$s: amount, %2$s: payment provider */
                  __('Refund %1$s to %2$s', 'kirki-ecommerce'),
              amount,
              provider,
            )}
          />
        </DialogBody>
        <DialogFooter>
          <Button variant="outline" disabled={isSubmitting} onClick={onClose}>
            {__('Keep order', 'kirki-ecommerce')}
          </Button>
          <Button
            variant="destructive"
            loading={isSubmitting}
            disabled={isSubmitting || (shouldRefund && !refundable)}
            onClick={() => void handleConfirm()}
          >
            {__('Cancel order', 'kirki-ecommerce')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
};

CancelOrderDialog.displayName = 'CancelOrderDialog';

export default CancelOrderDialog;
