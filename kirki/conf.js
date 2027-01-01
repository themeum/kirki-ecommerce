/* to-do : remove this url once
 we have a proper S3 bucket for the assets. For now, we are using the local assets for development and testing purposes.
**/
const S3_ASSET_BASE_URL = window.wp_kirki_ecommerce.ecommerceAssetBaseUrl;

const LOCAL_ASSET_BASE_URL = window.wp_kirki_ecommerce.ecommerceAssetBaseUrl;

export const ECOMMERCE_ASSET_BASE_URL =
  process.env.BUILD_ENV === "production" && S3_ASSET_BASE_URL
    ? S3_ASSET_BASE_URL
    : LOCAL_ASSET_BASE_URL;
export const PREBUILTS_BASE_URL = ECOMMERCE_ASSET_BASE_URL + "/prebuilts";
export const PREBUILT_TEMPLATE_PAGES_URL = ECOMMERCE_ASSET_BASE_URL + "/pages";
