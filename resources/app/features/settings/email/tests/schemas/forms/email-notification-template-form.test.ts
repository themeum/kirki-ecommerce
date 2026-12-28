import { describe, expect, it } from 'vitest';

import { EmailNotificationTemplateFormSchema } from '@/features/settings/email/schemas/forms/email-notification-template-form';

describe('EmailNotificationTemplateFormSchema', () => {
  it('produces the exact payload for a fully filled form', () => {
    const result = EmailNotificationTemplateFormSchema.parse({
      subject: 'Your order is confirmed',
      heading: 'Thank you for your order!',
      message: '<p>We are processing your order.</p>',
    });

    expect(result).toEqual({
      subject: 'Your order is confirmed',
      heading: 'Thank you for your order!',
      message: '<p>We are processing your order.</p>',
    });
  });

  it('falls back every field to an empty string when blank', () => {
    const result = EmailNotificationTemplateFormSchema.parse({
      subject: null,
      heading: null,
      message: null,
    });

    expect(result).toEqual({ subject: '', heading: '', message: '' });
  });

  const reviewRequest = {
    subject: 'How was your order?',
    heading: 'Tell us',
    message: '<p>Hi</p>',
    delay_value: 0,
    delay_unit: 'hours',
    is_reminder_enabled: true,
    reminder_days: 365,
  };

  it('sends the wait and the reminder of the review request', () => {
    expect(EmailNotificationTemplateFormSchema.parse(reviewRequest)).toEqual(reviewRequest);
  });

  it('leaves the wait and the reminder out of every other template', () => {
    const result = EmailNotificationTemplateFormSchema.parse({
      subject: 'Order shipped',
      heading: '',
      message: '',
      delay_value: undefined,
      delay_unit: undefined,
      is_reminder_enabled: undefined,
      reminder_days: undefined,
    });

    expect(Object.keys(result)).toEqual(['subject', 'heading', 'message']);
  });

  it.each([
    ['delay_value', -1],
    ['delay_value', 366],
    ['delay_value', 1.5],
    ['delay_value', undefined],
    ['reminder_days', 0],
    ['reminder_days', 366],
    ['reminder_days', undefined],
  ])('refuses %s = %s', (field, value) => {
    const result = EmailNotificationTemplateFormSchema.safeParse({
      ...reviewRequest,
      [field]: value,
    });

    expect(result.error?.issues.map((issue) => issue.path[0])).toEqual([field]);
  });

  it('accepts empty reminder days while the reminder is off', () => {
    const result = EmailNotificationTemplateFormSchema.safeParse({
      ...reviewRequest,
      is_reminder_enabled: false,
      reminder_days: undefined,
    });

    expect(result.success).toBe(true);
  });
});
