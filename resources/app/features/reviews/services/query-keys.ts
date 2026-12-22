import type { ReviewListFilter } from '@/features/reviews/types';
import type { ListParams } from '@/types/list-state';

const reviewKeys = {
  all: ['Reviews'] as const,
  lists: () => [...reviewKeys.all, 'list'] as const,
  list: (params?: ListParams<ReviewListFilter>) => [...reviewKeys.lists(), params] as const,
  summary: () => [...reviewKeys.all, 'summary'] as const,
};

export { reviewKeys };
