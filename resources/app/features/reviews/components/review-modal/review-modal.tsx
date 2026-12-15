import { zodResolver } from '@hookform/resolvers/zod';
import { format } from 'date-fns';
import { EyeOff, ShieldAlert, Trash2 } from 'lucide-react';
import { type ReactElement, useEffect, useState } from 'react';
import { useForm, useWatch } from 'react-hook-form';
import { Link } from 'react-router';

import type { DataTableRowAction } from '@/components/data-table';
import DataTableRowActions from '@/components/data-table/data-table-row-actions';
import Button from '@/components/ui/button';
import {
  Dialog,
  DialogBody,
  DialogCloseButton,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Form } from '@/components/ui/form';
import { RouteConfig } from '@/config/route-config';
import ReviewReply from '@/features/reviews/components/review-modal/review-reply';
import ReviewStatusBadge from '@/features/reviews/components/review-status-badge';
import { VerifiedMark } from '@/features/reviews/components/review-table/columns';
import StarRating from '@/features/reviews/components/star-rating';
import { getReviewActionMessage, getReviewRowActions } from '@/features/reviews/lib/review-actions';
import type { Review } from '@/features/reviews/schemas/catalog/review';
import {
  type ReviewReplyFormInput,
  ReviewReplyFormSchema,
} from '@/features/reviews/schemas/forms/review-reply-form';
import {
  useBulkReviewMutation,
  useDeleteReviewReplyMutation,
  useSaveReviewReplyMutation,
} from '@/features/reviews/services/review';
import type { ReviewBulkAction } from '@/features/reviews/types';
import { useConfirmDelete } from '@/hooks';
import { DATE_FORMATS } from '@/libs/date';
import { theme } from '@/theme';
import { defineStyles, scoped } from '@/theme/mixins';
import { __, sprintf } from '@/wpi18n';

type ReviewModalProps = {
  review: Review;
  isReplyFocused: boolean;
  onClose: () => void;
};

type PrimaryAction = {
  label: string;
  onClick: () => void;
};

type ModalMenuAction = 'hide' | 'spam' | 'delete';

const menuItems: Record<ModalMenuAction, { label: string; icon: ReactElement }> = {
  hide: { label: __('Hide from store', 'kirki-ecommerce'), icon: <EyeOff size={16} /> },
  spam: { label: __('Mark as spam', 'kirki-ecommerce'), icon: <ShieldAlert size={16} /> },
  delete: { label: __('Delete review', 'kirki-ecommerce'), icon: <Trash2 size={16} /> },
};

