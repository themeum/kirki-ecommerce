import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { endpoints } from '@/config/endpoints';
import { inventoryKeys } from '@/features/inventory';
import type { ProductListFilter } from '@/features/products';
import { productKeys } from '@/features/products';
import {
  ProductListItemSchema,
  ProductListItemWithVariantsSchema,
  ProductSchema,
} from '@/features/products/schemas/catalog/product';
import type { ProductFormPayload } from '@/features/products/schemas/forms/product-form';
import { apiClient } from '@/libs/api';
import { PaginatedDataSchema } from '@/schemas/shared/api';
import {
  getItemActionMessage,
  type NamedItemVariables,
  parseData,
  parseMessage,
  parseResponse,
  toastMutationError,
  toastMutationSuccess,
} from '@/services/helpers';
import type { BulkActionParams } from '@/types/api/result';
import type { ListParams } from '@/types/list-state';
import { __ } from '@/wpi18n';

const getProducts = (params: ListParams<ProductListFilter> = {}) => {
  return apiClient
    .get(endpoints.PRODUCTS, { params })
    .then((response) => parseData(PaginatedDataSchema(ProductListItemSchema), response));
};

const getProductsWithVariants = (params: ListParams<ProductListFilter> = {}) => {
  return apiClient
    .get(endpoints.PRODUCT_VARIANTS, { params })
    .then((response) =>
      parseData(PaginatedDataSchema(ProductListItemWithVariantsSchema), response),
    );
};

const getProduct = (id: string | number) => {
  return apiClient
    .get(endpoints.PRODUCT(id))
    .then((response) => parseData(ProductSchema, response));
};

const createProduct = (data: ProductFormPayload) => {
  return apiClient
    .post(endpoints.PRODUCTS, data)
    .then((response) => parseResponse(ProductSchema, response));
};

const updateProduct = ({ id, data }: { id: string | number; data: ProductFormPayload }) => {
  return apiClient
    .put(endpoints.PRODUCT(id), data)
    .then((response) => parseResponse(ProductSchema, response));
};

const duplicateProduct = (id: string | number) => {
  return apiClient
    .post(endpoints.PRODUCT_DUPLICATE(id))
    .then((response) => parseResponse(ProductSchema, response));
};

const deleteProduct = (id: string | number) => {
  return apiClient.delete(endpoints.PRODUCT(id)).then((response) => parseMessage(response));
};

const bulkDeleteProducts = ({
  action = 'delete',
  ids = [],
  params = {},
}: BulkActionParams<ProductListFilter> = {}) => {
  return apiClient
    .post(endpoints.PRODUCTS_BULK, { action, ids, ...params })
    .then((response) => parseMessage(response));
};

const bulkTrashProducts = ({
  action = 'trash',
  ids = [],
  params = {},
}: BulkActionParams<ProductListFilter> = {}) => {
  return apiClient
    .post(endpoints.PRODUCTS_BULK, { action, ids, ...params })
    .then((response) => parseMessage(response));
};

const bulkRestoreProducts = ({
  action = 'restore',
  ids = [],
  params = {},
}: BulkActionParams<ProductListFilter> = {}) => {
  return apiClient
    .post(endpoints.PRODUCTS_BULK, { action, ids, ...params })
    .then((response) => parseMessage(response));
};

const useProductsQuery = (params: ListParams<ProductListFilter> = {}, enabled = true) => {
  return useQuery({
    queryKey: productKeys.list(params),
    queryFn: () => getProducts(params),
    placeholderData: keepPreviousData,
    enabled,
  });
};

const useProductsWithVariantsQuery = (
  params: ListParams<ProductListFilter> = {},
  enabled = true,
) => {
  return useQuery({
    queryKey: productKeys.withVariantsList(params),
    queryFn: () => getProductsWithVariants(params),
    placeholderData: keepPreviousData,
    enabled,
  });
};

const useProductQuery = (id: string | number, enabled = true) => {
  return useQuery({
    queryKey: productKeys.detail(id),
    queryFn: () => getProduct(id),
    enabled: enabled && Boolean(id) && id !== 'create',
  });
};

const useCreateProductMutation = () => {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: createProduct,
    onSuccess(response) {
      toastMutationSuccess(response.message || __('Product created', 'kirki-ecommerce'));
      void queryClient.invalidateQueries({ queryKey: productKeys.lists() });
      void queryClient.invalidateQueries({ queryKey: productKeys.withVariantsLists() });
    },
  });
};

const useUpdateProductMutation = () => {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: updateProduct,
    onSuccess(response, variables) {
      toastMutationSuccess(response.message || __('Product updated', 'kirki-ecommerce'));
      void queryClient.invalidateQueries({ queryKey: productKeys.lists() });
      void queryClient.invalidateQueries({ queryKey: productKeys.withVariantsLists() });
      void queryClient.invalidateQueries({
        queryKey: productKeys.detail(variables.id),
      });
      void queryClient.invalidateQueries({ queryKey: inventoryKeys.all });
    },
  });
};

