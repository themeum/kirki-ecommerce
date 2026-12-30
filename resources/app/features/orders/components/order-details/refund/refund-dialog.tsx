import { type FormEvent, type ReactNode, useEffect, useId, useRef, useState } from 'react';

import Button from '@/components/ui/button';
import Checkbox from '@/components/ui/checkbox';
import {
  Dialog,
  DialogBody,
  DialogCloseButton,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import Input from '@/components/ui/input';
import Spinner from '@/components/ui/spinner';
import Text from '@/components/ui/text';
import RefundItems from '@/features/orders/components/order-details/refund/refund-items';
import RefundReason from '@/features/orders/components/order-details/refund/refund-reason';
import {
  buildRefundReason,
  buildSelectionPayload,
  getRefundAmounts,
  getShippingRefundNote,
  parseRefundAmount,
  type RefundRequestPayload,
} from '@/features/orders/lib/refund';
import type { Order, Refundable } from '@/features/orders/schemas/catalog/order';
import { useCreateRefundMutation, useRefundableQuery } from '@/features/orders/services/refund';
import { getFractionDigits, useFormatCurrency } from '@/hooks/use-base-currency';
import { getErrorMessage } from '@/services/helpers';
import { theme } from '@/theme';
import { defineStyles, scoped } from '@/theme/mixins';
import { __, sprintf } from '@/wpi18n';

type RefundDialogProps = {
  order: Order;
  onClose: () => void;
};

type RefundFormProps = RefundDialogProps & {
  refundable: Refundable;
};

type RefundHeaderProps = {
  title: string;
  back?: ReactNode;
  meta?: string;
};

const RefundHeader = ({ title, back, meta }: RefundHeaderProps) => {
  return (
    <DialogHeader cssOverride={{ ...styles.header, ...(back ? styles.headerStart : {}) }}>
      <div>
        {back}
        <DialogTitle cssOverride={styles.title}>{title}</DialogTitle>
        {meta && <p css={scoped(styles.meta)}>{meta}</p>}
      </div>
      <DialogCloseButton
        cssOverride={{ ...styles.close, ...(back ? styles.closeStart : {}) }}
      />
    </DialogHeader>
  );
};

RefundHeader.displayName = 'RefundHeader';

const getDialogTitle = (order: Order): string => {
  return sprintf(
    /* translators: %s: order number */
    __('Refund #%s', 'kirki-ecommerce'),
    order.order_number?.replace(/^#/, '') ?? '',
  );
};

const RefundForm = ({ order, refundable, onClose }: RefundFormProps) => {
  const [isAmountMode, setIsAmountMode] = useState(false);
  const [isListOpen, setIsListOpen] = useState(true);
  const [quantities, setQuantities] = useState<Record<number, number>>(() =>
    Object.fromEntries(
      refundable.items.map((item) => [item.order_item_id, item.refundable_quantity]),
    ),
  );
  const [isShippingChosen, setIsShippingChosen] = useState(false);
  const [shouldRestock, setShouldRestock] = useState(true);
  const [reason, setReason] = useState('');
  const [note, setNote] = useState('');
  const [amountText, setAmountText] = useState('');
  const isSubmitting = useRef(false);
  const amountId = useId();
  const amountErrorId = useId();
  const amountRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (isAmountMode) {
      amountRef.current?.focus();
    }
  }, [isAmountMode]);

  const refundableMoney = refundable.base_refundable_money_object;
  const formatAmount = useFormatCurrency(refundableMoney.currency);
  const decimals = getFractionDigits(refundableMoney.currency.code);
  const refunded = Number(refundable.base_refunded_money_object.raw);
  const pending = Number(refundable.base_pending_money_object.raw);
  const shippingTotal = refundable.shipping.base_total_money_object;

  const isShippingSelected = refundable.shipping.is_refundable && isShippingChosen;
  const selection = buildSelectionPayload(quantities, isShippingSelected);
  const hasSelectedItems = !!selection?.items.length;
  const isRestockSelected = hasSelectedItems && shouldRestock;

  const handleQuantitiesChange = (next: Record<number, number>) => {
    setQuantities(next);

    if (Object.values(next).every((quantity) => quantity === 0)) {
      setShouldRestock(true);
    }
  };

  const amounts = selection ? getRefundAmounts(refundable, selection, decimals) : null;
  const total = amounts ? formatAmount(amounts.total) : null;
  const lineAmounts = Object.fromEntries(
    Object.entries(amounts?.items ?? {}).map(([id, value]) => [id, formatAmount(value)]),
  );

  const amount = parseRefundAmount(amountText, decimals);
  const isAmountValid = amount !== null && amount <= Number(refundableMoney.raw);
  const amountError =
    amountText && !isAmountValid
      ? sprintf(
          /* translators: %s: refundable amount */
          __('Enter an amount up to %s.', 'kirki-ecommerce'),
          refundableMoney.display,
        )
      : '';

  const createRefund = useCreateRefundMutation();
  const hasTotal = !!amounts && amounts.total > 0;
  const isNoteMissing = reason === 'other' && !note.trim();
  const canSubmit = !isNoteMissing && (isAmountMode ? isAmountValid : hasTotal);

  let submitTotal: string | null = hasTotal ? total : null;

  if (isAmountMode) {
    submitTotal = isAmountValid ? formatAmount(amount) : null;
  }

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();

    if (!canSubmit || isSubmitting.current) {
      return;
    }

    const refundReason = buildRefundReason(reason, note);
    const data: RefundRequestPayload = isAmountMode
      ? { base_amount: amount!, ...refundReason }
      : {
          ...selection!,
          should_restock: refundable.can_restock && isRestockSelected,
          ...refundReason,
        };

    isSubmitting.current = true;
    createRefund.mutate(
      { orderId: order.id, data },
      {
        onSuccess: onClose,
        onSettled: () => {
          isSubmitting.current = false;
        },
      },
    );
  };

  const getInfoText = () => {
    if (pending === 0) {
      return sprintf(
        /* translators: %1$s: refunded amount, %2$s: refundable amount */
        __('%1$s is already refunded. You can refund up to %2$s more.', 'kirki-ecommerce'),
        formatAmount(refunded),
        refundableMoney.display,
      );
    }

    const format = order.payment_provider_is_offline
      ? /* translators: %1$s: refunded amount, %2$s: pending amount, %3$s: refundable amount */
        __(
          '%1$s is already refunded (%2$s still pending). You can refund up to %3$s more.',
          'kirki-ecommerce',
        )
      : /* translators: %1$s: refunded amount, %2$s: processing amount, %3$s: refundable amount */
        __(
          '%1$s is already refunded (%2$s still processing). You can refund up to %3$s more.',
          'kirki-ecommerce',
        );

    return sprintf(
      format,
      formatAmount(refunded + pending),
      refundable.base_pending_money_object.display,
      refundableMoney.display,
    );
  };

  return (
    <>
      {isAmountMode ? (
        <RefundHeader
          title={__('Refund an amount', 'kirki-ecommerce')}
          meta={sprintf(
            /* translators: %s: refundable amount */
            __('Up to %s', 'kirki-ecommerce'),
            refundableMoney.display,
          )}
          back={
            <Button
              variant="link"
              type="button"
              cssOverride={styles.back}
              onClick={() => setIsAmountMode(false)}
            >
              {__('‹ Back to items', 'kirki-ecommerce')}
            </Button>
          }
        />
      ) : (
        <RefundHeader title={getDialogTitle(order)} />
      )}
      <form onSubmit={handleSubmit} noValidate>
        <DialogBody cssOverride={styles.body}>
          {!isAmountMode && refunded + pending > 0 && (
            <p css={scoped(styles.info)}>{getInfoText()}</p>
          )}

          {isAmountMode ? (
            <div css={scoped(styles.field)}>
              <label htmlFor={amountId} css={scoped(styles.label)}>
                {__('Amount', 'kirki-ecommerce')}
              </label>
              <Input
                id={amountId}
                ref={amountRef}
                inputMode="decimal"
                autoComplete="off"
                placeholder="0.00"
                value={amountText}
                error={!!amountError}
                aria-invalid={!!amountError}
                aria-describedby={amountError ? amountErrorId : undefined}
                cssOverride={styles.amountInput}
                onChange={(event) => setAmountText(event.target.value)}
              />
              {amountError && (
                <span id={amountErrorId} css={scoped(styles.fieldError)} role="alert">
                  {amountError}
                </span>
              )}
            </div>
          ) : (
            <RefundItems
              isOpen={isListOpen}
              onOpenChange={setIsListOpen}
              items={refundable.items}
              quantities={quantities}
              onQuantitiesChange={handleQuantitiesChange}
              lineAmounts={lineAmounts}
              isShippingRefundable={refundable.shipping.is_refundable}
              isShippingSelected={isShippingSelected}
              onShippingChange={setIsShippingChosen}
              shippingAmount={formatAmount(amounts?.shipping ?? 0)}
              shippingNote={getShippingRefundNote(order, Number(shippingTotal.raw))}
              total={total}
            />
          )}

          <RefundReason
            reason={reason}
            note={note}
            onReasonChange={setReason}
            onNoteChange={setNote}
          />

          {!isAmountMode && refundable.can_restock && (
            <Checkbox
              label={__('Restock items', 'kirki-ecommerce')}
              checked={isRestockSelected}
              disabled={!hasSelectedItems}
              onChange={setShouldRestock}
            />
          )}

          {createRefund.error && (
            <Text variant="small" color="critical" role="alert">
              {getErrorMessage(createRefund.error)}
            </Text>
          )}
        </DialogBody>
        <DialogFooter cssOverride={styles.footer}>
          {!isAmountMode && (
            <Button
              variant="link"
              type="button"
              cssOverride={styles.switchLink}
              onClick={() => setIsAmountMode(true)}
            >
              {__('Refund an amount instead', 'kirki-ecommerce')}
            </Button>
          )}
          <Button variant="outline" type="button" onClick={onClose}>
            {__('Cancel', 'kirki-ecommerce')}
          </Button>
          <Button
            variant="primary"
            type="submit"
            disabled={!canSubmit || createRefund.isPending}
            loading={createRefund.isPending}
          >
            {submitTotal
              ? sprintf(
                  /* translators: %s: refund amount */
                  __('Refund %s', 'kirki-ecommerce'),
                  submitTotal,
                )
              : __('Refund', 'kirki-ecommerce')}
          </Button>
        </DialogFooter>
      </form>
    </>
  );
};

