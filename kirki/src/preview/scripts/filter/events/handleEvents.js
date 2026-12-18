/**
 * Page listeners of the filters. Delegated, so re-rendered and later-loaded options work too.
 * Imported once from ../filter.js.
 */
import { handleChange } from './handleChange';
import { handleInput } from './handleInput';
import { handleClick } from './handleClick';
import { handleKeydown } from './handleKeydown';
import { closeDropdownsOutside } from '../dropdown';
import { clearPointerFocus, startPriceDrag } from '../price';

document.addEventListener('change', handleChange);
document.addEventListener('input', handleInput);
document.addEventListener('click', handleClick);
document.addEventListener('click', closeDropdownsOutside);
document.addEventListener('keydown', handleKeydown);
document.addEventListener('pointerdown', startPriceDrag);
document.addEventListener('focusout', clearPointerFocus);
