import z from 'zod';

import type { CouponListItem } from '@/features/coupons/schemas/catalog/coupon';
import { CouponListItemSchema } from '@/features/coupons/schemas/catalog/coupon';
import { getStateLabel, isAddressFieldRequired } from '@/libs/address-rules';
import {
  isEmptyValue,
  nullishShape,
  prepareFormSchema,
  required,
  requiredWhen,
  stringOrNull,
} from '@/libs/zod';
import { __, sprintf } from '@/wpi18n';

/**
 * The country's own term for its subdivision, e.g. Prefecture for Japan.
 */
export const stateRequiredMessage = (country: unknown) => {
  return sprintf(
    /* translators: %s is the country's term for its subdivision, e.g. State, Prefecture, Emirate. */
    __('%s is required', 'kirki-ecommerce'),
    getStateLabel(country as string | null | undefined),
  );
};

/**
 * A field is demanded only when the selected country says it uses one - a
 * country with no subdivisions, or no postal codes, must not block the form
 * on a value it has none of.
 */
const addressFieldRequired = (country: unknown, field: 'state' | 'postal_code', value: unknown) => {
  return isAddressFieldRequired(country as string | null | undefined, field) && isEmptyValue(value);
};

const OrderFormShape = prepareFormSchema(
  z.object({
    items: z.array(
      z.object({
        id: z.number().nullish(),
        variant_id: z.number().nullish(),
        quantity: z.number(),
      }),
    ),
    order_id: z.number().nullish(),
    currency_code: stringOrNull(),
    coupon_codes: z.array(CouponListItemSchema).default([]),
    excluded_coupon_codes: z.array(CouponListItemSchema).default([]),
    customer_id: requiredWhen(
      z.number().nullish(),
      (values) => isEmptyValue(values.order_id) && isEmptyValue(values.customer_id),
      __('Customer is required', 'kirki-ecommerce'),
    ),
    customer_first_name: required(z.string(), __('First name is required', 'kirki-ecommerce')),
    customer_last_name: required(z.string(), __('Last name is required', 'kirki-ecommerce')),
    customer_email: stringOrNull(),
    customer_phone: stringOrNull(),
    consents: z.array(z.string()).nullish(),

    payment_provider: stringOrNull(),
    shipping_method: required(z.string(), __('Shipping method is required', 'kirki-ecommerce')),

    shipping_first_name: required(z.string(), __('First name is required', 'kirki-ecommerce')),
    shipping_last_name: required(z.string(), __('Last name is required', 'kirki-ecommerce')),
    shipping_address_line1: required(z.string(), __('Address is required', 'kirki-ecommerce')),
    shipping_address_line2: stringOrNull(),
    shipping_city: required(z.string(), __('City is required', 'kirki-ecommerce')),
    shipping_state: requiredWhen(
      z.string().nullish(),
      (values) => addressFieldRequired(values.shipping_country, 'state', values.shipping_state),
      (values) => stateRequiredMessage(values.shipping_country),
    ),
    shipping_postal_code: requiredWhen(
      z.string().nullish(),
      (values) =>
        addressFieldRequired(values.shipping_country, 'postal_code', values.shipping_postal_code),
      __('Postal code is required', 'kirki-ecommerce'),
    ),
    shipping_country: required(z.string(), __('Country is required', 'kirki-ecommerce')),
    shipping_phone: stringOrNull(),
    shipping_email: stringOrNull(),
    shipping_company: stringOrNull(),

    is_billing_same_as_shipping: z.boolean().nullish().default(false),
    billing_first_name: requiredWhen(
      z.string().nullish(),
      (values) => !values.is_billing_same_as_shipping && isEmptyValue(values.billing_first_name),
      __('First name is required', 'kirki-ecommerce'),
    ),
    billing_last_name: requiredWhen(
      z.string().nullish(),
      (values) => !values.is_billing_same_as_shipping && isEmptyValue(values.billing_last_name),
      __('Last name is required', 'kirki-ecommerce'),
    ),
    billing_address_line1: requiredWhen(
      z.string().nullish(),
      (values) => !values.is_billing_same_as_shipping && isEmptyValue(values.billing_address_line1),
      __('Address is required', 'kirki-ecommerce'),
    ),
    billing_address_line2: stringOrNull(),
    billing_city: requiredWhen(
      z.string().nullish(),
      (values) => !values.is_billing_same_as_shipping && isEmptyValue(values.billing_city),
      __('City is required', 'kirki-ecommerce'),
    ),
    billing_state: requiredWhen(
      z.string().nullish(),
      (values) =>
        !values.is_billing_same_as_shipping &&
        addressFieldRequired(values.billing_country, 'state', values.billing_state),
      (values) => stateRequiredMessage(values.billing_country),
    ),
    billing_postal_code: requiredWhen(
      z.string().nullish(),
      (values) =>
        !values.is_billing_same_as_shipping &&
        addressFieldRequired(values.billing_country, 'postal_code', values.billing_postal_code),
      __('Postal code is required', 'kirki-ecommerce'),
    ),
    billing_country: requiredWhen(
      z.string().nullish(),
      (values) => !values.is_billing_same_as_shipping && isEmptyValue(values.billing_country),
      __('Country is required', 'kirki-ecommerce'),
    ),
    billing_phone: stringOrNull(),
    billing_email: stringOrNull(),
    billing_company: stringOrNull(),

    order_notes: stringOrNull(),
    flags: z.array(z.string()).nullish(),
    is_manual: z.boolean().default(true),
  }),
);

