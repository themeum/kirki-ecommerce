import type { ColumnDef } from '@tanstack/react-table';
import { Eye, EyeOff, MessageSquare, ShieldAlert, ShieldCheck, Trash2, Upload } from 'lucide-react';
import { type ReactElement, useCallback, useMemo, useState } from 'react';

import type { DataTableSelectionState } from '@/components/data-table';
import DataTable, { DataTableEmptyState } from '@/components/data-table';
import { actionsColumnMeta } from '@/components/data-table/column-styles';
import DataTableRowActions from '@/components/data-table/data-table-row-actions';
import Button from '@/components/ui/button';
import ReviewModal from '@/features/reviews/components/review-modal/review-modal';
import { reviewColumns } from '@/features/reviews/components/review-table/columns';
import ReviewTableFilters from '@/features/reviews/components/review-table/review-table-filters';
import {
  getReviewActionMessage,
  getReviewBulkActions,
  getReviewBulkMessage,
  getReviewRowActionLabel,
  getReviewRowActions,
  type ReviewRowAction,
} from '@/features/reviews/lib/review-actions';
import type { Review, ReviewList } from '@/features/reviews/schemas/catalog/review';
import { useBulkReviewMutation } from '@/features/reviews/services/review';
import type { ReviewBulkAction, ReviewListFilter } from '@/features/reviews/types';
import { reviewListOptions } from '@/features/reviews/types';
import { useConfirmDelete, useDataTableParams } from '@/hooks';
import { __, _n, sprintf } from '@/wpi18n';

type ReviewTableProps = {
  data?: ReviewList;
  isLoading?: boolean;
};

type OpenReview = {
  id: number;
  isReplyFocused: boolean;
};

const rowActionIcons: Record<ReviewRowAction, ReactElement> = {
  reply: <MessageSquare size={16} />,
  'view-reply': <Eye size={16} />,
  view: <Eye size={16} />,
  approve: <Upload size={16} />,
  unapprove: <ShieldCheck size={16} />,
  hide: <EyeOff size={16} />,
  spam: <ShieldAlert size={16} />,
  delete: <Trash2 size={16} />,
};

const ReviewTable = ({ data, isLoading = false }: ReviewTableProps) => {
  const {
    params,
    pagination,
    sorting,
    onPaginationChange,
    onSortingChange,
    selectionResetKey,
    clearFilters,
  } = useDataTableParams<ReviewListFilter>(reviewListOptions);

  const [openReview, setOpenReview] = useState<OpenReview | null>(null);
  const [selectedIds, setSelectedIds] = useState<string[]>([]);
  const bulkMutation = useBulkReviewMutation();
  const { confirmDelete, confirmDeleteAsync, deleteConfirmation } = useConfirmDelete();

  const rows = useMemo(() => data?.reviews.results ?? [], [data]);
  const openedReview = rows.find((review) => review.id === openReview?.id);
  const productLabel = params.product_id
    ? rows.find((review) => review.product?.id === params.product_id)?.product?.title
    : undefined;

  const bulkActions = useMemo(
    () =>
      getReviewBulkActions(
        rows
          .filter((review) => selectedIds.includes(String(review.id)))
          .map((review) => review.status),
      ),
    [rows, selectedIds],
  );

  const handleRowAction = useCallback(
    (review: Review, action: ReviewRowAction) => {
      if (action === 'reply' || action === 'view-reply' || action === 'view') {
        setOpenReview({ id: review.id, isReplyFocused: action === 'reply' });
        return;
      }

      const runAction = () =>
        bulkMutation.mutate({
          action,
          ids: [review.id],
          message: getReviewActionMessage(action, review.status),
        });

      if (action !== 'delete') {
        runAction();
        return;
      }

      confirmDelete(
        {
          title: __('Delete this review?', 'kirki-ecommerce'),
          description: __(
            "It is removed from the store and from this list. This can't be undone.",
            'kirki-ecommerce',
          ),
        },
        runAction,
      );
    },
    [bulkMutation, confirmDelete],
  );

  const handleBulkApply = useCallback(
    async (action: string, { selectedIds: ids }: DataTableSelectionState) => {
      const reviewIds = ids.map(Number);

      if (
        action === 'delete' &&
        !(await confirmDeleteAsync({
          title: sprintf(
            _n('Delete %d review?', 'Delete %d reviews?', reviewIds.length, 'kirki-ecommerce'),
            reviewIds.length,
          ),
          description: __(
            "They are removed from the store and from this list. This can't be undone.",
            'kirki-ecommerce',
          ),
        }))
      ) {
        throw new Error('Bulk delete cancelled');
      }

      await bulkMutation.mutateAsync({
        action: action as ReviewBulkAction,
        ids: reviewIds,
        message: getReviewBulkMessage(action as ReviewBulkAction, reviewIds.length),
      });
    },
    [bulkMutation, confirmDeleteAsync],
  );

  const columns = useMemo<ColumnDef<Review>[]>(
    () => [
      ...reviewColumns,
      {
        id: 'actions',
        header: '',
        enableSorting: false,
        meta: actionsColumnMeta,
        cell: ({ row }) => (
          <div role="presentation" onClick={(event) => event.stopPropagation()}>
            <DataTableRowActions
              actions={getReviewRowActions(row.original).map((action) => ({
                label: getReviewRowActionLabel(action, row.original.status),
                icon: rowActionIcons[action],
                destructive: action === 'delete',
                onClick: () => handleRowAction(row.original, action),
              }))}
            />
          </div>
        ),
      },
    ],
    [handleRowAction],
  );

  return (
    <>
      <DataTable
        tableId="reviews"
        data={rows}
        columns={columns}
        total={data?.reviews.total}
        pageCount={data?.reviews.last_page ?? 0}
        pagination={pagination}
        onPaginationChange={onPaginationChange}
        sorting={sorting}
        onSortingChange={onSortingChange}
        isLoading={isLoading}
        enableRowSelection
        enableSelectAllMatching={false}
        selectionResetKey={selectionResetKey}
        onRowSelectionChange={(state) => setSelectedIds(state.selectedIds)}
        bulkActions={bulkActions}
        onBulkApply={handleBulkApply}
        onRowClick={(review) => setOpenReview({ id: review.id, isReplyFocused: false })}
        columnPinning={{ right: ['actions'] }}
        toolbar={<ReviewTableFilters counts={data?.counts} productLabel={productLabel} />}
        emptyState={
          <DataTableEmptyState
            title={__('No reviews match', 'kirki-ecommerce')}
            actions={
              <Button variant="secondary" onClick={clearFilters}>
                {__('Clear search and filters', 'kirki-ecommerce')}
              </Button>
            }
          />
        }
      />
      {openedReview && (
        <ReviewModal
          key={openedReview.id}
          review={openedReview}
          isReplyFocused={openReview?.isReplyFocused ?? false}
          onClose={() => setOpenReview(null)}
        />
      )}
      {deleteConfirmation}
    </>
  );
};

ReviewTable.displayName = 'ReviewTable';

export default ReviewTable;
