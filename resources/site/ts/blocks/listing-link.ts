type Item = { id: number; name?: string; title?: string; url?: string | null };

type Option = { value: number; label: string };

type Listing = 'categories' | 'brands' | 'collections';

type Attributes = { id: number; label: string };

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

/** Editor texts of one listing type. */
export function getTexts(listing: Listing) {
  const { __ } = window.wp.i18n;

  return {
    categories: {
      field: __('Category', 'kirki-ecommerce'),
      empty: __('Select a category', 'kirki-ecommerce'),
      missing: __('This category is not available', 'kirki-ecommerce'),
    },
    brands: {
      field: __('Brand', 'kirki-ecommerce'),
      empty: __('Select a brand', 'kirki-ecommerce'),
      missing: __('This brand is not available', 'kirki-ecommerce'),
    },
    collections: {
      field: __('Collection', 'kirki-ecommerce'),
      empty: __('Select a collection', 'kirki-ecommerce'),
      missing: __('This collection is not available', 'kirki-ecommerce'),
    },
  }[listing];
}

/** Text of the link in the editor. */
export function getText(
  listing: Listing,
  { id, label }: Attributes,
  options: Option[] | null,
): string {
  if (!id) {
    return getTexts(listing).empty;
  }

  const item = options?.find((option) => option.value === id);

  if (options && !item) {
    return getTexts(listing).missing;
  }

  return label.trim() || item?.label || '…';
}

function LinkEdit({
  listing,
  attributes,
  setAttributes,
  isSelected,
}: EditProps & { listing: Listing }) {
  const { apiFetch, blockEditor, components, element, i18n } = window.wp;
  const { createElement, useEffect, useState } = element;
  const { __ } = i18n;
  const { id, label } = attributes;

  const [options, setOptions] = useState(null as Option[] | null);
  const [error, setError] = useState('');
  const [isOpen, setIsOpen] = useState(isSelected && !id);

  useEffect(() => {
    let isCurrent = true;

    // shortcut: loads all items of the type, search on the server when stores have thousands.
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
              'The list could not be loaded. You need permission to manage Kirki eCommerce.',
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
      error
        ? createElement(components.Notice, { status: 'error', isDismissible: false }, error)
        : createElement(components.ComboboxControl, {
            ...controlProps,
            label: getTexts(listing).field,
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
        getText(listing, attributes, options),
      ),
    ),
    isSelected && isOpen && popover,
  );
}

/** Makes the editor component of the block that links to one listing type. */
export function createEdit(listing: Listing) {
  return (props: EditProps) => window.wp.element.createElement(LinkEdit, { ...props, listing });
}
