import { useState } from 'react';
import { useNavigate, useParams } from 'react-router';

import ActionGroup from '@/components/ui/action-group';
import Badge from '@/components/ui/badge';
import Button from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import Flex from '@/components/ui/flex';
import { Form } from '@/components/ui/form';
import { Page, PAGE_HEADING_HEIGHT, PageContent, PageHeading } from '@/components/ui/page';
import QueryErrorState from '@/components/ui/query-error-state';
import Text from '@/components/ui/text';
import { RouteConfig } from '@/config/route-config';
import FlagCard from '@/features/orders/components/order-details/flag-card';
import ItemsTable from '@/features/orders/components/order-details/items-table';
import MarkAsPaidDialog from '@/features/orders/components/order-details/mark-as-paid-dialog';
import MarkAsShippedDialog from '@/features/orders/components/order-details/mark-as-shipped-dialog';
import RefreshPaymentButton from '@/features/orders/components/order-details/refresh-payment-button';
import CancelOrderDialog from '@/features/orders/components/order-details/refund/cancel-order-dialog';
import RefundDialog from '@/features/orders/components/order-details/refund/refund-dialog';
import RefundList from '@/features/orders/components/order-details/refund/refund-list';
import TakeActionCard from '@/features/orders/components/order-details/take-action-card';
import Timeline from '@/features/orders/components/order-details/timeline';
import CustomerCard from '@/features/orders/components/order-form/customer-card';
import NotesCard from '@/features/orders/components/order-form/notes-card';
import PaymentSummaryCard from '@/features/orders/components/order-form/payment-summary-card';
import { OrderActionProvider } from '@/features/orders/contexts/order-action-context';
import { OrderDetailsProvider } from '@/features/orders/contexts/order-details-context';
import { useOrderAction } from '@/features/orders/hooks/use-order-action';
import { useOrderDetails } from '@/features/orders/hooks/use-order-details';
import { getActionLabel } from '@/features/orders/lib/order-actions';
import { canRefund } from '@/features/orders/lib/refund';
import OrderDetailsSkeleton from '@/features/orders/skeletons/order-details-skeleton';
import { ShowMoreIcon } from '@/icons/common';
import { theme } from '@/theme';
import { cardStyles } from '@/theme/card-styles';
import { defineStyles, mergeCss } from '@/theme/mixins';
import { isDefined } from '@/utils/object';
import { __, sprintf } from '@/wpi18n';