RefundForm.displayName = 'RefundForm';

const RefundDialog = ({ order, onClose }: RefundDialogProps) => {
  const { data: refundable, error } = useRefundableQuery(order.id);

  return (
    <Dialog
      open
      onOpenChange={(open) => {
        if (!open) {
          onClose();
        }
      }}
    >
      <DialogContent
        cssOverride={styles.content}
        overlayCssOverride={styles.overlay}
        aria-describedby={undefined}
      >
        {refundable ? (
          <RefundForm order={order} refundable={refundable} onClose={onClose} />
        ) : (
          <>
            <RefundHeader title={getDialogTitle(order)} />
            <DialogBody cssOverride={styles.loading}>
              {error ? (
                <Text variant="small" color="critical" role="alert">
                  {getErrorMessage(error)}
                </Text>
              ) : (
                <Spinner />
              )}
            </DialogBody>
          </>
        )}
      </DialogContent>
    </Dialog>
  );
};

RefundDialog.displayName = 'RefundDialog';

export default RefundDialog;

const styles = defineStyles({
  overlay: {
    background: 'rgba(0, 0, 0, 0.45)',
    backdropFilter: 'none',
    WebkitBackdropFilter: 'none',
  },
  content: {
    width: '500px',
    rowGap: '14px',
  },
  header: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    columnGap: theme.spacing[3],
    minHeight: theme.spacing[8],
    padding: `18px ${theme.spacing[5]} 0`,
    paddingRight: theme.spacing[5],
    borderBottom: 'none',
  },
  headerStart: {
    alignItems: 'flex-start',
  },
  title: {
    fontSize: '15px',
    fontWeight: 500,
    lineHeight: theme.spacing[6],
  },
  meta: {
    ...theme.typography.small(),
    margin: '2px 0 0',
    color: theme.colors.text.subdued,
  },
  back: {
    ...theme.typography.small('medium'),
    display: 'flex',
    height: 'auto',
    padding: 0,
    marginBottom: theme.spacing[1],
    color: theme.colors.text.emphasis,
  },
  close: {
    position: 'static',
    flexShrink: 0,
    width: theme.spacing[8],
    height: theme.spacing[8],
    marginRight: `-${theme.spacing[2]}`,
    color: theme.colors.text.subdued,
  },
  closeStart: {
    marginTop: `-${theme.spacing[1]}`,
  },
  body: {
    rowGap: '14px',
    padding: `2px ${theme.spacing[5]}`,
  },
  loading: {
    alignItems: 'center',
    justifyContent: 'center',
    minHeight: '160px',
    paddingBottom: theme.spacing[4],
  },
  info: {
    ...theme.typography.small(),
    margin: 0,
    padding: `${theme.spacing[2]} 10px`,
    borderRadius: theme.radius.lg,
    backgroundColor: theme.colors.background.surfaceAlt,
  },
  field: {
    display: 'grid',
    gap: theme.spacing[1],
  },
  label: {
    ...theme.typography.tiny(),
    color: theme.colors.text.subdued,
  },
  amountInput: {
    height: theme.spacing[9],
  },
  fieldError: {
    ...theme.typography.tiny(),
    color: theme.colors.text.critical,
  },
  footer: {
    flexWrap: 'wrap',
    gap: theme.spacing[2],
    margin: `14px ${theme.spacing[5]} 0`,
    padding: `14px 0 ${theme.spacing[4]}`,
    borderTop: `1px solid ${theme.colors.border.default}`,
  },
  switchLink: {
    ...theme.typography.small('medium'),
    marginRight: 'auto',
    paddingInline: theme.spacing[1],
    color: theme.colors.text.subdued,
    '&:hover, &:focus-visible': {
      color: theme.colors.text.emphasis,
    },
  },
});
