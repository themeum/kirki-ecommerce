import { zodResolver } from '@hookform/resolvers/zod';
import { useEffect } from 'react';
import { useForm } from 'react-hook-form';

import Button from '@/components/ui/button';
import {
  Dialog,
  DialogBody,
  DialogClose,
  DialogCloseButton,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import Flex from '@/components/ui/flex';
import { Form } from '@/components/ui/form';
import { Separator } from '@/components/ui/separator';
import { DynamicOnlinePaymentFields } from '@/features/settings/payment/components/fields/dynamic-online-payment-field';
import WebhookUrl from '@/features/settings/payment/components/fields/webhook-url';
import type { OnlinePayment } from '@/features/settings/payment/schemas/catalog/payment';
import {
  onlinePaymentEditDefaultValues,
  type OnlinePaymentEditFormInput,
  type OnlinePaymentEditFormPayload,
  OnlinePaymentEditFormSchema,
} from '@/features/settings/payment/schemas/forms/online-payment-form';
import { useUpdateOnlinePaymentMutation } from '@/features/settings/payment/services/payment';
import type { ErrorResponse } from '@/libs/api';
import { applyServerErrors } from '@/libs/form-errors';
import { isDefined } from '@/utils/object';
import { __ } from '@/wpi18n';

const SANDBOX_FIELD_NAME = 'sandbox';

const EMPTY_FIELD_VALUES: Record<string, unknown> = { checkbox: false, option_list: [] };

type OnlinePaymentEditPopupProps = {
  editedItem: OnlinePayment | null;
  isOpen: boolean;
  onClose: () => void;
};

const buildFormValues = (item: OnlinePayment | null): OnlinePaymentEditFormInput => {
  const fieldDefaults = Object.fromEntries(
    (item?.fields ?? []).map((field) => [field.name, EMPTY_FIELD_VALUES[field.type ?? ''] ?? '']),
  );

  return { ...fieldDefaults, ...(item?.settings ?? {}) };
};

const OnlinePaymentEditPopup = ({ editedItem, isOpen, onClose }: OnlinePaymentEditPopupProps) => {
  const { mutateAsync: updateOnlinePayment, isPending: isSubmitting } =
    useUpdateOnlinePaymentMutation();

  const form = useForm<OnlinePaymentEditFormInput, unknown, OnlinePaymentEditFormPayload>({
    resolver: zodResolver(OnlinePaymentEditFormSchema),
    defaultValues: onlinePaymentEditDefaultValues,
  });

  useEffect(() => {
    if (!isOpen) {
      return;
    }

    form.reset(buildFormValues(editedItem));
  }, [isOpen, editedItem, form]);

  const handleClose = () => {
    form.reset(onlinePaymentEditDefaultValues);
    onClose();
  };

  const handleUpdateData = async (values: OnlinePaymentEditFormPayload) => {
    try {
      await updateOnlinePayment({
        id: editedItem?.id as number,
        data: {
          data: {
            ...values,
            is_enabled: true,
          },
        },
      });
      handleClose();
    } catch (error) {
      applyServerErrors(form, error as ErrorResponse);
    }
  };

  const fields = editedItem?.fields ?? [];
  const settingFields = fields.filter((field) => field.name !== SANDBOX_FIELD_NAME);
  const sandboxFields = fields.filter((field) => field.name === SANDBOX_FIELD_NAME);
  const hasWebhook = isDefined(editedItem) && editedItem.has_webhook !== false;

  return (
    <Dialog
      open={isOpen}
      onOpenChange={(next) => {
        if (!next) {
          handleClose();
        }
      }}
    >
      <DialogContent>
        <DialogCloseButton />
        <DialogHeader>
          <DialogTitle>{__('Edit Payment Method', 'kirki-ecommerce')}</DialogTitle>
        </DialogHeader>
        <Form {...form}>
          <form onSubmit={form.handleSubmit(handleUpdateData)}>
            <DialogBody>
              <Flex direction="column" gap={4}>
                <DynamicOnlinePaymentFields fields={settingFields} />
                {settingFields.length > 0 && (sandboxFields.length > 0 || hasWebhook) && (
                  <Separator />
                )}
                {sandboxFields.length > 0 && <DynamicOnlinePaymentFields fields={sandboxFields} />}
                {hasWebhook && <WebhookUrl url={editedItem?.webhook_url ?? ''} />}
              </Flex>
            </DialogBody>
            <DialogFooter>
              <DialogClose asChild>
                <Button type="button" variant="outline" disabled={isSubmitting}>
                  {__('Cancel', 'kirki-ecommerce')}
                </Button>
              </DialogClose>
              <Button
                type="submit"
                variant="primary"
                loading={isSubmitting}
                disabled={isSubmitting || !form.formState.isDirty}
              >
                {__('Save', 'kirki-ecommerce')}
              </Button>
            </DialogFooter>
          </form>
        </Form>
      </DialogContent>
    </Dialog>
  );
};

OnlinePaymentEditPopup.displayName = 'OnlinePaymentEditPopup';

export default OnlinePaymentEditPopup;