const OrderDetailsContent = () => {
  const navigate = useNavigate();

  const handleBack = () => {
    void navigate(-1);
  };

  const {
    order,
    isLoading,
    isError,
    isFetching,
    refetch,
    form,
    paymentBadge,
    fulfillmentBadge,
    isSaving,
    handleSaveOrder,
  } = useOrderDetails();

  const {
    orderActions,
    paymentActions,
    isActionPending,
    isMarkAsPaidDialogOpen,
    isMarkAsShippedDialogOpen,
    isCancelDialogOpen,
    setIsCancelDialogOpen,
    handleAction,
  } = useOrderAction();
  const [isRefundDialogOpen, setIsRefundDialogOpen] = useState(false);

  if (isLoading) {
    return <OrderDetailsSkeleton />;
  }

  if (isError || !order || !paymentBadge || !fulfillmentBadge) {
    return (
      <Page containerSize="xl">
        <PageHeading sticky text={__('Order', 'kirki-ecommerce')} hasBack onBack={handleBack} />
        <PageContent>
          <QueryErrorState onRetry={refetch} isRetrying={isFetching} />
        </PageContent>
      </Page>
    );
  }

  return (
    <Page containerSize="xl">
      <Form {...form}>
        <PageHeading
          sticky
          text={sprintf(
            /* translators: %s: order number */
            __('Order %s', 'kirki-ecommerce'),
            order.order_number ?? '',
          )}
          actions={
            <>
              {order.is_editable && (
                <Button
                  variant="tertiary"
                  onClick={() =>
                    void navigate(RouteConfig.Orders.get('OrderEdit').buildLink({ id: order.id }))
                  }
                >
                  {__('Edit', 'kirki-ecommerce')}
                </Button>
              )}
              {orderActions.length > 0 && (
                <DropdownMenu>
                  <DropdownMenuTrigger asChild>
                    <Button
                      variant="tertiary"
                      size="icon"
                      aria-label={__('More options', 'kirki-ecommerce')}
                    >
                      <ShowMoreIcon />
                    </Button>
                  </DropdownMenuTrigger>
                  <DropdownMenuContent align="end">
                    {orderActions.map((action) => (
                      <DropdownMenuItem key={action} onSelect={() => handleAction(action)}>
                        {getActionLabel(action, order)}
                      </DropdownMenuItem>
                    ))}
                  </DropdownMenuContent>
                </DropdownMenu>
              )}
            </>
          }
          hasBack
          onBack={handleBack}
        >
          <Flex gap={1}>
            <Badge variant={paymentBadge.variant}>{paymentBadge.text}</Badge>
            <Badge variant={fulfillmentBadge.variant}>{fulfillmentBadge.text}</Badge>
            {isDefined(order.archived_at) && Boolean(order.archived_at) && (
              <Badge variant="destructive">{__('Archived', 'kirki-ecommerce')}</Badge>
            )}
          </Flex>
        </PageHeading>
        <PageContent>
          <Flex gap={4}>
            <Flex direction="column" gap={4} cssOverride={{ width: '70%' }}>
              <Card cssOverride={{ gap: theme.spacing[2] }}>
                <CardHeader>
                  <CardTitle>
                    <Text variant="heading6" weight="semibold">
                      {sprintf(
                        /* translators: %s: number of items */
                        __('Items (%s)', 'kirki-ecommerce'),
                        order.items_count,
                      )}
                    </Text>
                  </CardTitle>
                </CardHeader>
                <CardContent>
                  <Card cssOverride={mergeCss(cardStyles.innerCard, { overflow: 'hidden' })}>
                    <CardContent cssOverride={styles.zeroPadding}>
                      <ItemsTable items={order.items} />
                    </CardContent>
                  </Card>
                </CardContent>
              </Card>

              <PaymentSummaryCard
                totals={order.totals}
                coupons={order.coupons}
                taxLines={order.tax_lines}
                itemsCount={order.items_count}
                shippingMethodName={order.shipping_method_name}
                isTaxInclusive={order.is_tax_inclusive}
                badge={
                  <>
                    <Badge variant={paymentBadge.variant}>{paymentBadge.text}</Badge>
                    <RefreshPaymentButton order={order} />
                  </>
                }
                refunds={
                  order.refunds.some((refund) => refund.status !== 'cancelled') && (
                    <RefundList order={order} />
                  )
                }
                actions={
                  (paymentActions.length > 0 || canRefund(order)) && (
                    <ActionGroup>
                      {canRefund(order) && (
                        <Button variant="secondary" onClick={() => setIsRefundDialogOpen(true)}>
                          {__('Refund', 'kirki-ecommerce')}
                        </Button>
                      )}
                      {paymentActions.map((action) => (
                        <Button
                          key={action}
                          variant="secondary"
                          disabled={isActionPending}
                          onClick={() => handleAction(action)}
                        >
                          {getActionLabel(action, order)}
                        </Button>
                      ))}
                    </ActionGroup>
                  )
                }
              />

              <Timeline orderId={order.id} />
            </Flex>

            <Flex
              direction="column"
              gap={4}
              cssOverride={{
                width: '30%',
                position: 'sticky',
                top: `calc(${PAGE_HEADING_HEIGHT} + ${theme.spacing[8]})`,
                alignSelf: 'flex-start',
              }}
            >
              <TakeActionCard />

              <CustomerCard isGuest={order.is_guest} mode="view" order={order} />

              <FlagCard onSave={() => void handleSaveOrder('flags')} />

              <NotesCard
                mode="edit"
                onSave={() => handleSaveOrder('order_notes')}
                isSaving={isSaving}
              />
            </Flex>
          </Flex>
        </PageContent>

        {isMarkAsShippedDialogOpen && <MarkAsShippedDialog />}

        {isMarkAsPaidDialogOpen && <MarkAsPaidDialog />}
      </Form>

      {isRefundDialogOpen && (
        <RefundDialog order={order} onClose={() => setIsRefundDialogOpen(false)} />
      )}

      {isCancelDialogOpen && (
        <CancelOrderDialog order={order} onClose={() => setIsCancelDialogOpen(false)} />
      )}
    </Page>
  );
};

OrderDetailsContent.displayName = 'OrderDetailsContent';

const OrderDetails = () => {
  const { id } = useParams();

  return (
    <OrderDetailsProvider orderId={id}>
      <OrderActionProvider>
        <OrderDetailsContent />
      </OrderActionProvider>
    </OrderDetailsProvider>
  );
};

OrderDetails.displayName = 'OrderDetails';

export default OrderDetails;

const styles = defineStyles({
  zeroPadding: {
    padding: theme.spacing[0],
  },
});
