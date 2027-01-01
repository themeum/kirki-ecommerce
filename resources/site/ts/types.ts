// Shared TypeScript interfaces for the site bundle

import type { ThemeCart } from './api/theme-cart';
import type { AddressItem } from './components/account-addresses';

export type ShippingMethod = {
  id: string;
  name: string;
  description: string;
  type: string;
  address: string | null;
  has_pick_time?: boolean | null;
  pickup_time_start: string | null;
  pickup_time_end: string | null;
  display_cost_money_object: {
    display: string;
    row: number;
  };
};

export type AddressFieldMode = 'hidden' | 'optional' | 'required';

export type AddressRule = {
  state: { mode: AddressFieldMode; label: string };
  postal_code: { mode: AddressFieldMode };
};

export type KirkiEcommerceConfig = {
  checkout_consents?: {
    id: string;
    method: 'mandatory_checkbox' | 'optional_checkbox' | 'display_text_only';
  }[];
  customer_id: any;
  customerId: any;
  is_billing_same_as_shipping: any;
  isBillingSameAsShipping: any;
  addresses: AddressItem[];
  rest_url_base: string; // e.g. /wp-json/kirki/ecommerce/v1
  rest_nonce: string; // WordPress REST nonce
  cart_variant_ids: number[];
  is_logged_in: boolean;
  login_url: string;
  current_user?: {
    id: number;
    name: string;
    email: string;
    avatar_url: string;
  } | null;
  cart: CartUpdateItem;
  thank_you_url: string;
  checkout_cart?: {
    items: CartItem[];
    pricing: CartPricing;
    shipping_method: ShippingMethod | null;
    customer_email?: string | null;
    order_notes?: string | null;
    is_billing_same_as_shipping?: boolean;
    shipping_address?: Record<string, any> | null;
    billing_address?: Record<string, any> | null;
    available_shipping_methods?: ShippingMethod[];
  };
  currency?: string;
  countries?: { code: string; name: string; states: { id: string; name: string }[] }[];
  address_rules?: Record<string, AddressRule>;
  cart_token_cookie_name: string;
  cart_token_header_name: string;
  header_skip_tax: string;
  is_tax_inclusive_price?: boolean;
};

// The parts of the block editor packages that ts/blocks uses. Add more here when a block needs them.
export type EditorNode = { type: unknown; props: unknown } | string | boolean | null | undefined;

export type EditorComponent<P> = (props: P) => EditorNode;

type EditorControlProps = {
  label: string;
  __nextHasNoMarginBottom?: boolean;
  __next40pxDefaultSize?: boolean;
};

type EditorComponents = {
  ComboboxControl: EditorComponent<
    EditorControlProps & {
      value: number | null;
      options: { value: number; label: string }[];
      onChange: (value: number | null) => void;
    }
  >;
  Disabled: EditorComponent<Record<string, unknown>>;
  Notice: EditorComponent<{
    status: 'error' | 'info' | 'success' | 'warning';
    isDismissible?: boolean;
  }>;
  Popover: EditorComponent<{ placement?: string; shift?: boolean; onClose?: () => void }>;
  TextControl: EditorComponent<
    EditorControlProps & { help?: string; value: string; onChange: (value: string) => void }
  >;
};

// Extend window for WordPress-injected config
declare global {
  interface Window {
    kirki_ecommerce: KirkiEcommerceConfig;
    wp: {
      i18n: {
        __: (text: string, domain?: string) => string;
        _n: (single: string, plural: string, number: number, domain?: string) => string;
        _x: (text: string, context: string, domain?: string) => string;
        sprintf: (format: string, ...args: any[]) => string;
      };
      // Only in the block editor.
      apiFetch: <T>(options: { path: string }) => Promise<T>;
      blockEditor: {
        useBlockProps: (props?: Record<string, unknown>) => Record<string, unknown>;
      };
      blocks: {
        registerBlockType: <P>(
          name: string,
          settings: { icon: EditorNode; edit: EditorComponent<P>; save: () => EditorNode },
        ) => void;
      };
      components: EditorComponents;
      element: {
        createElement: {
          (
            type: string,
            props?: Record<string, unknown> | null,
            ...children: EditorNode[]
          ): EditorNode;
          <P>(
            type: EditorComponent<P>,
            props: NoInfer<P> | null,
            ...children: EditorNode[]
          ): EditorNode;
        };
        useEffect: (effect: () => void | (() => void), dependencies: unknown[]) => void;
        useState: <T>(initial: T) => [T, (value: T) => void];
      };
      hooks: {
        addFilter: <T, A extends unknown[]>(
          hookName: string,
          namespace: string,
          callback: (value: T, ...args: A) => T,
        ) => void;
      };
      serverSideRender: EditorComponent<{ block: string; attributes: Record<string, unknown> }>;
    };
    Alpine: any;
    /** Cart API for themes. See docs/storefront-extension-points.md. */
    kecomCart: ThemeCart;
  }
}

// ── API response shapes ───────────────────────────────────────────────────────

export type CartItem = {
  id: number;
  cart_id: string;
  quantity: number;
  product: {
    id: number;
    variant_id: number;
    title: string;
    slug: string;
    price: string;
    sale_price: string;
    media: any;
    categories: any[];
    attributes: string[];
    available_quantity: number;
  };
  subtotal: string;
  tax_amount: string;
  tax_lines: any[];
  discount_amount: string;
  total: string;
  total_formatted: string;
  created_at: string;
  updated_at: string;
  display_product_total_money_object?: {
    display: string;
  };
  display_subtotal_money_object?: MoneyObject;
  display_strikethrough_price_money_object?: MoneyObject | null;
  applied_product_coupons?: CartCoupon[];
  display_total_money_object?: {
    display: string;
  };
};

