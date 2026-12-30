import { zodResolver } from '@hookform/resolvers/zod';
import { format } from 'date-fns';
import { EyeOff, ShieldAlert, Trash2 } from 'lucide-react';
import { type MouseEvent, type ReactElement, useEffect } from 'react';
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
import Image from '@/components/ui/image';
import { RouteConfig } from '@/config/route-config';
import ReviewReplyField from '@/features/reviews/components/fields/review-reply-field';
import ReviewReply from '@/features/reviews/components/review-modal/review-reply';
import ReviewThreadItem from '@/features/reviews/components/review-modal/review-thread-item';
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
import { useConfirmDelete, useCurrentUser } from '@/hooks';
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

const keepReplyFocusOnPress = (event: MouseEvent<HTMLElement>) => {
  if (event.target instanceof Element && event.target.closest('button, a')) {
    // Without this, an empty reply box collapses on mouse down and moves the pressed control away before the click.
    event.preventDefault();
  }
};

const ReviewModal = ({ review, isReplyFocused, onClose }: ReviewModalProps) => {
  const bulkMutation = useBulkReviewMutation();
  const saveReplyMutation = useSaveReviewReplyMutation();
  const deleteReplyMutation = useDeleteReviewReplyMutation();
  const { confirmDelete, deleteConfirmation } = useConfirmDelete();
  const currentUser = useCurrentUser();

  const form = useForm<ReviewReplyFormInput>({
    resolver: zodResolver(ReviewReplyFormSchema),
    defaultValues: { content: '' },
  });
  const content = useWatch({ control: form.control, name: 'content' }) ?? '';
  const hasText = content.trim() !== '';
  const canReply = review.status !== 'spam';
  const isBusy = bulkMutation.isPending || saveReplyMutation.isPending;

  useEffect(() => {
    if (isReplyFocused && canReply) {
      form.setFocus('content');
    }
  }, [form, isReplyFocused, canReply]);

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

  const handleDeleteReply = (replyId: number) =>
    confirmDelete(
      {
        title: __('Delete this reply?', 'kirki-ecommerce'),
        description: __('The reply is removed from the store.', 'kirki-ecommerce'),
      },
      () => {
        deleteReplyMutation.mutate({
          id: review.id,
          replyId,
          message: __('Reply deleted', 'kirki-ecommerce'),
        });
      },
    );

  const postReply = form.handleSubmit(async (values) => {
    const parsed = ReviewReplyFormSchema.parse(values);

    await saveReplyMutation.mutateAsync({
      id: review.id,
      content: parsed.content,
      message: __('Reply posted', 'kirki-ecommerce'),
    });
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

  const getPrimaryAction = (): PrimaryAction => {
    if (review.status === 'spam') {
      return {
        label: __('Not spam', 'kirki-ecommerce'),
        onClick: () =>
          void runStatusAction('approve', getReviewActionMessage('approve', 'spam')).then(onClose),
      };
    }

    if (review.status !== 'approved') {
      if (hasText) {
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

    return {
      label: __('Post reply', 'kirki-ecommerce'),
      onClick: () => void postReply(),
    };
  };

  const menuActions: DataTableRowAction[] = getReviewRowActions(review)
    .filter((action): action is ModalMenuAction => action in menuItems)
    .map((action) => ({
      label: menuItems[action].label,
      icon: menuItems[action].icon,
      destructive: action === 'delete',
      cssOverride: action === 'delete' ? undefined : { color: theme.colors.text.secondary },
      onClick: () =>
        action === 'delete'
          ? handleDelete()
          : void runStatusAction(action, getReviewActionMessage(action, review.status)),
    }));

  const primaryAction = getPrimaryAction();
  const customerName = review.customer.name || review.customer.email || '';

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent cssOverride={styles.content} onMouseDown={keepReplyFocusOnPress}>
        <DialogHeader cssOverride={styles.header}>
          <Image
            src={review.product?.image}
            alt=""
            width={36}
            height={36}
            cssOverride={styles.productImage}
          />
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
          <DialogCloseButton cssOverride={styles.close} />
        </DialogHeader>
        <Form {...form}>
          <DialogBody cssOverride={styles.body}>
            <ReviewThreadItem author="customer" name={customerName} isConnected={canReply}>
              <div css={scoped(styles.reviewHead)}>
                <DialogDescription cssOverride={styles.byline}>
                  <span css={scoped(styles.customerName)}>{customerName}</span>
                  {review.is_verified ? (
                    <VerifiedMark />
                  ) : (
                    <span>· {__('Not a verified buyer', 'kirki-ecommerce')}</span>
                  )}
                  {review.created_at && (
                    <span>
                      · {format(new Date(review.created_at), DATE_FORMATS.HUMAN_READABLE)}
                    </span>
                  )}
                </DialogDescription>
                <ReviewStatusBadge status={review.status} />
                <DataTableRowActions actions={menuActions} />
              </div>
              <StarRating rating={review.rating} size={14} />
              {review.title && <h3 css={scoped(styles.reviewTitle)}>{review.title}</h3>}
              {review.content && <p css={scoped(styles.reviewText)}>{review.content}</p>}
            </ReviewThreadItem>
            {canReply ? (
              <>
                {review.replies.map((reply) => (
                  <ReviewReply
                    key={reply.id}
                    reply={reply}
                    customerName={customerName}
                    onDelete={() => handleDeleteReply(reply.id)}
                  />
                ))}
                <ReviewThreadItem
                  author="store"
                  name={currentUser?.display_name || __('Admin', 'kirki-ecommerce')}
                >
                  <ReviewReplyField
                    label={__('Write a public reply', 'kirki-ecommerce')}
                    isOptional={review.status !== 'approved'}
                  />
                </ReviewThreadItem>
              </>
            ) : (
              <p css={scoped(styles.note)}>
                {__('Replies are off for spam. Choose Not spam to reply.', 'kirki-ecommerce')}
              </p>
            )}
          </DialogBody>
          <DialogFooter>
            <Button variant="primary" size="sm" loading={isBusy} onClick={primaryAction.onClick}>
              {primaryAction.label}
            </Button>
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
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'flex-start',
    columnGap: theme.spacing[3],
    paddingBlock: theme.spacing[4],
  },
  productImage: {
    border: 'none',
    borderRadius: theme.radius.lg,
    backgroundColor: theme.colors.background.solidSurfaceAlt,
  },
  headerText: {
    flex: 1,
    minWidth: 0,
    display: 'flex',
    flexDirection: 'column',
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
    top: '10px',
    right: '10px',
  },
  body: {
    rowGap: 0,
    paddingBlock: theme.spacing[4],
  },
  reviewHead: {
    display: 'flex',
    alignItems: 'center',
    gap: theme.spacing[2],
    minHeight: '28px',
  },
  byline: {
    display: 'flex',
    alignItems: 'center',
    flexWrap: 'wrap',
    flex: 1,
    minWidth: 0,
    columnGap: '6px',
    color: theme.colors.text.subdued,
  },
  customerName: {
    color: theme.colors.text.primary,
  },
  reviewTitle: {
    margin: `${theme.spacing[1]} 0 0`,
    ...theme.typography.heading5(),
  },
  reviewText: {
    margin: 0,
    ...theme.typography.paragraph(),
    color: theme.colors.text.secondary,
    whiteSpace: 'pre-wrap',
    overflowWrap: 'anywhere',
  },
  note: {
    margin: `${theme.spacing[4]} 0 0`,
    paddingLeft: '38px',
    ...theme.typography.small(),
    color: theme.colors.text.subdued,
  },
});