const blankToNull = (value?: string | null) => (isEmptyValue(value) ? null : (value ?? null));

const buildBillingFields = (values: z.output<typeof OrderFormShape>) => {
  if (values.is_billing_same_as_shipping) {
    return {
      billing_first_name: values.shipping_first_name ?? null,
      billing_last_name: values.shipping_last_name ?? null,
      billing_address_line1: values.shipping_address_line1 ?? null,
      billing_address_line2: values.shipping_address_line2 ?? null,
      billing_city: values.shipping_city ?? null,
      billing_state: blankToNull(values.shipping_state),
      billing_postal_code: blankToNull(values.shipping_postal_code),
      billing_country: values.shipping_country ?? null,
      billing_phone: values.shipping_phone ?? null,
      billing_email: values.shipping_email ?? null,
      billing_company: values.shipping_company ?? null,
    };
  }

  return {
    billing_first_name: values.billing_first_name ?? null,
    billing_last_name: values.billing_last_name ?? null,
    billing_address_line1: values.billing_address_line1 ?? null,
    billing_address_line2: values.billing_address_line2 ?? null,
    billing_city: values.billing_city ?? null,
    billing_state: blankToNull(values.billing_state),
    billing_postal_code: blankToNull(values.billing_postal_code),
    billing_country: values.billing_country ?? null,
    billing_phone: values.billing_phone ?? null,
    billing_email: values.billing_email ?? null,
    billing_company: values.billing_company ?? null,
  };
};

const toCouponCodes = (coupons: Pick<CouponListItem, 'code'>[]) => {
  return coupons.flatMap((coupon) => coupon.code?.trim() || []);
};

const toExcludedCouponCodes = (
  orderId: unknown,
  excludedCoupons: Pick<CouponListItem, 'code'>[] | null | undefined,
) => {
  if (!isEmptyValue(orderId)) {
    return {};
  }

  return { excluded_coupon_codes: toCouponCodes(excludedCoupons ?? []) };
};

