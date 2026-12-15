import { Controller, useFormContext } from 'react-hook-form';

import { FieldError } from '@/components/ui/field';
import Textarea from '@/components/ui/textarea';
import type { ReviewReplyFormInput } from '@/features/reviews/schemas/forms/review-reply-form';
import { theme } from '@/theme';
import { defineStyles, scoped } from '@/theme/mixins';
import { __ } from '@/wpi18n';

type ReviewReplyFieldProps = {
  label: string;
  isOptional?: boolean;
};

const ReviewReplyField = ({ label, isOptional = false }: ReviewReplyFieldProps) => {
  const { control } = useFormContext<ReviewReplyFormInput>();

  return (
    <Controller
      control={control}
      name="content"
      render={({ field, fieldState }) => (
        <div css={scoped(styles.root)}>
          <Textarea
            {...field}
            value={field.value ?? ''}
            rows={1}
            aria-label={label}
            aria-invalid={fieldState.invalid}
            placeholder={__('Write a public reply...', 'kirki-ecommerce')}
            error={fieldState.invalid}
            cssOverride={styles.textarea}
          />
          {isOptional && !field.value && (
            <span css={scoped(styles.optionalHint)}>{__('Optional', 'kirki-ecommerce')}</span>
          )}
          <FieldError errors={[fieldState.error]} />
        </div>
      )}
    />
  );
};

ReviewReplyField.displayName = 'ReviewReplyField';

export default ReviewReplyField;

const styles = defineStyles({
  root: {
    position: 'relative',
    display: 'flex',
    flexDirection: 'column',
    gap: theme.spacing[1],
  },
  textarea: {
    minHeight: '28px',
    maxHeight: '28px',
    paddingBlock: '3px',
    resize: 'none',
    transition: 'min-height 150ms ease',
    '&:focus, &:not(:placeholder-shown)': {
      minHeight: '88px',
      maxHeight: 'none',
      resize: 'vertical',
    },
    fieldSizing: 'content',
  },
  optionalHint: {
    position: 'absolute',
    top: 0,
    right: theme.spacing[3],
    ...theme.typography.small(),
    lineHeight: '28px',
    color: theme.colors.text.subdued,
    pointerEvents: 'none',
  },
});
