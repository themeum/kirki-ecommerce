// The Insert-panel prebuilts (assets/prebuilts) and template pages (assets/pages) are served locally for now.
// Put the S3/CloudFront URL here when we have it: production builds (`npm run build`) then load from it,
// dev builds (`npm run dev`) keep the local assets. Empty means local in every build.
const S3_ASSET_BASE_URL = "";

const LOCAL_ASSET_BASE_URL = window.wp_kirki_ecommerce.ecommerceAssetBaseUrl;

export const ECOMMERCE_ASSET_BASE_URL =
  process.env.BUILD_ENV === "production" && S3_ASSET_BASE_URL
    ? S3_ASSET_BASE_URL
    : LOCAL_ASSET_BASE_URL;
export const PREBUILTS_BASE_URL = ECOMMERCE_ASSET_BASE_URL + "/prebuilts";
export const PREBUILT_TEMPLATE_PAGES_URL = ECOMMERCE_ASSET_BASE_URL + "/pages";
