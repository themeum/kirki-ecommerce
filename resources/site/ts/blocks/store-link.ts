type Item = { id: number; name?: string; title?: string; url?: string | null };

type Option = { value: number; label: string };

type Attributes = { listing: string; id: number; label: string };

type EditProps = {
  attributes: Attributes;
  setAttributes: (attributes: Partial<Attributes>) => void;
  isSelected: boolean;
};

/** Options for the selector. An item without a page address is not active. */
export function toOptions(items: Item[]): Option[] {
  return items
    .filter((item) => item.url)
    .map((item) => ({ value: item.id, label: item.name ?? item.title ?? '' }));
}

/** Text of the link in the editor. */
export function getText({ id, label }: Attributes, options: Option[] | null): string {
  const { __ } = window.wp.i18n;

  if (!id) {
    return __('Select a store page', 'kirki-ecommerce');
  }

  const item = options?.find((option) => option.value === id);

  if (options && !item) {
    return __('This store page is not available', 'kirki-ecommerce');
  }

  return label.trim() || item?.label || '…';
}

export function edit({ attributes, setAttributes, isSelected }: EditProps) {
  const { apiFetch, blockEditor, components, element, i18n } = window.wp;
  const { createElement, useEffect, useState } = element;
  const { __ } = i18n;
  const { listing, id, label } = attributes;

  const [options, setOptions] = useState(null as Option[] | null);
  const [error, setError] = useState('');
  const [isOpen, setIsOpen] = useState(isSelected && !id);

  useEffect(() => {
    let isCurrent = true;
    setOptions(null);
    setError('');

    // shortcut: loads all items of one type, search on the server when stores have thousands.
    apiFetch({ path: `/kirki/ecommerce/v1/${listing}?limit=-1` })
      .then((response: { data: { results: Item[] } }) => {
        if (isCurrent) {
          setOptions(toOptions(response.data.results));
        }
      })
      .catch(() => {
        if (isCurrent) {
          setError(
            __(
              'The store pages could not be loaded. You need permission to manage Kirki eCommerce.',
              'kirki-ecommerce',
            ),
          );
        }
      });

    return () => {
      isCurrent = false;
    };
  }, [listing]);

  const controlProps = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

  const popover = createElement(
    components.Popover,
    { placement: 'bottom-start', shift: true, onClose: () => setIsOpen(false) },
    createElement(
      'div',
      { style: { width: 280, padding: 16, display: 'grid', gap: 16 } },
      createElement(components.SelectControl, {
        ...controlProps,
        label: __('Type', 'kirki-ecommerce'),
        value: listing,
        options: [
          { value: 'categories', label: __('Category', 'kirki-ecommerce') },
          { value: 'brands', label: __('Brand', 'kirki-ecommerce') },
          { value: 'collections', label: __('Collection', 'kirki-ecommerce') },
        ],
        onChange: (value: string) => setAttributes({ listing: value, id: 0 }),
      }),
      error
        ? createElement(components.Notice, { status: 'error', isDismissible: false }, error)
        : createElement(components.ComboboxControl, {
            ...controlProps,
            label: __('Page', 'kirki-ecommerce'),
            value: id || null,
            options: options ?? [],
            onChange: (value: number | null) => setAttributes({ id: value ?? 0 }),
          }),
      createElement(components.TextControl, {
        ...controlProps,
        label: __('Label', 'kirki-ecommerce'),
        help: __('Leave empty to use the current name.', 'kirki-ecommerce'),
        value: label,
        onChange: (value: string) => setAttributes({ label: value }),
      }),
    ),
  );

  return createElement(
    'div',
    blockEditor.useBlockProps({ className: 'wp-block-navigation-item wp-block-navigation-link' }),
    createElement(
      'button',
      {
        type: 'button',
        className: 'wp-block-navigation-item__content',
        style: {
          padding: 0,
          border: 0,
          background: 'none',
          color: 'inherit',
          font: 'inherit',
          cursor: 'pointer',
        },
        'aria-expanded': isSelected && isOpen,
        onClick: () => setIsOpen(true),
      },
      createElement(
        'span',
        { className: 'wp-block-navigation-item__label' },
        getText(attributes, options),
      ),
    ),
    isSelected && isOpen && popover,
  );
}
