import Badge, { type BadgeVariant } from '@/components/ui/badge';
import type { ReviewStatus } from '@/features/reviews/types';
import { reviewStatusLabels } from '@/features/reviews/types';

type ReviewStatusBadgeProps = {
  status: ReviewStatus;
};

const badgeVariants: Record<ReviewStatus, BadgeVariant> = {
  pending: 'warning',
  approved: 'success',
  hidden: 'default',
  spam: 'destructive',
};

const ReviewStatusBadge = ({ status }: ReviewStatusBadgeProps) => {
  if (status === 'approved') {
    return null;
  }

  return (
    <Badge variant={badgeVariants[status]} size="sm">
      {reviewStatusLabels[status]}
    </Badge>
  );
};

ReviewStatusBadge.displayName = 'ReviewStatusBadge';

export default ReviewStatusBadge;