export type CartUpdateItem = {
  sub_total: number;
  total: number;
  items_count: number;
  pricing: {
    display_subtotal_money_object: {
      display: string;
    };
    display_total_money_object: {
      display: string;
    };
  };
  items: CartItem[];
  formatted_items: Record<number, string> | null;
  invalid_items: Record<number, string>;
};

export type MoneyObject = {
  raw: number;
  display: string;
  currency: {
    code: string;
    symbol: string;
  };
};

export type CartCoupon = {
  code: string;
  method?: 'code' | 'automatic';
  title: string;
  discount_type?: string;
  discount_target?: string;
  discount_value_type?: string;
  discount_amount_percentage?: number;
  base_discount_amount_fixed?: number;
  display_discount_amount_fixed_money_object?: MoneyObject | null;
  display_discount_amount_money_object?: MoneyObject;
};

export type TaxLine = {
  name: string;
  rate: number;
  display_amount_money_object: MoneyObject;
};

export type CartPricing = {
  display_items_subtotal_money_object: MoneyObject;
  display_order_discount_money_object: MoneyObject;
  display_order_total_money_object: MoneyObject;
  display_tax_total_money_object: MoneyObject;
  display_shipping_amount_money_object: MoneyObject;
  display_shipping_strikethrough_money_object: MoneyObject;
  display_total_money_object: MoneyObject;
  tax_lines: TaxLine[];
  coupons: CartCoupon[];
  applied_coupons: CartCoupon[];
  order_targeted_coupons: CartCoupon[];
};

export type Cart = {
  id: number;
  customer_id: number | null;
  customer_email?: string | null;
  cart_token: string;
  currency: {
    code: string;
    base_code: string;
  };
  pricing: CartPricing;
  items_count: number;
  items: CartItem[];
  shipping_address: any;
  billing_address: any;
  available_shipping_methods: any[];
  shipping_method: any;
  order_notes: string | null;
  ip_address: string | null;
  user_agent: string | null;
  expires_at: string | null;
  created_at: string;
  updated_at: string;
};

export type ApiResponse<T> = {
  data: T;
  message: string;
  success: boolean;
};

export type OrderItem = {
  variant_id: number;
  quantity: number;
};

export type CheckoutRequest = {
  consents?: string[];
  items: OrderItem[];
  payment_provider: string;
  coupon_codes?: string[];
  shipping_method?: string;
  is_billing_same_as_shipping?: boolean;
  shipping_id?: string | number;
  shipping_first_name: string;
  shipping_last_name: string;
  shipping_address_line1: string;
  shipping_address_line2: string;
  shipping_city: string;
  shipping_state: string;
  shipping_postal_code: string;
  shipping_country: string;
  shipping_phone: string;
  shipping_email?: string;
  shipping_company?: string | null;
  billing_id?: string | number;
  billing_first_name?: string;
  billing_last_name?: string;
  billing_address_line1?: string;
  billing_address_line2?: string;
  billing_city?: string;
  billing_state?: string;
  billing_postal_code?: string;
  billing_country?: string;
  billing_phone?: string;
  billing_email?: string;
  billing_company?: string | null;
  customer_email: string;
  customer_phone: string;
  order_notes?: string | null;
};

export type CheckoutResponse = {
  id: number;
  uuid: string;
  order_number: string;
  status: string;
  total: string;
  currency: string;
  payment_next_step: {
    type: 'redirect' | 'html';
    value: string;
  } | null;
};

export type WishlistItem = {
  product_id: number;
  variant_id?: number;
  name: string;
  image?: string;
  price?: number;
  url?: string;
};

export type ApiError = {
  message: string;
  code?: string;
};

// ── Toast types ───────────────────────────────────────────────────────────────

export type ToastType = 'success' | 'error' | 'warning' | 'info' | 'default' | 'action';

export type ToastPosition =
  'top-left' | 'top-center' | 'top-right' | 'bottom-left' | 'bottom-center' | 'bottom-right';

export type ToastExpandMode = 'hover' | 'always' | 'never';

export type ToastTheme = 'light' | 'dark' | 'auto';

export type ToastOffset = {
  x?: number;
  y?: number;
  mobile?: {
    x?: number;
    y?: number;
  };
  lg?: {
    x?: number;
    y?: number;
  };
};

export type ToastOptions = {
  type?: ToastType;
  title?: string;
  description?: string;
  icon?: string | null;
  duration?: number;
  closeButton?: boolean;
  dir?: 'ltr' | 'rtl' | 'auto';
  richColors?: boolean;
  position?: ToastPosition;
  theme?: ToastTheme;
  thumbnail?: string;
  actionUrl?: string;
  actionText?: string;
  containerClass?: string;
};

export type ToastConfig = {
  position?: ToastPosition;
  duration?: number;
  closeButton?: boolean;
  maxVisible?: number;
  dir?: 'ltr' | 'rtl' | 'auto';
  offset?: ToastOffset;
  expandMode?: ToastExpandMode;
  richColors?: boolean;
  theme?: ToastTheme;
};

export type ToastItem = {
  id: string;
  title: string;
  description?: string;
  type: ToastType;
  duration: number;
};
