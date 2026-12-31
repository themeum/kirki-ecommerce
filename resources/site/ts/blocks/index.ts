import { allowInNavigation, edit as editMiniCart } from './mini-cart';
import { edit as editStoreLink } from './store-link';

const { registerBlockType } = window.wp.blocks;
const save = () => null;

window.wp.hooks.addFilter(
  'blocks.registerBlockType',
  'kirki-ecommerce/mini-cart-in-navigation',
  allowInNavigation,
);

// Titles, attributes and the other settings come from the PHP classes in app/Blocks.
registerBlockType('kirki-ecommerce/mini-cart', { edit: editMiniCart, save });
registerBlockType('kirki-ecommerce/store-link', { edit: editStoreLink, save });