const ReviewModal = ({ review, isReplyFocused, onClose }: ReviewModalProps) => {
  const [isEditing, setIsEditing] = useState(false);
  const bulkMutation = useBulkReviewMutation();
  const saveReplyMutation = useSaveReviewReplyMutation();
  const deleteReplyMutation = useDeleteReviewReplyMutation();
  const { confirmDelete, deleteConfirmation } = useConfirmDelete();

  const form = useForm<ReviewReplyFormInput>({
    resolver: zodResolver(ReviewReplyFormSchema),
    defaultValues: { content: '' },
  });
  const content = useWatch({ control: form.control, name: 'content' }) ?? '';
  const hasText = content.trim() !== '';
  const isReplyBoxShown = review.status !== 'spam' && (!review.reply || isEditing);
  const isBusy = bulkMutation.isPending || saveReplyMutation.isPending;

  useEffect(() => {
    if (isReplyFocused && isReplyBoxShown) {
      form.setFocus('content');
    }
  }, [form, isReplyFocused, isReplyBoxShown]);

  const runStatusAction = async (action: ReviewBulkAction, message: string | null) => {
    await bulkMutation.mutateAsync({ action, ids: [review.id], message });
  };

  const handleDelete = () =>
    confirmDelete(
      {
        title: __('Delete this review?', 'kirki-ecommerce'),
        description: __(
          "It is removed from the store and from this list. This can't be undone.",
          'kirki-ecommerce',
        ),
      },
      () => {
        void runStatusAction('delete', getReviewActionMessage('delete', review.status)).then(
          onClose,
        );
      },
    );

  const handleDeleteReply = () =>
    confirmDelete(
      {
        title: __('Delete this reply?', 'kirki-ecommerce'),
        description: __('The reply is removed from the store.', 'kirki-ecommerce'),
      },
      () => {
        deleteReplyMutation.mutate({
          id: review.id,
          message: __('Reply deleted', 'kirki-ecommerce'),
        });
      },
    );

  const handleEdit = () => {
    form.reset({ content: review.reply?.content ?? '' });
    setIsEditing(true);
  };

  const handleCancelEdit = () => {
    form.reset({ content: '' });
    setIsEditing(false);
  };

  const saveReply = form.handleSubmit(async (values) => {
    const parsed = ReviewReplyFormSchema.parse(values);
    const isUpdate = Boolean(review.reply);

    await saveReplyMutation.mutateAsync({
      id: review.id,
      content: parsed.content,
      message: isUpdate
        ? __('Reply updated', 'kirki-ecommerce')
        : __('Reply posted', 'kirki-ecommerce'),
    });

    if (isUpdate) {
      setIsEditing(false);
      return;
    }

    onClose();
  });

  const publishAndReply = form.handleSubmit(async (values) => {
    const parsed = ReviewReplyFormSchema.parse(values);

    await runStatusAction('approve', null);
    await saveReplyMutation.mutateAsync({
      id: review.id,
      content: parsed.content,
      message: __('Review published and reply posted', 'kirki-ecommerce'),
    });
    onClose();
  });

  const getPrimaryAction = (): PrimaryAction | null => {
    if (review.status === 'spam') {
      return {
        label: __('Not spam', 'kirki-ecommerce'),
        onClick: () =>
          void runStatusAction('approve', getReviewActionMessage('approve', 'spam')).then(onClose),
      };
    }

    if (review.status !== 'approved') {
      if (isReplyBoxShown && hasText) {
        return {
          label: __('Publish and reply', 'kirki-ecommerce'),
          onClick: () => void publishAndReply(),
        };
      }

      return {
        label: __('Publish', 'kirki-ecommerce'),
        onClick: () =>
          void runStatusAction('approve', getReviewActionMessage('approve', review.status)).then(
            onClose,
          ),
      };
    }

    if (!isReplyBoxShown) {
      return null;
    }

    return {
      label: isEditing ? __('Save reply', 'kirki-ecommerce') : __('Post reply', 'kirki-ecommerce'),
      onClick: () => void saveReply(),
    };
  };

  const menuActions: DataTableRowAction[] = getReviewRowActions(review)
    .filter((action): action is ModalMenuAction => action in menuItems)
    .map((action) => ({
      label: menuItems[action].label,
      icon: menuItems[action].icon,
      destructive: action === 'delete',
      onClick: () =>
        action === 'delete'
          ? handleDelete()
          : void runStatusAction(action, getReviewActionMessage(action, review.status)),
    }));

  const primaryAction = getPrimaryAction();

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent cssOverride={styles.content}>
        <DialogHeader cssOverride={styles.header}>
          <div css={scoped(styles.headerText)}>
            <DialogTitle cssOverride={styles.title}>
              {review.product?.title ?? __('Deleted product', 'kirki-ecommerce')}
            </DialogTitle>
            {review.order && (
              <Link
                to={RouteConfig.Orders.get('OrderDetail').buildLink({ id: review.order.id })}
                css={scoped(styles.orderLink)}
              >
                {sprintf(__('Order #%s', 'kirki-ecommerce'), review.order.order_number)}
              </Link>
            )}
          </div>
          <ReviewStatusBadge status={review.status} />
          <DataTableRowActions actions={menuActions} />
          <DialogCloseButton cssOverride={styles.close} />
        </DialogHeader>
        <Form {...form}>
          <DialogBody cssOverride={styles.body}>
            <article css={scoped(styles.hero)}>
              <StarRating rating={review.rating} size={14} />
              {review.title && <h3 css={scoped(styles.reviewTitle)}>{review.title}</h3>}
              {review.content && <p css={scoped(styles.reviewText)}>{review.content}</p>}
              <DialogDescription cssOverride={styles.byline}>
                <b>{review.customer.name || review.customer.email}</b>
                {review.is_verified ? (
                  <span css={scoped(styles.verified)}>
                    <VerifiedMark />
                    {__('Verified buyer', 'kirki-ecommerce')}
                  </span>
                ) : (
                  <span css={scoped(styles.muted)}>
                    {__('Not a verified buyer', 'kirki-ecommerce')}
                  </span>
                )}
                {review.created_at && (
                  <span css={scoped(styles.muted)}>
                    {format(new Date(review.created_at), DATE_FORMATS.HUMAN_READABLE)}
                  </span>
                )}
              </DialogDescription>
            </article>
            <ReviewReply
              review={review}
              isEditing={isEditing}
              onEdit={handleEdit}
              onCancelEdit={handleCancelEdit}
              onDelete={handleDeleteReply}
            />
          </DialogBody>
          <DialogFooter>
            <Button variant="secondary" onClick={onClose}>
              {__('Close', 'kirki-ecommerce')}
            </Button>
            {primaryAction && (
              <Button variant="primary" loading={isBusy} onClick={primaryAction.onClick}>
                {primaryAction.label}
              </Button>
            )}
          </DialogFooter>
        </Form>
        {deleteConfirmation}
      </DialogContent>
    </Dialog>
  );
};

ReviewModal.displayName = 'ReviewModal';

export default ReviewModal;

const styles = defineStyles({
  content: {
    width: 'min(560px, calc(100vw - 32px))',
    maxWidth: 'none',
  },
  header: {
    display: 'flex',
    alignItems: 'center',
    gap: theme.spacing[3],
  },
  headerText: {
    flex: 1,
    minWidth: 0,
    display: 'flex',
    flexDirection: 'column',
    gap: '2px',
  },
  title: {
    overflow: 'hidden',
    textOverflow: 'ellipsis',
    whiteSpace: 'nowrap',
  },
  orderLink: {
    ...theme.typography.tiny(),
    color: theme.colors.text.subdued,
    width: 'max-content',
    '&:hover': {
      color: theme.colors.text.emphasis,
      textDecoration: 'underline',
    },
  },
  close: {
    position: 'static',
  },
  body: {
    display: 'flex',
    flexDirection: 'column',
    gap: theme.spacing[5],
  },
  hero: {
    display: 'flex',
    flexDirection: 'column',
    gap: theme.spacing[1],
  },
  reviewTitle: {
    margin: `${theme.spacing[1]} 0 0`,
    ...theme.typography.heading5(),
  },
  reviewText: {
    margin: 0,
    ...theme.typography.paragraph(),
    color: theme.colors.text.primary,
    whiteSpace: 'pre-wrap',
  },
  byline: {
    display: 'flex',
    alignItems: 'center',
    flexWrap: 'wrap',
    gap: theme.spacing[2],
    marginTop: theme.spacing[3],
    ...theme.typography.small(),
    color: theme.colors.text.primary,
  },
  verified: {
    display: 'inline-flex',
    alignItems: 'center',
    gap: theme.spacing[1],
    color: theme.colors.text.success,
  },
  muted: {
    color: theme.colors.text.subdued,
  },
});
