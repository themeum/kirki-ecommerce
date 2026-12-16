/**
 * API endpoint constants for the site bundle.
 * All paths are relative to the REST base URL defined in window.kirki_ecommerce.rest_url_base.
 */

export const ENDPOINTS = {
  cart: {
    root: '/cart',
    items: '/cart/items',
    item: (id: number) => `/cart/items/${id}`,
    coupon: '/cart/coupon',
    shipping: '/cart/shipping',
  },
  checkout: {
    root: '/checkout',
  },
  account: {
    root: '/account',
    profile: '/account/profile',
    passwordChange: '/account/password-change',
    addresses: '/account/addresses',
    addressSingle: (id: number | string) => `/account/addresses/${id}`,
    addressSetDefault: (id: number | string) => `/account/addresses/${id}/set-default`,
    orders: '/account/orders',
    reviews: '/account/reviews',
    reviewSingle: (id: number) => `/account/reviews/${id}`,
    resendVerificationEmail: '/account/resend-verification-email',
  },
  reviewEmailPreference: '/review-emails/preference',
  products: {
    reviews: (id: number) => `/products/${id}/reviews`,
  },
  wishlist: {
    root: '/account/wishlist',
    remove: (id: number) => `/account/wishlist/${id}`,
    empty: '/account/wishlist/empty',
  },
} as const;
