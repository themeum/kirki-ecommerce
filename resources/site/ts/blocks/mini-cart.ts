type EditProps = { attributes: Record<string, unknown> };

type BlockSettings = { allowedBlocks?: string[] };

const NAME = 'kirki-ecommerce/mini-cart';

/** Adds the Mini Cart to the fixed list of blocks that the Navigation block accepts. */
export function allowInNavigation(settings: BlockSettings, name: string): BlockSettings {
  const { allowedBlocks } = settings;

  // WordPress can run this filter more than one time on the same block.
  if (name !== 'core/navigation' || !allowedBlocks || allowedBlocks.includes(NAME)) {
    return settings;
  }

  return { ...settings, allowedBlocks: [...allowedBlocks, NAME] };
}

/** Shows the PHP output of the block. It is disabled, so a click selects the block and does not open the cart. */
export function edit({ attributes }: EditProps) {
  const { blockEditor, components, element, serverSideRender } = window.wp;
  const { createElement } = element;

  return createElement(
    'div',
    blockEditor.useBlockProps(),
    createElement(
      components.Disabled,
      null,
      createElement(serverSideRender, { block: NAME, attributes }),
    ),
  );
}
