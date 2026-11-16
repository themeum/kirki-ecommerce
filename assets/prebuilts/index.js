import { PREBUILTS_BASE_URL } from '../../conf';

const productBase = `${PREBUILTS_BASE_URL}/product`;
const cartBase = `${PREBUILTS_BASE_URL}/cart`;

export const PRODUCT_PREBUILTS = {
	src: `${productBase}/all.json`,
	srcDark: `${productBase}/all.json`,
	BASE: productBase,
	type: 'element',
};

export const CART_PREBUILTS = {
	src: `${cartBase}/all.json`,
	srcDark: `${cartBase}/all.json`,
	BASE: cartBase,
	type: 'element',
};
