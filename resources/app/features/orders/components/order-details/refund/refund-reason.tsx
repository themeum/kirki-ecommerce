import Input from '@/components/ui/input';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { getRefundReasons } from '@/features/orders/lib/refund';
import { theme } from '@/theme';
import { defineStyles, scoped } from '@/theme/mixins';
import { __ } from '@/wpi18n';

const NO_REASON = 'none';

type RefundReasonProps = {
  reason: string;
  note: string;
  onReasonChange: (reason: string) => void;
  onNoteChange: (note: string) => void;
};

const RefundReason = ({ reason, note, onReasonChange, onNoteChange }: RefundReasonProps) => {
  const handleReasonChange = (value: string) => {
    onReasonChange(value === NO_REASON ? '' : value);

    if (value !== 'other') {
      onNoteChange('');
    }
  };

  return (
    <div css={scoped(styles.root)}>
      <Select value={reason || NO_REASON} onValueChange={handleReasonChange}>
        <SelectTrigger
          aria-label={__('Reason (optional)', 'kirki-ecommerce')}
          cssOverride={styles.control}
        >
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value={NO_REASON}>{__('Reason (optional)', 'kirki-ecommerce')}</SelectItem>
          {getRefundReasons().map((option) => (
            <SelectItem key={option.value} value={option.value}>
              {option.label}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
      {reason === 'other' && (
        <Input
          aria-label={__('Note', 'kirki-ecommerce')}
          placeholder={__('What happened? (for your records)', 'kirki-ecommerce')}
          value={note}
          onChange={(event) => onNoteChange(event.target.value)}
          cssOverride={styles.control}
        />
      )}
    </div>
  );
};

RefundReason.displayName = 'RefundReason';

export default RefundReason;

const styles = defineStyles({
  root: {
    display: 'grid',
    gap: '6px',
    marginTop: '-6px',
    flexShrink: 0,
  },
  control: {
    height: theme.spacing[9],
  },
});
