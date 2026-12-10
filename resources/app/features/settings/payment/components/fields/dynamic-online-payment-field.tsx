import { useWatch } from 'react-hook-form';

import PasswordField from '@/components/form/password-field';
import SelectField from '@/components/form/select-field';
import SwitchField from '@/components/form/switch-field';
import TextField from '@/components/form/text-field';
import Flex from '@/components/ui/flex';
import type { OnlinePaymentFields } from '@/features/settings/payment/schemas/catalog/payment';
import { isDefined } from '@/utils/object';

type OnlinePaymentField = {
  name: string;
  label?: string;
  type?: 'text' | 'password' | 'checkbox' | 'select';
  required?: boolean;
  description?: string;
  placeholder?: string;
  default?: unknown;
  show_if?: string;
  options?: {
    label: string;
    value: string;
  }[];
};

type DynamicOnlinePaymentFieldsProps = {
  fields?: OnlinePaymentFields;
};

function renderField(field: OnlinePaymentField, index: number) {
  switch (field.type) {
    case 'text':
      return (
        <TextField
          key={index}
          name={field.name}
          label={field.label}
          placeholder={field.placeholder}
          infoText={field.description}
        />
      );
    case 'password':
      return (
        <PasswordField
          key={index}
          name={field.name}
          label={field.label}
          placeholder={field.placeholder}
          infoText={field.description}
        />
      );
    case 'select':
      return (
        <SelectField
          key={index}
          name={field.name}
          label={field.label}
          options={field.options ?? []}
          infoText={field.description}
          placeholder={field.placeholder}
        />
      );
    case 'checkbox':
      return (
        <SwitchField
          key={index}
          name={field.name}
          label={field.label}
          infoText={field.description}
        />
      );
    default:
      return null;
  }
}

export const DynamicOnlinePaymentFields = ({ fields = [] }: DynamicOnlinePaymentFieldsProps) => {
  const values: Record<string, unknown> = useWatch();
  const visibleFields = (fields as OnlinePaymentField[]).filter(
    (field) => !isDefined(field.show_if) || Boolean(values[field.show_if]),
  );

  return (
    <Flex direction="column" gap={4}>
      {visibleFields.map(renderField)}
    </Flex>
  );
};
