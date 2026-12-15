import { z } from 'zod';

import { PaginatedDataSchema } from '@/schemas/shared/api';

const ReviewStatusSchema = z.enum(['pending', 'approved', 'hidden', 'spam']);

const ReviewReplySchema = z.object({
  id: z.number(),
  review_id: z.number(),
  content: z.string(),
  user_id: z.number().nullable(),
  author_name: z.string().nullable(),
  created_at: z.string().nullable(),
  updated_at: z.string().nullable(),
});

const ReviewSchema = z.object({
  id: z.number(),
  status: ReviewStatusSchema,
  rating: z.number(),
  title: z.string().nullable(),
  content: z.string().nullable(),
  is_verified: z.boolean(),
  order_item_id: z.number().nullable(),
  order: z.object({ id: z.number(), order_number: z.coerce.string() }).nullable(),
  product: z.object({ id: z.number(), title: z.string(), slug: z.string().nullable() }).nullable(),
  customer: z.object({
    name: z.string().nullable(),
    email: z.string().nullable(),
    user_id: z.number().nullable(),
  }),
  has_reply: z.boolean(),
  reply: ReviewReplySchema.nullable(),
  created_at: z.string().nullable(),
  updated_at: z.string().nullable(),
});

const ReviewStatusCountsSchema = z.object({
  all: z.number(),
  pending: z.number(),
  approved: z.number(),
  hidden: z.number(),
  spam: z.number(),
});

const ReviewListSchema = z.object({
  reviews: PaginatedDataSchema(ReviewSchema),
  counts: ReviewStatusCountsSchema,
});

const ReviewSummarySchema = z.object({
  count: z.number(),
  average: z.number().nullable(),
  breakdown: z.record(z.string(), z.number()),
  verified_count: z.number(),
  pending_count: z.number(),
  needs_reply_count: z.number(),
});

type Review = z.infer<typeof ReviewSchema>;
type ReviewList = z.infer<typeof ReviewListSchema>;
type ReviewStatusCounts = z.infer<typeof ReviewStatusCountsSchema>;

export type { Review, ReviewList, ReviewStatusCounts };

export { ReviewListSchema, ReviewReplySchema, ReviewSummarySchema };
