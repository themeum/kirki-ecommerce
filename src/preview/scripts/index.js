// window.IFRAME_ID and window.kirkiPreview come from Kirki's kirki.min.js (loaded first).
window.kirkiPreviewScripts = window.kirkiPreviewScripts || [];

require('./globalAssets/events/handleEvents');
require('./addToCart/addToCart');
require('./viewCart/viewCart');
require('./addToWishlist/addToWishlist');
require('./ProductDetails/addToCart');
require('./ProductDetails/quantityStepper');
require('./ProductDetails/variants');
require('./quickView/quickView');
require('./filter/filter');
