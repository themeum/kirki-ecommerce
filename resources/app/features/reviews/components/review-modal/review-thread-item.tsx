import type { ReactNode } from 'react';

import { theme } from '@/theme';
import { defineStyles, flexCenter, scoped, scopedMerge } from '@/theme/mixins';
import { createAcronym } from '@/utils';

type ReviewThreadItemProps = {
  name: string;
  author: 'customer' | 'store';
  isConnected?: boolean;
  children: ReactNode;
};

const ReviewThreadItem = ({
  name,
  author,
  isConnected = false,
  children,
}: ReviewThreadItemProps) => {
  const [firstName, ...otherNames] = name.trim().split(/\s+/);
  const initials = createAcronym({ first_name: firstName, last_name: otherNames.pop() });

  return (
    <div css={scoped(styles.item)}>
      <div css={scoped(styles.rail)} aria-hidden="true">
        <span css={scopedMerge(styles.avatar, styles.authors[author])}>{initials}</span>
        {isConnected && <span css={scoped(styles.connector)} />}
      </div>
      <div css={scopedMerge(styles.content, isConnected && styles.contentConnected)}>
        {children}
      </div>
    </div>
  );
};

ReviewThreadItem.displayName = 'ReviewThreadItem';

export default ReviewThreadItem;

const styles = defineStyles({
  item: {
    display: 'flex',
    gap: '10px',
  },
  rail: {
    display: 'flex',
    flexDirection: 'column',
    alignItems: 'center',
    flex: 'none',
  },
  avatar: {
    ...flexCenter(),
    width: '28px',
    height: '28px',
    flexShrink: 0,
    borderRadius: theme.radius.full,
    ...theme.typography.micro('semibold'),
  },
  authors: {
    customer: {
      backgroundColor: theme.colors.background.fillSuccessSecondary,
      color: theme.colors.text.success,
    },
    store: {
      backgroundColor: theme.colors.background.inverse,
      color: theme.colors.text.light,
    },
  },
  connector: {
    flex: 1,
    width: '1px',
    backgroundColor: theme.colors.border.default,
  },
  content: {
    flex: 1,
    minWidth: 0,
    display: 'flex',
    flexDirection: 'column',
    gap: theme.spacing[1],
  },
  contentConnected: {
    paddingBottom: theme.spacing[4],
  },
});
