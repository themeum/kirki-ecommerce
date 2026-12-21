import { useState } from 'react';

import Combobox from '@/components/ui/combobox';
import Flex from '@/components/ui/flex';
import Label from '@/components/ui/label';
import { useProductsQuery } from '@/features/products';
import useDebounce from '@/hooks/use-debounce';
import { __, sprintf } from '@/wpi18n';

type ProductFilterProps = {
  value: string | number;
  selectedLabel?: string;
  onChange: (value: string | number) => void;
};

const ProductFilter = ({ value, selectedLabel, onChange }: ProductFilterProps) => {
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search);
  const { data } = useProductsQuery({ search: debouncedSearch, limit: 20 });

  const productOptions = (data?.results ?? []).map((product) => ({
    label: product.title,
    value: String(product.id),
  }));

  const isSelectedListed =
    value === 'all' || productOptions.some((option) => option.value === String(value));

  const options = [
    { label: __('All products', 'kirki-ecommerce'), value: 'all' },
    ...(isSelectedListed
      ? []
      : [
          {
            label: selectedLabel ?? sprintf(__('Product #%s', 'kirki-ecommerce'), value),
            value: String(value),
          },
        ]),
    ...productOptions,
  ];

  const handleChange = (next: string | string[]) => {
    const selected = Array.isArray(next) ? next[0] : next;
    onChange(!selected || selected === 'all' ? 'all' : Number(selected));
  };

  return (
    <Flex direction="column" gap={2}>
      <Label>{__('Product', 'kirki-ecommerce')}</Label>
      <Combobox
        options={options}
        value={String(value)}
        onChange={handleChange}
        onSearchChange={setSearch}
        searchPlaceholder={__('Search products', 'kirki-ecommerce')}
      />
    </Flex>
  );
};

ProductFilter.displayName = 'ProductFilter';

export default ProductFilter;
