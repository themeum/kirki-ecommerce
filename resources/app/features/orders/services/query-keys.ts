import type { OrderCalculationRequestPayload } from '@/features/orders/schemas/forms/order-form';
import type { OrderListFilter } from '@/features/orders/types';
import type { ListParams } from '@/types/list-state';

const orderKeys = {
  all: ['Orders'] as const,
  lists: () => [...orderKeys.all, 'list'] as const,
  list: (params?: ListParams<OrderListFilter>) => [...orderKeys.lists(), params] as const,
  details: () => [...orderKeys.all, 'detail'] as const,
  detail: (id: string | number) => [...orderKeys.details(), String(id)] as const,
  editInfo: (id: string | number) => [...orderKeys.all, String(id), 'edit'] as const,
  calculation: (payload?: OrderCalculationRequestPayload) =>
    [...orderKeys.all, 'calculation', payload] as const,
  activities: (orderId: string | number) =>
    [...orderKeys.all, 'activities', String(orderId)] as const,
  activity: (orderId: string | number, activityId: string | number) =>
    [...orderKeys.activities(orderId), String(orderId), String(activityId)] as const,
  shippingMethods: () => [...orderKeys.all, 'shipping-methods'] as const,
  shippingCarriers: (orderId: string | number) =>
    [...orderKeys.detail(orderId), 'shipping-carriers'] as const,
  lastUsedShippingCarrier: () => [...orderKeys.all, 'last-used-shipping-carrier'] as const,
  refundable: (orderId: string | number) => [...orderKeys.detail(orderId), 'refundable'] as const,
};

export { orderKeys };
