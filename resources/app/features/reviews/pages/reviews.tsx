import NotFoundState from '@/components/ui/not-found-state';
import { Page, PageContent, PageHeading } from '@/components/ui/page';
import QueryErrorState from '@/components/ui/query-error-state';
import ReviewSummary from '@/features/reviews/components/review-summary';
import ReviewTable from '@/features/reviews/components/review-table/review-table';
import { useReviewsQuery } from '@/features/reviews/services/review';
import type { ReviewListFilter } from '@/features/reviews/types';
import { reviewListOptions } from '@/features/reviews/types';
import { useDataTableParams } from '@/hooks';
import { ReviewEmptyStateIcon } from '@/icons/empty-state';
import { isDefined } from '@/utils/object';
import { __ } from '@/wpi18n';

const Reviews = () => {
  const { params } = useDataTableParams<ReviewListFilter>(reviewListOptions);
  const { data, isFetching, isError, refetch, isFetched } = useReviewsQuery(params);

  const showNoRecordState =
    isFetched &&
    isDefined(data) &&
    isDefined(data.reviews.has_records) &&
    !data.reviews.has_records;

  return (
    <Page>
      <PageHeading text={__('Reviews', 'kirki-ecommerce')} />
      <PageContent>
        {isError ? (
          <QueryErrorState onRetry={() => void refetch()} isRetrying={isFetching} />
        ) : showNoRecordState ? (
          <NotFoundState
            icon={<ReviewEmptyStateIcon />}
            text={__('No reviews yet', 'kirki-ecommerce')}
            description={__(
              'Your first five-star moment is on its way. When customers review what they bought, it lands right here.',
              'kirki-ecommerce',
            )}
          />
        ) : (
          <>
            <ReviewSummary />
            <ReviewTable data={data} isLoading={isFetching} />
          </>
        )}
      </PageContent>
    </Page>
  );
};

Reviews.displayName = 'Reviews';

export default Reviews;
