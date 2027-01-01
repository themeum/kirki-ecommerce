import { z } from 'zod';

import { isEmptyValue, prepareFormSchema, requiredWhen } from '@/libs/zod';
import { EmailNotificationSchema } from '@/schemas/catalog/settings';
import { __ } from '@/wpi18n';

const REQUIRED_MESSAGE = __('This field is required', 'kirki-ecommerce');

const EmailNotificationTemplateFormShape = EmailNotificationSchema.pick({
  subject: true,
  heading: true,
  message: true,
  delay_unit: true,
  is_reminder_enabled: true,
})
  .strip()
  .extend({
    delay_value: requiredWhen(
      z.number().int().min(0).max(365).nullish(),
      (values) => Boolean(values.delay_unit) && isEmptyValue(values.delay_value),
      REQUIRED_MESSAGE,
    ),
    reminder_days: requiredWhen(
      z.number().int().min(1).max(365).nullish(),
      (values) => Boolean(values.is_reminder_enabled) && isEmptyValue(values.reminder_days),
      REQUIRED_MESSAGE,
    ),
  });

/** Only the review request has a wait and a reminder, so the other templates keep their payload. */
export const EmailNotificationTemplateFormSchema = prepareFormSchema(
  EmailNotificationTemplateFormShape,
).transform((values) => ({
  subject: values.subject || '',
  heading: values.heading || '',
  message: values.message || '',
  ...(values.delay_unit
    ? {
        delay_value: values.delay_value,
        delay_unit: values.delay_unit,
        is_reminder_enabled: Boolean(values.is_reminder_enabled),
        reminder_days: values.reminder_days,
      }
    : {}),
}));

export type EmailNotificationTemplateFormInput = z.input<typeof EmailNotificationTemplateFormSchema>;

export type EmailNotificationTemplateFormPayload = z.output<typeof EmailNotificationTemplateFormSchema>;
