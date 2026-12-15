import { Check, ChevronRight, Clock, MessageSquare, Star } from 'lucide-react';
import type { ReactNode } from 'react';

import { Card } from '@/components/ui/card';
import StarRating from '@/features/reviews/components/star-rating';
import { useReviewSummaryQuery } from '@/features/reviews/services/review';
import type { ReviewListFilter } from '@/features/reviews/types';
import { reviewListOptions } from '@/features/reviews/types';
import { useDataTableParams } from '@/hooks';
import { theme } from '@/theme';
import { defineStyles, scoped, scopedMerge } from '@/theme/mixins';
import { __, _n, sprintf } from '@/wpi18n';

type WorkTileProps = {
  icon: ReactNode;
  count: number;
  label: string;
  hint: string;
  tone: 'warning' | 'critical';
  isActive: boolean;
  onClick: () => void;
};

const WorkTile = ({ icon, count, label, hint, tone, isActive, onClick }: WorkTileProps) => {
  if (count === 0) {
    return (
      <div css={scopedMerge(styles.tile, styles.tileDone)}>
        <span css={scopedMerge(styles.tileIcon, styles.iconDone)}>
          <Check size={15} aria-hidden="true" />
        </span>
        <span css={scoped(styles.tileText)}>{label}</span>
        <small css={scoped(styles.tileHint)}>{__('All caught up', 'kirki-ecommerce')}</small>
      </div>
    );
  }

  return (
    <button
      type="button"
      aria-pressed={isActive}
      onClick={onClick}
      css={scopedMerge(styles.tile, styles.tileButton, isActive && styles.tileActive)}
    >
      <span
        css={scopedMerge(
          styles.tileIcon,
          tone === 'warning' ? styles.iconWarning : styles.iconCritical,
        )}
      >
        {icon}
      </span>
      <span css={scoped(styles.tileText)}>
        <b css={scoped(styles.tileCount)}>{count}</b>
        {label}
      </span>
      <small css={scoped(styles.tileHint)}>{hint}</small>
      <ChevronRight size={14} aria-hidden="true" css={scoped(styles.chevron)} />
    </button>
  );
};

WorkTile.displayName = 'WorkTile';

const ReviewSummary = () => {
  const { data } = useReviewSummaryQuery();
  const { params, setParam, setParams } = useDataTableParams<ReviewListFilter>(reviewListOptions);

  if (!data || data.count === 0) {
    return null;
  }

  const isPendingActive = params.status === 'pending' && !params.needs_reply;
  const isNeedsReplyActive = Boolean(params.needs_reply);

  return (
    <Card cssOverride={styles.card}>
      <div css={scoped(styles.average)}>
        <b css={scoped(styles.averageValue)}>{(data.average ?? 0).toFixed(1)}</b>
        <StarRating rating={data.average ?? 0} size={18} />
        <span css={scoped(styles.muted)}>
          {sprintf(
            _n('%d published review', '%d published reviews', data.count, 'kirki-ecommerce'),
            data.count,
          )}
        </span>
      </div>
      <div css={scoped(styles.bars)}>
        {[5, 4, 3, 2, 1].map((rating) => {
          const count = data.breakdown[String(rating)] ?? 0;
          const isActive = params.rating === rating;

          return (
            <button
              key={rating}
              type="button"
              aria-pressed={isActive}
              aria-label={sprintf(
                __('%1$d stars: %2$d reviews. Show only these', 'kirki-ecommerce'),
                rating,
                count,
              )}
              onClick={() => setParam('rating', isActive ? undefined : rating)}
              css={scopedMerge(styles.bar, isActive && styles.barActive)}
            >
              <span css={scoped(styles.barLabel)}>
                {rating}
                <Star size={11} aria-hidden="true" css={scoped(styles.barStar)} />
              </span>
              <span css={scoped(styles.barTrack)}>
                <span
                  css={scoped(styles.barFill)}
                  style={{ width: `${Math.round((count / data.count) * 100)}%` }}
                />
              </span>
              <span css={scoped(styles.barCount)}>{count}</span>
            </button>
          );
        })}
      </div>
      <div css={scoped(styles.tiles)}>
        <WorkTile
          icon={<Clock size={15} aria-hidden="true" />}
          count={data.pending_count}
          label={__('To publish', 'kirki-ecommerce')}
          hint={__('Waiting for your review', 'kirki-ecommerce')}
          tone="warning"
          isActive={isPendingActive}
          onClick={() =>
            setParams({
              status: isPendingActive ? undefined : 'pending',
              needs_reply: undefined,
              rating: undefined,
              product_id: undefined,
            })
          }
        />
        <WorkTile
          icon={<MessageSquare size={15} aria-hidden="true" />}
          count={data.needs_reply_count}
          label={__('Need a reply', 'kirki-ecommerce')}
          hint={__('Published with no reply yet', 'kirki-ecommerce')}
          tone="critical"
          isActive={isNeedsReplyActive}
          onClick={() =>
            setParams({
              needs_reply: isNeedsReplyActive ? undefined : 1,
              status: undefined,
              rating: undefined,
              product_id: undefined,
            })
          }
        />
      </div>
    </Card>
  );
};

ReviewSummary.displayName = 'ReviewSummary';

export default ReviewSummary;

