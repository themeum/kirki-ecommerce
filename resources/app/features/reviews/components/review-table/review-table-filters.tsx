import { memo } from 'react';

import ActionGroup from '@/components/ui/action-group';
import Flex from '@/components/ui/flex';
import Searchbox from '@/components/ui/searchbox';
import FilterPopup from '@/features/reviews/components/review-table/filter-popup/filter-popup';
import type { ReviewStatusCounts } from '@/features/reviews/schemas/catalog/review';
import { reviewListOptions } from '@/features/reviews/types';
import { useDataTableParams } from '@/hooks';
import { theme } from '@/theme';
import { defineStyles } from '@/theme/mixins';

type ReviewTableFiltersProps = {
  counts?: ReviewStatusCounts;
  productLabel?: string;
};

const ReviewTableFilters = memo(({ counts, productLabel }: ReviewTableFiltersProps) => {
  const { params, setParam } = useDataTableParams(reviewListOptions);

  return (
    <Flex cssOverride={styles.wrapper}>
      <div style={{ width: '220px' }}>
        <Searchbox
          onChange={(value) => setParam('search', value)}
          value={params.search || ''}
          delay={500}
          clearable
        />
      </div>
      <ActionGroup>
        <FilterPopup counts={counts} productLabel={productLabel} />
      </ActionGroup>
    </Flex>
  );
});

ReviewTableFilters.displayName = 'ReviewTableFilters';

export default ReviewTableFilters;

const styles = defineStyles({
  wrapper: {
    padding: `${theme.spacing[4]} ${theme.spacing[3]}`,
  },
});
