import { ExternalLink, Link } from 'lucide-react';

import type { DataTableRowAction } from '@/components/data-table/types';
import { copyToClipboard } from '@/utils';
import { __ } from '@/wpi18n';

/** Row actions for an item with a storefront page. An item without a page address gets none. */
export const getStorefrontLinkActions = (url: string | null | undefined): DataTableRowAction[] =>
  url
    ? [
        {
          label: __('View page', 'kirki-ecommerce'),
          icon: <ExternalLink size={16} />,
          onClick: () => {
            window.open(url, '_blank');
          },
        },
        {
          label: __('Copy link', 'kirki-ecommerce'),
          icon: <Link size={16} />,
          onClick: () => {
            void copyToClipboard(url);
          },
        },
      ]
    : [];
