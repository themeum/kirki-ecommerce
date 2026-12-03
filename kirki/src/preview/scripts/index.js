// window.IFRAME_ID and window.kirkiPreview come from Kirki's kirki.min.js (loaded first).
window.kirkiPreviewScripts = window.kirkiPreviewScripts || [];

require('./globalAssets/events/handleEvents');
require('./addToCart/addToCart');
require('./viewCart/viewCart');
require('./addToWishlist/addToWishlist');
require('./quickView/quickView');
require('./cart/cartLines');
require('./cart/cartWrapper');
require('./ProductDetails/addToCart');
require('./ProductDetails/quantityStepper');
require('./ProductDetails/variants');
require('./ProductDetails/gallery');
require('./filter/filter');
require('./currencyDropdown/currencyDropdown');
