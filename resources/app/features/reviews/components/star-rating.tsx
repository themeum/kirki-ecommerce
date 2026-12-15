import { Star } from 'lucide-react';

import { theme } from '@/theme';
import { defineStyles, scoped } from '@/theme/mixins';
import { __, sprintf } from '@/wpi18n';

type StarRatingProps = {
  rating: number;
  size?: number;
};

const StarRating = ({ rating, size = 12 }: StarRatingProps) => {
  const rounded = Math.round(rating);

  return (
    <span
      role="img"
      aria-label={sprintf(__('%s out of 5 stars', 'kirki-ecommerce'), rating)}
      css={scoped(styles.row)}
    >
      {[1, 2, 3, 4, 5].map((position) => (
        <Star
          key={position}
          size={size}
          aria-hidden="true"
          css={scoped(position <= rounded ? styles.on : styles.off)}
        />
      ))}
    </span>
  );
};

StarRating.displayName = 'StarRating';

export default StarRating;

const styles = defineStyles({
  row: {
    display: 'inline-flex',
    gap: '1px',
    verticalAlign: 'middle',
    flex: 'none',
  },
  on: {
    color: theme.colors.icon.highlight,
    fill: theme.colors.icon.highlight,
  },
  off: {
    color: theme.colors.border.default,
    fill: theme.colors.border.default,
  },
});