type ProductBulkVariables = BulkActionParams<ProductListFilter> & { name?: string | null };

const getSingleProductMessage = (
  action: 'moved-to-trash' | 'restored',
  { ids, name }: ProductBulkVariables,
) => {
  if (ids?.length !== 1) {
    return undefined;
  }
  return getItemActionMessage(action, name);
};

const useDuplicateProductMutation = () => {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id }: NamedItemVariables<string | number>) => duplicateProduct(id),
    onSuccess(response, { name }) {
      toastMutationSuccess(
        getItemActionMessage('duplicated', name) ||
          response.message ||
          __('Product duplicated', 'kirki-ecommerce'),
      );
      void queryClient.invalidateQueries({ queryKey: productKeys.lists() });
      void queryClient.invalidateQueries({ queryKey: productKeys.withVariantsLists() });
    },
    onError(error) {
      toastMutationError(error);
    },
  });
};

const useDeleteProductMutation = () => {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id }: NamedItemVariables<string | number>) => deleteProduct(id),
    onSuccess(response, { name }) {
      toastMutationSuccess(
        getItemActionMessage('deleted-permanently', name) ||
          response.message ||
          __('Product deleted permanently', 'kirki-ecommerce'),
      );
      void queryClient.invalidateQueries({ queryKey: productKeys.lists() });
      void queryClient.invalidateQueries({ queryKey: productKeys.withVariantsLists() });
      // Do not refetch now: the open Edit Product page would GET the deleted product (404).
      void queryClient.invalidateQueries({
        queryKey: productKeys.details(),
        refetchType: 'none',
      });
      void queryClient.invalidateQueries({ queryKey: inventoryKeys.all });
    },
    onError(error) {
      toastMutationError(error);
    },
  });
};

const useBulkDeleteProductsMutation = () => {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: bulkDeleteProducts,
    onSuccess(response) {
      toastMutationSuccess(
        response.message || __('Products deleted permanently', 'kirki-ecommerce'),
        { description: __('This cannot be undone.', 'kirki-ecommerce') },
      );
      void queryClient.invalidateQueries({ queryKey: productKeys.lists() });
      void queryClient.invalidateQueries({ queryKey: productKeys.withVariantsLists() });
      void queryClient.invalidateQueries({
        queryKey: productKeys.details(),
      });
      void queryClient.invalidateQueries({ queryKey: inventoryKeys.all });
    },
    onError(error) {
      toastMutationError(error);
    },
  });
};

const useBulkTrashProductsMutation = () => {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (variables: ProductBulkVariables) => bulkTrashProducts(variables),
    onSuccess(response, variables) {
      const message =
        getSingleProductMessage('moved-to-trash', variables) ||
        response.message ||
        __('Products moved to trash', 'kirki-ecommerce');
      toastMutationSuccess(message, {
        description: __('Restore them any time from the Trashed filter.', 'kirki-ecommerce'),
      });
      void queryClient.invalidateQueries({ queryKey: productKeys.lists() });
      void queryClient.invalidateQueries({ queryKey: productKeys.withVariantsLists() });
      void queryClient.invalidateQueries({
        queryKey: productKeys.details(),
      });
      void queryClient.invalidateQueries({ queryKey: inventoryKeys.all });
    },
    onError(error) {
      toastMutationError(error);
    },
  });
};

const useBulkRestoreProductsMutation = () => {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (variables: ProductBulkVariables) => bulkTrashProducts(variables),
    onSuccess(response, variables) {
      toastMutationSuccess(
        getSingleProductMessage('restored', variables) ||
          response.message ||
          __('Products restored', 'kirki-ecommerce'),
      );
      void queryClient.invalidateQueries({ queryKey: productKeys.lists() });
      void queryClient.invalidateQueries({ queryKey: productKeys.withVariantsLists() });
      void queryClient.invalidateQueries({
        queryKey: productKeys.details(),
      });
      void queryClient.invalidateQueries({ queryKey: inventoryKeys.all });
    },
    onError(error) {
      toastMutationError(error);
    },
  });
};

export {
  bulkDeleteProducts,
  bulkRestoreProducts,
  bulkTrashProducts,
  createProduct,
  deleteProduct,
  duplicateProduct,
  getProduct,
  getProducts,
  updateProduct,
  useBulkDeleteProductsMutation,
  useBulkRestoreProductsMutation,
  useBulkTrashProductsMutation,
  useCreateProductMutation,
  useDeleteProductMutation,
  useDuplicateProductMutation,
  useProductQuery,
  useProductsQuery,
  useProductsWithVariantsQuery,
  useUpdateProductMutation,
};
