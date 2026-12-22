import { RotateCw, Send } from 'lucide-react';

import NumberField from '@/components/form/number-field';
import RichTextField from '@/components/form/rich-text-field';
import SelectField from '@/components/form/select-field';
import SwitchField from '@/components/form/switch-field';
import TextField from '@/components/form/text-field';
import Button from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import Flex from '@/components/ui/flex';
import Text from '@/components/ui/text';
import EmailNotificationTemplatePreview from '@/features/settings/email/components/email-notification-template-preview/email-notification-template-preview';
import EmailNotificationTemplateLayout from '@/features/settings/email/components/layouts/email-notification-template-layout';
import { EditNotificationTemplateProvider } from '@/features/settings/email/contexts/edit-notification-template-context';
import { useEditNotificationTemplate } from '@/features/settings/email/hooks/use-edit-notification-template';
import { emailTemplateStyles } from '@/features/settings/email/lib/template';
import {
  useRestoreNotificationTemplateMutation,
  useSendNotificationTestEmailMutation,
} from '@/features/settings/email/services/email-notification-template';
import EditNotificationTemplateSkeleton from '@/features/settings/email/skeletons/edit-notification-template-skeleton';
import { cardStyles } from '@/theme/card-styles';
import { mergeCss } from '@/theme/mixins';
import { __ } from '@/wpi18n';

const DELAY_UNIT_OPTIONS = [
  { label: __('Hours', 'kirki-ecommerce'), value: 'hours' },
  { label: __('Days', 'kirki-ecommerce'), value: 'days' },
];

const EditNotificationTemplateContent = () => {
  const { form, ref, loaded, shortcodes } = useEditNotificationTemplate();
  const sendTestEmailMutation = useSendNotificationTestEmailMutation();
  const restoreMutation = useRestoreNotificationTemplateMutation();

  const hasSchedule = Boolean(form.watch('delay_unit'));
  const isReminderEnabled = Boolean(form.watch('is_reminder_enabled'));

  if (!loaded) {
    return <EditNotificationTemplateSkeleton />;
  }

  const handleSendTestEmail = form.handleSubmit((payload) => {
    sendTestEmailMutation.mutate({ type: ref.type, group: ref.group, key: ref.key, data: payload });
  });

  return (
    <EmailNotificationTemplateLayout>
      <Flex gap={4} cssOverride={{ width: '100%' }}>
        <Flex
          direction="column"
          gap={3}
          cssOverride={{ width: '40%', position: 'sticky', top: 112, alignSelf: 'flex-start' }}
        >
          <Card
            data-search-skip="true"
            cssOverride={mergeCss(cardStyles.formCard, emailTemplateStyles.roundedCard)}
          >
            <CardContent>
              <Flex direction="column" gap={4}>
                <TextField name="subject" label={__('Subject', 'kirki-ecommerce')} />
                <TextField name="heading" label={__('Heading', 'kirki-ecommerce')} />
                <RichTextField
                  name="message"
                  label={__('Content', 'kirki-ecommerce')}
                  shortcodes={shortcodes}
                  rootBlockElement="div"
                />
              </Flex>
            </CardContent>
          </Card>
          {hasSchedule && (
            <Card
              data-search-skip="true"
              cssOverride={mergeCss(cardStyles.formCard, emailTemplateStyles.roundedCard)}
            >
              <CardContent>
                <Flex direction="column" gap={4}>
                  <Flex gap={2} align="start">
                    <NumberField
                      name="delay_value"
                      label={__('Send after delivery', 'kirki-ecommerce')}
                      min={0}
                      max={365}
                    />
                    <SelectField
                      name="delay_unit"
                      label={__('Unit', 'kirki-ecommerce')}
                      options={DELAY_UNIT_OPTIONS}
                    />
                  </Flex>
                  <SwitchField
                    name="is_reminder_enabled"
                    label={__('Send one reminder', 'kirki-ecommerce')}
                    description={__(
                      'The reminder lists only the products that still have no review.',
                      'kirki-ecommerce',
                    )}
                  />
                  {isReminderEnabled && (
                    <NumberField
                      name="reminder_days"
                      label={__('Days after the first email', 'kirki-ecommerce')}
                      min={1}
                      max={365}
                    />
                  )}
                  <Text variant="small" color="secondary">
                    {__(
                      'This email is sent only while product reviews are on, and only to customers with an account. A new wait applies to orders that are delivered after you save.',
                      'kirki-ecommerce',
                    )}
                  </Text>
                </Flex>
              </CardContent>
            </Card>
          )}
          <Flex align="center" justify="end">
            <Button
              variant="ghost"
              onClick={() => restoreMutation.mutate(ref)}
              loading={restoreMutation.isPending}
            >
              <RotateCw size={14} />
              <Text variant="tiny" weight="medium">
                {__('Restore to Default', 'kirki-ecommerce')}
              </Text>
            </Button>
          </Flex>
        </Flex>

        <Flex direction="column" gap={2} cssOverride={{ width: '60%' }}>
          <Flex align="center" justify="space-between">
            <Text weight="semibold">{__('Preview', 'kirki-ecommerce')}</Text>
            <Button
              variant="ghost"
              onClick={handleSendTestEmail}
              loading={sendTestEmailMutation.isPending}
            >
              <Send size={16} />
              {__('Send test mail', 'kirki-ecommerce')}
            </Button>
          </Flex>
          <EmailNotificationTemplatePreview templateRef={ref} form={form} />
        </Flex>
      </Flex>
    </EmailNotificationTemplateLayout>
  );
};

EditNotificationTemplateContent.displayName = 'EditNotificationTemplateContent';

const EditNotificationTemplate = () => (
  <EditNotificationTemplateProvider>
    <EditNotificationTemplateContent />
  </EditNotificationTemplateProvider>
);

EditNotificationTemplate.displayName = 'EditNotificationTemplate';

export default EditNotificationTemplate;
