import { z } from 'zod';

import { numberOrNull, prepareFormSchema } from '@/libs/zod';

const ProductsSettingsFormShape = z.object({
  weight_unit: z.string().nullish().default('kg'),
  dimension_unit: z.string().nullish().default('m'),
  shop_page: numberOrNull(),
  is_enabled_reviews: z.boolean().default(false),
  review_permission: z.enum(['verified_buyers', 'logged_in']).default('verified_buyers'),
  is_review_before_publishing: z.boolean().default(true),
  low_stock_threshold: numberOrNull(),
});

export const ProductsSettingsFormSchema = prepareFormSchema(ProductsSettingsFormShape).transform(
  (values) => ({
    weight_unit: values.weight_unit || null,
    dimension_unit: values.dimension_unit || null,
    shop_page: values.shop_page,
    is_enabled_reviews: values.is_enabled_reviews,
    review_permission: values.review_permission,
    review_moderation: values.is_review_before_publishing ? 'manual' : 'auto',
    low_stock_threshold: values.low_stock_threshold,
  }),
);

export type ProductsSettingsFormInput = z.input<typeof ProductsSettingsFormSchema>;

export type ProductsSettingsFormPayload = z.output<typeof ProductsSettingsFormSchema>;