const styles = defineStyles({
  card: {
    display: 'grid',
    gridTemplateColumns: 'auto minmax(220px, 1fr) minmax(260px, 300px)',
    alignItems: 'stretch',
    padding: 0,
    marginBottom: theme.spacing[4],
    overflow: 'hidden',
    '@media (max-width: 900px)': {
      gridTemplateColumns: 'auto 1fr',
    },
    '@media (max-width: 560px)': {
      gridTemplateColumns: '1fr',
    },
  },
  average: {
    display: 'grid',
    justifyItems: 'start',
    alignContent: 'center',
    gap: theme.spacing[1],
    padding: `${theme.spacing[5]} ${theme.spacing[6]}`,
  },
  averageValue: {
    ...theme.typography.heading2(),
    fontVariantNumeric: 'tabular-nums',
  },
  muted: {
    ...theme.typography.tiny(),
    color: theme.colors.text.subdued,
  },
  bars: {
    display: 'flex',
    flexDirection: 'column',
    justifyContent: 'center',
    gap: '2px',
    padding: `${theme.spacing[4]} ${theme.spacing[6]} ${theme.spacing[4]} 0`,
    '@media (max-width: 560px)': {
      padding: `0 ${theme.spacing[4]} ${theme.spacing[4]}`,
    },
  },
  bar: {
    display: 'grid',
    gridTemplateColumns: '30px 1fr 36px',
    alignItems: 'center',
    gap: theme.spacing[2],
    padding: `2px ${theme.spacing[2]}`,
    border: 'none',
    borderRadius: theme.radius.md,
    background: 'none',
    ...theme.typography.tiny(),
    color: theme.colors.text.secondary,
    textAlign: 'left',
    cursor: 'pointer',
    '&:hover': {
      backgroundColor: theme.colors.background.surfaceAlt,
    },
    '&:focus-visible': {
      outline: `2px solid ${theme.colors.border.ring}`,
      outlineOffset: '1px',
    },
  },
  barActive: {
    backgroundColor: theme.colors.background.surfaceAlt,
    boxShadow: `inset 0 0 0 1px ${theme.colors.border.ring}`,
  },
  barLabel: {
    display: 'inline-flex',
    alignItems: 'center',
    gap: '2px',
  },
  barStar: {
    color: theme.colors.icon.highlight,
    fill: theme.colors.icon.highlight,
  },
  barTrack: {
    height: '6px',
    borderRadius: theme.radius.full,
    backgroundColor: theme.colors.background.surfaceSecondary,
    overflow: 'hidden',
  },
  barFill: {
    display: 'block',
    height: '100%',
    borderRadius: theme.radius.full,
    backgroundColor: theme.colors.background.fillHighlight,
  },
  barCount: {
    textAlign: 'right',
    fontVariantNumeric: 'tabular-nums',
  },
  tiles: {
    display: 'flex',
    flexDirection: 'column',
    justifyContent: 'center',
    gap: theme.spacing[2],
    padding: theme.spacing[3],
    borderLeft: `1px solid ${theme.colors.border.alt}`,
    backgroundColor: theme.colors.background.surfaceAlt,
    '@media (max-width: 900px)': {
      gridColumn: '1 / -1',
      borderLeft: 'none',
      borderTop: `1px solid ${theme.colors.border.alt}`,
    },
  },
  tile: {
    display: 'grid',
    gridTemplateColumns: '30px 1fr auto',
    gridTemplateRows: 'auto auto',
    columnGap: theme.spacing[3],
    alignItems: 'center',
    padding: `${theme.spacing[2]} ${theme.spacing[3]}`,
    border: `1px solid ${theme.colors.border.alt}`,
    borderRadius: theme.radius.lg,
    backgroundColor: theme.colors.background.surface,
    textAlign: 'left',
    color: 'inherit',
  },
  tileButton: {
    font: 'inherit',
    cursor: 'pointer',
    '&:hover': {
      borderColor: theme.colors.border.hover,
      boxShadow: theme.shadow.sm,
    },
    '&:focus-visible': {
      outline: `2px solid ${theme.colors.border.ring}`,
      outlineOffset: '2px',
    },
  },
  tileActive: {
    borderColor: theme.colors.border.ring,
    boxShadow: `0 0 0 1px ${theme.colors.border.ring}`,
  },
  tileDone: {
    borderStyle: 'dashed',
    backgroundColor: 'transparent',
  },
  tileIcon: {
    gridRow: '1 / 3',
    width: '30px',
    height: '30px',
    borderRadius: theme.radius.lg,
    display: 'grid',
    placeItems: 'center',
  },
  iconWarning: {
    backgroundColor: theme.colors.background.fillWarningSecondary,
    color: theme.colors.icon.warning,
  },
  iconCritical: {
    backgroundColor: theme.colors.background.fillCriticalSecondary,
    color: theme.colors.icon.critical,
  },
  iconDone: {
    backgroundColor: theme.colors.background.fillSuccessSecondary,
    color: theme.colors.icon.success,
  },
  tileText: {
    display: 'flex',
    alignItems: 'baseline',
    gap: theme.spacing[2],
    ...theme.typography.small('medium'),
  },
  tileCount: {
    ...theme.typography.heading4(),
    fontVariantNumeric: 'tabular-nums',
  },
  tileHint: {
    gridColumn: 2,
    ...theme.typography.tiny(),
    color: theme.colors.text.subdued,
  },
  chevron: {
    gridColumn: 3,
    gridRow: '1 / 3',
    color: theme.colors.icon.secondary,
  },
});
