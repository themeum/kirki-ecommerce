import { memo } from 'react';

import DataTableFilterPopover from '@/components/data-table/data-table-filter-popover';
import Flex from '@/components/ui/flex';
import Label from '@/components/ui/label';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import ProductFilter from '@/features/reviews/components/review-table/filter-popup/product-filter';
import type { ReviewStatusCounts } from '@/features/reviews/schemas/catalog/review';
import { useReviewSummaryQuery } from '@/features/reviews/services/review';
import type { ReviewListFilter } from '@/features/reviews/types';
import { reviewListOptions, reviewStatusOptions } from '@/features/reviews/types';
import { useFilterDraft } from '@/hooks';
import { __, _n, sprintf } from '@/wpi18n';

type ReviewFilterDraft = {
  status: string;
  rating: string | number;
  product_id: string | number;
  needs_reply: number;
};

type FilterPopupProps = {
  counts?: ReviewStatusCounts;
  productLabel?: string;
};

const NEEDS_REPLY = 'needs_reply';

const EMPTY_FILTERS: ReviewFilterDraft = {
  status: 'all',
  rating: 'all',
  product_id: 'all',
  needs_reply: 0,
};

const ratingOptions = [
  { value: 'all', title: __('All ratings', 'kirki-ecommerce') },
  ...[5, 4, 3, 2, 1].map((rating) => ({
    value: String(rating),
    title: sprintf(_n('%d star', '%d stars', rating, 'kirki-ecommerce'), rating),
  })),
];

const FilterPopup = memo(({ counts, productLabel }: FilterPopupProps) => {
  const { draft, appliedCount, setDraftValue, handleOpen, handleClose, handleApply, handleClear } =
    useFilterDraft<ReviewListFilter, ReviewFilterDraft>(reviewListOptions, EMPTY_FILTERS);
  const { data: summary } = useReviewSummaryQuery();

  const statusOptions = [
    ...reviewStatusOptions.map((option) => ({
      ...option,
      count: counts?.[option.value as keyof ReviewStatusCounts],
    })),
    {
      value: NEEDS_REPLY,
      title: __('Need a reply', 'kirki-ecommerce'),
      count: summary?.needs_reply_count,
    },
  ];

  const handleStatusChange = (value: string) => {
    const isNeedsReply = value === NEEDS_REPLY;

    setDraftValue('needs_reply', isNeedsReply ? 1 : 0);
    setDraftValue('status', isNeedsReply ? 'all' : value);
  };

  return (
    <DataTableFilterPopover
      appliedCount={appliedCount}
      onOpen={handleOpen}
      onClose={handleClose}
      onApply={handleApply}
      onClear={handleClear}
      contentCssOverride={{ minHeight: '264px' }}
    >
      <Flex direction="column" gap={2}>
        <Label>{__('Status', 'kirki-ecommerce')}</Label>
        <Select
          value={draft.needs_reply ? NEEDS_REPLY : draft.status}
          onValueChange={handleStatusChange}
        >
          <SelectTrigger>
            <SelectValue placeholder={__('Select', 'kirki-ecommerce')} />
          </SelectTrigger>
          <SelectContent>
            {statusOptions.map(({ value, title, count }) => (
              <SelectItem key={value} value={String(value)}>
                {count === undefined ? title : `${title} (${count})`}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </Flex>
      <Flex direction="column" gap={2}>
        <Label>{__('Rating', 'kirki-ecommerce')}</Label>
        <Select
          value={String(draft.rating)}
          onValueChange={(value) =>
            setDraftValue('rating', value === 'all' ? 'all' : Number(value))
          }
        >
          <SelectTrigger>
            <SelectValue placeholder={__('Select', 'kirki-ecommerce')} />
          </SelectTrigger>
          <SelectContent>
            {ratingOptions.map((option) => (
              <SelectItem key={option.value} value={option.value}>
                {option.title}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </Flex>
      <ProductFilter
        value={draft.product_id}
        selectedLabel={productLabel}
        onChange={(value) => setDraftValue('product_id', value)}
      />
    </DataTableFilterPopover>
  );
});

FilterPopup.displayName = 'FilterPopup';

export default FilterPopup;
