import type { ColumnDef } from '@tanstack/react-table';
import { format } from 'date-fns';
import { BadgeCheck, CornerUpLeft } from 'lucide-react';

import Tooltip from '@/components/ui/tooltip';
import ReviewStatusBadge from '@/features/reviews/components/review-status-badge';
import StarRating from '@/features/reviews/components/star-rating';
import type { Review } from '@/features/reviews/schemas/catalog/review';
import { DATE_FORMATS } from '@/libs/date';
import { theme } from '@/theme';
import { defineStyles, scoped } from '@/theme/mixins';
import { __ } from '@/wpi18n';

const ReviewCell = ({ review }: { review: Review }) => (
  <div css={scoped(styles.review)}>
    <span css={scoped(styles.reviewTop)}>
      <StarRating rating={review.rating} />
      <ReviewStatusBadge status={review.status} />
    </span>
    {review.title && <b css={scoped(styles.title)}>{review.title}</b>}
    {review.content && <span css={scoped(styles.excerpt)}>{review.content}</span>}
    {review.has_reply && (
      <span css={scoped(styles.replied)}>
        <CornerUpLeft size={12} aria-hidden="true" />
        {__('Replied', 'kirki-ecommerce')}
      </span>
    )}
  </div>
);

ReviewCell.displayName = 'ReviewCell';

const VerifiedMark = () => (
  <Tooltip tip={__('Verified buyer', 'kirki-ecommerce')}>
    <span
      css={scoped(styles.verified)}
      aria-label={__('Verified buyer', 'kirki-ecommerce')}
      role="img"
    >
      <BadgeCheck size={14} aria-hidden="true" />
    </span>
  </Tooltip>
);

VerifiedMark.displayName = 'VerifiedMark';

const reviewColumns: ColumnDef<Review>[] = [
  {
    id: 'review',
    header: __('Review', 'kirki-ecommerce'),
    enableSorting: false,
    cell: ({ row }) => <ReviewCell review={row.original} />,
  },
  {
    id: 'product',
    header: __('Product', 'kirki-ecommerce'),
    enableSorting: false,
    cell: ({ row }) => (
      <span css={scoped(styles.product)}>
        {row.original.product?.title ?? __('Deleted product', 'kirki-ecommerce')}
      </span>
    ),
  },
  {
    id: 'customer',
    header: __('Customer', 'kirki-ecommerce'),
    enableSorting: false,
    cell: ({ row }) => (
      <span css={scoped(styles.customer)}>
        {row.original.customer.name || row.original.customer.email || '-'}
        {row.original.is_verified && <VerifiedMark />}
      </span>
    ),
  },
  {
    id: 'created_at',
    header: __('Date', 'kirki-ecommerce'),
    enableSorting: true,
    cell: ({ row }) =>
      row.original.created_at
        ? format(new Date(row.original.created_at), DATE_FORMATS.HUMAN_READABLE_SHORT)
        : '-',
    meta: { cssOverride: { whiteSpace: 'nowrap' } },
  },
];

export { reviewColumns, VerifiedMark };

const styles = defineStyles({
  review: {
    display: 'flex',
    flexDirection: 'column',
    gap: '2px',
    maxWidth: '440px',
    minWidth: 0,
  },
  reviewTop: {
    display: 'flex',
    alignItems: 'center',
    gap: theme.spacing[2],
    marginBottom: '2px',
  },
  title: {
    ...theme.typography.small('semibold'),
    color: theme.colors.text.primary,
  },
  excerpt: {
    ...theme.typography.small(),
    color: theme.colors.text.subdued,
    overflow: 'hidden',
    textOverflow: 'ellipsis',
    whiteSpace: 'nowrap',
  },
  replied: {
    display: 'inline-flex',
    alignItems: 'center',
    gap: theme.spacing[1],
    marginTop: theme.spacing[1],
    ...theme.typography.tiny(),
    color: theme.colors.text.subdued,
  },
  product: {
    display: 'inline-block',
    maxWidth: '180px',
    overflow: 'hidden',
    textOverflow: 'ellipsis',
    whiteSpace: 'nowrap',
    verticalAlign: 'middle',
  },
  customer: {
    display: 'inline-flex',
    alignItems: 'center',
    gap: theme.spacing[1],
    whiteSpace: 'nowrap',
  },
  verified: {
    display: 'inline-flex',
    flex: 'none',
    color: theme.colors.icon.inverse,
    '& svg': {
      fill: theme.colors.icon.brand,
    },
    '& path:first-of-type': {
      stroke: theme.colors.icon.brand,
    },
  },
});
