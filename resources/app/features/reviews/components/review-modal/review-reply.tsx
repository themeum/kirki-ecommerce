import { zodResolver } from '@hookform/resolvers/zod';
import { format } from 'date-fns';
import { Pencil, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';

import ActionGroup from '@/components/ui/action-group';
import Button from '@/components/ui/button';
import { Form } from '@/components/ui/form';
import ReviewReplyField from '@/features/reviews/components/fields/review-reply-field';
import ReviewThreadItem from '@/features/reviews/components/review-modal/review-thread-item';
import type { ReviewReply as ReviewReplyData } from '@/features/reviews/schemas/catalog/review';
import {
  type ReviewReplyFormInput,
  ReviewReplyFormSchema,
} from '@/features/reviews/schemas/forms/review-reply-form';
import { useSaveReviewReplyMutation } from '@/features/reviews/services/review';
import { DATE_FORMATS } from '@/libs/date';
import { theme } from '@/theme';
import { defineStyles, scoped } from '@/theme/mixins';
import { __ } from '@/wpi18n';

type ReviewReplyProps = {
  reply: ReviewReplyData;
  /** Name of the review author, shown for a customer reply. */
  customerName: string;
  onDelete: () => void;
};

const ReviewReply = ({ reply, customerName, onDelete }: ReviewReplyProps) => {
  const [isEditing, setIsEditing] = useState(false);
  const saveReplyMutation = useSaveReviewReplyMutation();
  const form = useForm<ReviewReplyFormInput>({
    resolver: zodResolver(ReviewReplyFormSchema),
    defaultValues: { content: reply.content },
  });
  const isCustomer = reply.author_type === 'customer';
  const authorName = isCustomer
    ? customerName
    : reply.author_name || __('Admin', 'kirki-ecommerce');

  useEffect(() => {
    if (isEditing) {
      form.setFocus('content');
    }
  }, [form, isEditing]);

  const handleEdit = () => {
    form.reset({ content: reply.content });
    setIsEditing(true);
  };

  const handleSave = form.handleSubmit(async (values) => {
    const { content } = ReviewReplyFormSchema.parse(values);

    await saveReplyMutation.mutateAsync({
      id: reply.review_id,
      replyId: reply.id,
      content,
      message: __('Reply updated', 'kirki-ecommerce'),
    });
    setIsEditing(false);
  });

  return (
    <ReviewThreadItem author={isCustomer ? 'customer' : 'store'} name={authorName} isConnected>
      <section
        css={scoped(styles.reply)}
        aria-label={
          isCustomer
            ? __('Customer reply', 'kirki-ecommerce')
            : __('Store reply', 'kirki-ecommerce')
        }
      >
        <div css={scoped(styles.head)}>
          <span>{authorName}</span>
          {isCustomer && (
            <span css={scoped(styles.date)}>· {__('Customer', 'kirki-ecommerce')}</span>
          )}
          {reply.created_at && (
            <span css={scoped(styles.date)}>
              · {format(new Date(reply.created_at), DATE_FORMATS.HUMAN_READABLE)}
            </span>
          )}
          {!isEditing && (
            <ActionGroup>
              {!isCustomer && (
                <Button
                  variant="ghost"
                  size="icon-sm"
                  aria-label={__('Edit reply', 'kirki-ecommerce')}
                  cssOverride={styles.action}
                  onClick={handleEdit}
                >
                  <Pencil aria-hidden="true" />
                </Button>
              )}
              <Button
                variant="ghost"
                size="icon-sm"
                aria-label={__('Delete reply', 'kirki-ecommerce')}
                cssOverride={styles.action}
                onClick={onDelete}
              >
                <Trash2 aria-hidden="true" />
              </Button>
            </ActionGroup>
          )}
        </div>
        {isEditing ? (
          <Form {...form}>
            <ReviewReplyField label={__('Edit the reply', 'kirki-ecommerce')} />
            <div css={scoped(styles.editActions)}>
              <Button variant="secondary" size="sm" onClick={() => setIsEditing(false)}>
                {__('Cancel', 'kirki-ecommerce')}
              </Button>
              <Button
                variant="primary"
                size="sm"
                loading={saveReplyMutation.isPending}
                onClick={() => void handleSave()}
              >
                {__('Save reply', 'kirki-ecommerce')}
              </Button>
            </div>
          </Form>
        ) : (
          <p css={scoped(styles.text)}>{reply.content}</p>
        )}
      </section>
    </ReviewThreadItem>
  );
};

ReviewReply.displayName = 'ReviewReply';

export default ReviewReply;

const styles = defineStyles({
  reply: {
    display: 'flex',
    flexDirection: 'column',
    gap: theme.spacing[1],
    '@media (hover: hover)': {
      '&:not(:hover):not(:focus-within) [data-action-group="true"]': {
        opacity: 0,
      },
    },
  },
  head: {
    display: 'flex',
    alignItems: 'center',
    gap: '6px',
    minHeight: '28px',
    ...theme.typography.small(),
  },
  date: {
    color: theme.colors.text.subdued,
  },
  action: {
    color: theme.colors.icon.secondary,
    '&:hover': {
      color: theme.colors.icon.secondaryHover,
    },
  },
  text: {
    margin: 0,
    ...theme.typography.paragraph(),
    color: theme.colors.text.secondary,
    whiteSpace: 'pre-wrap',
    overflowWrap: 'anywhere',
  },
  editActions: {
    display: 'flex',
    justifyContent: 'flex-end',
    gap: theme.spacing[2],
    marginTop: theme.spacing[1],
  },
});
