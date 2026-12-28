import { z } from 'zod';

import { prepareFormSchema, required } from '@/libs/zod';
import { __ } from '@/wpi18n';

const ReviewReplyFormShape = z.object({
  content: required(
    z
      .string()
      .trim()
      .max(1500, __('Keep the reply under 1500 characters', 'kirki-ecommerce'))
      .default(''),
    __('Write a reply first', 'kirki-ecommerce'),
  ),
});

const ReviewReplyFormSchema = prepareFormSchema(ReviewReplyFormShape).transform((values) => ({
  content: values.content,
}));

type ReviewReplyFormInput = z.input<typeof ReviewReplyFormSchema>;

type ReviewReplyFormPayload = z.output<typeof ReviewReplyFormSchema>;

export { type ReviewReplyFormInput, type ReviewReplyFormPayload, ReviewReplyFormSchema };
