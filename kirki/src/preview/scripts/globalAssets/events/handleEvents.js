/**
 * Page listeners for the open global assets: close buttons, click outside and Escape.
 * Loaded once from scripts/index.js.
 */
import { handleClick } from './handleClick';
import { handleKeydown } from './handleKeydown';

document.addEventListener('click', handleClick);
document.addEventListener('keydown', handleKeydown);