const OrderFormSchema = OrderFormShape.transform((values) => ({
  customer_id: values.customer_id,
  customer_first_name: values.customer_first_name,
  customer_last_name: values.customer_last_name,
  customer_email: values.customer_email ?? null,
  customer_phone: values.customer_phone ?? null,
  items: values.items,

  currency_code: values.currency_code ?? null,
  coupon_codes: toCouponCodes(values.coupon_codes),
  ...toExcludedCouponCodes(values.order_id, values.excluded_coupon_codes),

  shipping_method: values.shipping_method,
  shipping_first_name: values.shipping_first_name,
  shipping_last_name: values.shipping_last_name,
  shipping_address_line1: values.shipping_address_line1,
  shipping_address_line2: values.shipping_address_line2 ?? null,
  shipping_city: values.shipping_city,
  shipping_state: blankToNull(values.shipping_state),
  shipping_postal_code: blankToNull(values.shipping_postal_code),
  shipping_country: values.shipping_country,
  shipping_phone: values.shipping_phone ?? null,
  shipping_email: values.shipping_email ?? null,
  shipping_company: values.shipping_company ?? null,

  is_billing_same_as_shipping: values.is_billing_same_as_shipping,
  ...buildBillingFields(values),

  order_notes: values.order_notes ?? null,
  flags: values.flags ?? null,
  is_manual: values.is_manual,
}));

const OrderCalculationRequestSchema = z
  .object(nullishShape(OrderFormShape))
  .transform((values) => ({
    order_id: values.order_id ?? null,
    customer_id: values.customer_id ?? null,
    items: values.items ?? [],

    currency_code: values.currency_code ?? null,
    coupon_codes: toCouponCodes(values.coupon_codes ?? []),
    ...toExcludedCouponCodes(values.order_id, values.excluded_coupon_codes),

    payment_provider: values.payment_provider ?? null,

    shipping_method: blankToNull(values.shipping_method),
    shipping_first_name: blankToNull(values.shipping_first_name),
    shipping_last_name: blankToNull(values.shipping_last_name),
    shipping_address_line1: blankToNull(values.shipping_address_line1),
    shipping_address_line2: values.shipping_address_line2 ?? null,
    shipping_city: blankToNull(values.shipping_city),
    shipping_state: blankToNull(values.shipping_state),
    shipping_postal_code: blankToNull(values.shipping_postal_code),
    shipping_country: blankToNull(values.shipping_country),
    shipping_phone: values.shipping_phone ?? null,
    shipping_email: values.shipping_email ?? null,
    shipping_company: values.shipping_company ?? null,

    billing_first_name: blankToNull(values.billing_first_name),
    billing_last_name: blankToNull(values.billing_last_name),
    billing_address_line1: blankToNull(values.billing_address_line1),
    billing_address_line2: values.billing_address_line2 ?? null,
    billing_city: blankToNull(values.billing_city),
    billing_state: blankToNull(values.billing_state),
    billing_postal_code: blankToNull(values.billing_postal_code),
    billing_country: blankToNull(values.billing_country),
    billing_phone: values.billing_phone ?? null,
    billing_email: values.billing_email ?? null,
    billing_company: values.billing_company ?? null,

    customer_first_name: blankToNull(values.customer_first_name),
    customer_last_name: blankToNull(values.customer_last_name),
    customer_email: values.customer_email ?? null,
    customer_phone: values.customer_phone ?? null,

    is_manual: values.is_manual,
  }));

type OrderFormInput = z.input<typeof OrderFormSchema>;
type OrderFormPayload = z.output<typeof OrderFormSchema>;
type OrderCalculationRequestPayload = z.output<typeof OrderCalculationRequestSchema>;

const OrderPartialFormSchema = z
  .object({
    order_notes: z.string().nullish(),
    flags: z.array(z.string()).nullish(),
  }).partial()
  .transform((values) => ({
    order_notes: values.order_notes,
    flags: values.flags,
  }));

type OrderPartialField = keyof z.input<typeof OrderPartialFormSchema>;

type OrderPartialFormInput = z.input<typeof OrderPartialFormSchema>;
type OrderPartialPayload = z.output<typeof OrderPartialFormSchema>;

export { OrderCalculationRequestSchema, OrderFormSchema, OrderPartialFormSchema };
export type {
  OrderCalculationRequestPayload,
  OrderFormInput,
  OrderFormPayload,
  OrderPartialField,
  OrderPartialFormInput,
  OrderPartialPayload,
};
