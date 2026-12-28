import PasswordField from '@/components/form/password-field';
import SelectField from '@/components/form/select-field';
import SwitchField from '@/components/form/switch-field';
import TextField from '@/components/form/text-field';
import Flex from '@/components/ui/flex';
import OptionListField, {
  type ListOption,
} from '@/features/settings/payment/components/fields/option-list-field';
import type { OnlinePaymentFields } from '@/features/settings/payment/schemas/catalog/payment';

type OnlinePaymentField = {
  name: string;
  label?: string;
  type?: 'text' | 'password' | 'checkbox' | 'select' | 'option_list';
  required?: boolean;
  description?: string;
  placeholder?: string;
  default?: unknown;
  options?: ListOption<OnlinePaymentField>[];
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
    case 'option_list':
      return (
        <OptionListField
          key={index}
          name={field.name}
          label={field.label}
          infoText={field.description}
          options={field.options ?? []}
          renderField={renderField}
        />
      );
    default:
      return null;
  }
}

export const DynamicOnlinePaymentFields = ({ fields = [] }: DynamicOnlinePaymentFieldsProps) => {
  return (
    <Flex direction="column" gap={4}>
      {(fields as OnlinePaymentField[]).map(renderField)}
    </Flex>
  );
};
