import { RefreshCw } from 'lucide-react';

import Button from '@/components/ui/button';
import { hasPendingRefund } from '@/features/orders/lib/refund';
import type { Order } from '@/features/orders/schemas/catalog/order';
import { useRefreshOrder } from '@/features/orders/services/refund';
import { __ } from '@/wpi18n';

type RefreshPaymentButtonProps = {
  order: Order;
};

const RefreshPaymentButton = ({ order }: RefreshPaymentButtonProps) => {
  const { isRefreshing, refresh } = useRefreshOrder(order.id);

  if (order.payment_provider_is_offline !== false || !hasPendingRefund(order)) {
    return null;
  }

  return (
    <Button
      variant="ghost"
      size="icon-xs"
      aria-label={__('Refresh payment status', 'kirki-ecommerce')}
      loading={isRefreshing}
      onClick={refresh}
    >
      <RefreshCw aria-hidden="true" />
    </Button>
  );
};

RefreshPaymentButton.displayName = 'RefreshPaymentButton';

export default RefreshPaymentButton;
