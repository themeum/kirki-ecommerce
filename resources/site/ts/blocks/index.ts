import { brandIcon, categoryIcon, collectionIcon, miniCartIcon } from './icons';
import { createEdit } from './listing-link';
import { allowInNavigation, edit as editMiniCart } from './mini-cart';

const { registerBlockType } = window.wp.blocks;
const save = () => null;

window.wp.hooks.addFilter(
  'blocks.registerBlockType',
  'kirki-ecommerce/mini-cart-in-navigation',
  allowInNavigation,
);

// Titles, attributes and the other settings come from the PHP classes in app/Blocks.
registerBlockType('kirki-ecommerce/mini-cart', { icon: miniCartIcon, edit: editMiniCart, save });
registerBlockType('kirki-ecommerce/product-category-link', {
  icon: categoryIcon,
  edit: createEdit('categories'),
  save,
});
registerBlockType('kirki-ecommerce/product-brand-link', {
  icon: brandIcon,
  edit: createEdit('brands'),
  save,
});
registerBlockType('kirki-ecommerce/product-collection-link', {
  icon: collectionIcon,
  edit: createEdit('collections'),
  save,
});
