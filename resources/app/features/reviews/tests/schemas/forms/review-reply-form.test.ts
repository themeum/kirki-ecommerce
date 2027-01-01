import { describe, expect, it } from 'vitest';

import { ReviewReplyFormSchema } from '@/features/reviews/schemas/forms/review-reply-form';

describe('ReviewReplyFormSchema', () => {
  it('sends the trimmed reply text', () => {
    expect(ReviewReplyFormSchema.parse({ content: '  Thank you for the review.  ' })).toEqual({
      content: 'Thank you for the review.',
    });
  });

  it('refuses an empty reply and a reply of only spaces', () => {
    expect(ReviewReplyFormSchema.safeParse({ content: '' }).success).toBe(false);
    expect(ReviewReplyFormSchema.safeParse({ content: '   ' }).success).toBe(false);
  });

  it('accepts 1500 characters and refuses 1501', () => {
    expect(ReviewReplyFormSchema.safeParse({ content: 'a'.repeat(1500) }).success).toBe(true);
    expect(ReviewReplyFormSchema.safeParse({ content: 'a'.repeat(1501) }).success).toBe(false);
  });
});
