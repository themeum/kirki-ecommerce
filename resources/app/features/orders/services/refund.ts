import {
  type QueryClient,
  useIsFetching,
  useMutation,
  useQuery,
  useQueryClient,
} from '@tanstack/react-query';

import { endpoints } from '@/config/endpoints';
import type { RefundRequestPayload } from '@/features/orders/lib/refund';
import { OrderSchema, RefundableSchema } from '@/features/orders/schemas/catalog/order';
import { orderKeys } from '@/features/orders/services/query-keys';
import { apiClient } from '@/libs/api';
import {
  parseData,
  parseResponse,
  toastMutationError,
  toastMutationSuccess,
} from '@/services/helpers';

const getRefundable = (orderId: number) => {
  return apiClient
    .get(endpoints.ORDER_REFUNDABLE(orderId))
    .then((response) => parseData(RefundableSchema, response));
};

const createRefund = ({ orderId, data }: { orderId: number; data: RefundRequestPayload }) => {
  return apiClient
    .post(endpoints.ORDER_REFUNDS(orderId), data)
    .then((response) => parseResponse(OrderSchema, response));
};

const performRefundAction = ({
  orderId,
  refundId,
  action,
}: {
  orderId: number;
  refundId: number;
  action: 'complete' | 'cancel';
}) => {
  return apiClient
    .patch(endpoints.ORDER_REFUND_ACTION(orderId, refundId), { action })
    .then((response) => parseResponse(OrderSchema, response));
};

const invalidateOrder = (queryClient: QueryClient, orderId: number) => {
  void queryClient.invalidateQueries({ queryKey: orderKeys.lists() });
  void queryClient.invalidateQueries({ queryKey: orderKeys.detail(orderId) });
  void queryClient.invalidateQueries({ queryKey: orderKeys.editInfo(orderId) });
  void queryClient.invalidateQueries({ queryKey: orderKeys.activities(orderId) });
};

const useRefundableQuery = (orderId: number) => {
  return useQuery({
    queryKey: orderKeys.refundable(orderId),
    queryFn: () => getRefundable(orderId),
    gcTime: 0,
  });
};

const useRefreshOrder = (orderId: number) => {
  const queryClient = useQueryClient();
  const isRefreshing = useIsFetching({ queryKey: orderKeys.detail(orderId) }) > 0;

  return { isRefreshing, refresh: () => invalidateOrder(queryClient, orderId) };
};

const useCreateRefundMutation = () => {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: createRefund,
    onSuccess(response, variables) {
      toastMutationSuccess(response.message);
      invalidateOrder(queryClient, variables.orderId);
    },
  });
};

const useRefundActionMutation = () => {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: performRefundAction,
    onSuccess(response, variables) {
      toastMutationSuccess(response.message);
      invalidateOrder(queryClient, variables.orderId);
    },
    onError(error) {
      toastMutationError(error);
    },
  });
};

export {
  useCreateRefundMutation,
  useRefreshOrder,
  useRefundableQuery,
  useRefundActionMutation,
};
