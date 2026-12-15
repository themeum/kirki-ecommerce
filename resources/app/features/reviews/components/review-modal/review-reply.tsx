import { format } from 'date-fns';
import { Pencil, Trash2 } from 'lucide-react';

import TextareaField from '@/components/form/textarea-field';
import Button from '@/components/ui/button';
import type { Review } from '@/features/reviews/schemas/catalog/review';
import type { ReviewReplyFormInput } from '@/features/reviews/schemas/forms/review-reply-form';
import { DATE_FORMATS } from '@/libs/date';
import { useSettingsQuery } from '@/services/settings';
import { theme } from '@/theme';
import { defineStyles, scoped } from '@/theme/mixins';
import { __ } from '@/wpi18n';

type ReviewReplyProps = {
  review: Review;
  isEditing: boolean;
  onEdit: () => void;
  onCancelEdit: () => void;
  onDelete: () => void;
};

const ReviewReply = ({ review, isEditing, onEdit, onCancelEdit, onDelete }: ReviewReplyProps) => {
  const { data: generalSettings } = useSettingsQuery('general');
  const storeName = generalSettings?.store_name || __('Your store', 'kirki-ecommerce');

  if (review.status === 'spam') {
    return (
      <p css={scoped(styles.note)}>
        {__('Replies are off for spam. Choose Not spam to reply.', 'kirki-ecommerce')}
      </p>
    );
  }

  if (review.reply && !isEditing) {
    return (
      <section css={scoped(styles.section)} aria-label={__('Store reply', 'kirki-ecommerce')}>
        <div css={scoped(styles.reply)}>
          <div css={scoped(styles.replyHead)}>
            <b>{storeName}</b>
            {review.reply.created_at && (
              <span css={scoped(styles.muted)}>
                {format(new Date(review.reply.created_at), DATE_FORMATS.HUMAN_READABLE_SHORT)}
              </span>
            )}
          </div>
          <p css={scoped(styles.replyText)}>{review.reply.content}</p>
          <div css={scoped(styles.replyActions)}>
            <Button variant="ghost" size="sm" onClick={onEdit}>
              <Pencil size={14} aria-hidden="true" />
              {__('Edit', 'kirki-ecommerce')}
            </Button>
            <Button variant="ghost" size="sm" onClick={onDelete}>
              <Trash2 size={14} aria-hidden="true" />
              {__('Delete', 'kirki-ecommerce')}
            </Button>
          </div>
        </div>
      </section>
    );
  }

  return (
    <section css={scoped(styles.section)}>
      <TextareaField<ReviewReplyFormInput>
        name="content"
        label={__('Write a public reply', 'kirki-ecommerce')}
        description={__(
          'Customers see your reply under the review on the store.',
          'kirki-ecommerce',
        )}
        rows={4}
      />
      {isEditing && (
        <Button variant="link" size="sm" onClick={onCancelEdit} cssOverride={styles.cancel}>
          {__('Cancel edit', 'kirki-ecommerce')}
        </Button>
      )}
    </section>
  );
};

ReviewReply.displayName = 'ReviewReply';

export default ReviewReply;

const styles = defineStyles({
  section: {
    display: 'flex',
    flexDirection: 'column',
    gap: theme.spacing[2],
    paddingTop: theme.spacing[5],
    borderTop: `1px solid ${theme.colors.border.alt}`,
  },
  note: {
    margin: 0,
    paddingTop: theme.spacing[5],
    borderTop: `1px solid ${theme.colors.border.alt}`,
    ...theme.typography.small(),
    color: theme.colors.text.subdued,
  },
  reply: {
    display: 'flex',
    flexDirection: 'column',
    gap: theme.spacing[1],
    padding: `${theme.spacing[3]} ${theme.spacing[4]}`,
    borderRadius: theme.radius.lg,
    backgroundColor: theme.colors.background.surfaceAlt,
  },
  replyHead: {
    display: 'flex',
    justifyContent: 'space-between',
    gap: theme.spacing[2],
    ...theme.typography.small(),
  },
  replyText: {
    margin: 0,
    ...theme.typography.paragraph(),
    whiteSpace: 'pre-wrap',
  },
  replyActions: {
    display: 'flex',
    gap: theme.spacing[1],
    marginLeft: `-${theme.spacing[2]}`,
  },
  muted: {
    ...theme.typography.tiny(),
    color: theme.colors.text.subdued,
  },
  cancel: {
    alignSelf: 'flex-start',
  },
});
