/**
 * Alpine component: checkout
 * Handles checkout form interactions and order submission.
 */

import { buildCartApi } from '../api/cart';
import { checkoutApi } from '../api/checkout';
import { emit, EVENTS, listen, waitForEvent } from '../events';
import { toastManager } from '../services/toast/runtime';
import type {
  AddressRule,
  CartCoupon,
  CartPricing,
  CheckoutRequest,
  ShippingMethod,
} from '../types';
import { config } from '../utils';
import { debounce } from '../utils/debounce';
import { scrollToFirstError } from '../utils/dom';
import { renderPaymentGatewayHTML } from '../utils/payment';
import { type CountryState, createAddressModal } from './address-modal';
import {
  type CheckoutAddress,
  formatAddressPayload,
  getAddressRule,
  getStatesForCountry,
  initAddress,
  toBillingOrderFields,
  toShippingOrderFields,
  validateAddress,
} from './checkout-address';
import { EMAIL_PATTERN } from './form';

const cartApi = buildCartApi({ skipTax: false });

export { stateField } from './state-field';
export type { CheckoutAddress };

/** Subset of Alpine $data() returned for the form component */
type AlpineFormData = {
  values: Record<string, string>;
  setError: (field: string, message: string) => void;
  setValue: (field: string, value: unknown) => void;
  clearErrors: () => void;
};

/** The guest contact form's Alpine data, or null for signed-in shoppers, who have no contact form. */
function getContactForm(): AlpineFormData | null {
  const contactFormElement = document.querySelector('#contact-form');
  return contactFormElement ? window.Alpine.$data(contactFormElement) : null;
}

/** The guest contact email, only when the contact form holds a valid one. */
function getValidContactEmail(): string | null {
  const email = String(getContactForm()?.values.customer_email || '').trim();
  return EMAIL_PATTERN.test(email) ? email : null;
}

/** Alpine magic properties available inside x-data component objects */
type AlpineContext = {
  $el: HTMLElement;
  $dispatch: (event: string, detail?: unknown) => void;
  $nextTick: (callback: () => void) => void;
};

export type CheckoutConfig = {
  cartTotal?: number;
};

export function getDiscountCoupons(pricing?: CartPricing): CartCoupon[] {
  return (pricing?.order_targeted_coupons ?? []).filter(
    (coupon) => coupon.discount_type !== 'free-shipping',
  );
}

export function checkout(componentConfig: CheckoutConfig = {}) {
  const { __, sprintf } = window.wp.i18n;

  const rawSavedAddresses = config.addresses ?? [];
  const initialCartData = config.checkout_cart ?? null;
  const defaultCountry = '';

  const defaultShippingSaved =
    rawSavedAddresses.find((savedAddress: any) => savedAddress.is_default_shipping) ??
    rawSavedAddresses[0];
  const defaultBillingSaved =
    rawSavedAddresses.find((savedAddress: any) => savedAddress.is_default_billing) ??
    rawSavedAddresses[0];

  const initialShipping = (() => {
    const cartAddress = initialCartData?.shipping_address;
    if (cartAddress && Object.keys(cartAddress).length) {
      return cartAddress;
    }
    return defaultShippingSaved ?? {};
  })();

  const initialBilling = (() => {
    if (initialCartData?.is_billing_same_as_shipping) {
      return {};
    }
    const cartAddress = initialCartData?.billing_address;
    if (cartAddress && Object.keys(cartAddress).length) {
      return cartAddress;
    }
    return defaultBillingSaved ?? {};
  })();

  return {
    cartTotal: componentConfig.cartTotal ?? 0,
    cartData: initialCartData,
    countries: config.countries ?? [],

    // ── Unified Address State ─────────────────────────────────────────────
    shippingAddress: initAddress(initialShipping, defaultCountry),
    billingAddress: initAddress(initialBilling, defaultCountry),
    shippingErrors: {} as Record<string, string>,
    billingErrors: {} as Record<string, string>,

    // ── Saved address book ────────────────────────────────────────────────
    savedAddresses: rawSavedAddresses,
    // Temp selection inside the picker modal (uncommitted until "Add" clicked)
    tempSelectedAddressId: null as number | string | null,
    shippingPickerOpen: false,
    billingPickerOpen: false,
    // Which picker is open ('shipping' | 'billing')
    pickerPurpose: 'shipping' as 'shipping' | 'billing',

    // Shared address modal state, helpers, and handlers
    ...createAddressModal({
      onSaved(self, newAddress, isEditing) {
        if (!isEditing) {
          self.tempSelectedAddressId = newAddress.id;
        }
      },
    }),

    get availableStates(): CountryState[] {
      return (this as any).getAvailableStates();
    },

    get shippingStates(): CountryState[] {
      return getStatesForCountry(this.shippingAddress.country, this.countries);
    },

    get billingStates(): CountryState[] {
      return getStatesForCountry(this.billingAddress.country, this.countries);
    },

    // Which address fields this country actually uses. A hidden field is left
    // out of the form rather than rendered empty, and the subdivision field
    // carries the country's own term for it.
    get shippingRule(): AddressRule {
      return getAddressRule(this.shippingAddress.country);
    },

    get billingRule(): AddressRule {
      return getAddressRule(this.billingAddress.country);
    },

    get selectedShippingAddress(): CheckoutAddress {
      return this.shippingAddress;
    },

    get selectedBillingAddress(): CheckoutAddress {
      return this.billingAddress;
    },

    get hasSavedAddresses(): boolean {
      return this.savedAddresses.length > 0;
    },

    get showSavedBillingAddress(): boolean {
      return this.savedAddresses.length > 1;
    },

    selectedPaymentMethod: '',
    selectedShippingMethod: '',
    couponCode: '',
    appliedCoupons: [] as CartCoupon[],
    discountCoupons: [] as CartCoupon[],
    billingSameAsShipping: Boolean(initialCartData?.is_billing_same_as_shipping),
    isTaxInclusivePrice: Boolean(config.is_tax_inclusive_price),

    loading: false,
    couponLoading: false,
    isApplyingCoupon: false,
    removingCouponCode: null as string | null,
    error: null as string | null,

    // Bumped by each cart write; a response from an older write is discarded.
    cartWriteSeq: 0,

    availableShippingMethods: [] as ShippingMethod[],
    shippingMethodError: null as string | null,

    paymentMethodError: null as string | null,

    orderNotes: '',

    consents: {} as Record<string, boolean>,
    consentError: null as string | null,

    init() {
      this.orderNotes = this.cartData?.order_notes ?? '';

      // Seed a key per consent so x-model binds to a reactive property.
      for (const consent of config.checkout_consents ?? []) {
        this.consents[consent.id] = false;
      }

      // Pre-select the first payment method
      const firstPaymentRadio = document.querySelector<HTMLInputElement>(
        'input[name="payment_provider"]',
      );
      if (firstPaymentRadio) {
        this.selectedPaymentMethod = firstPaymentRadio.value;
      }

      // Initialize available shipping methods from cart data
      if (this.cartData?.available_shipping_methods) {
        this.availableShippingMethods = this.cartData.available_shipping_methods;
        if (this.cartData.shipping_method) {
          // shipping_method from the cart is an object; extract the id for radio binding
          this.selectedShippingMethod =
            this.cartData.shipping_method?.id ?? this.cartData.shipping_method;
        } else if (this.availableShippingMethods.length > 0) {
          // Select first shipping method if none selected
          this.selectedShippingMethod = this.availableShippingMethods[0].id;

          (this as unknown as AlpineContext).$nextTick(() => {
            void this.updateCart();
          });
        }
      }

      // Initialize discount state from cart data
      if (this.cartData?.pricing) {
        this.setCouponLists(this.cartData.pricing);
      }

      // Debounced cart update — prevents hammering the API on rapid field changes
      const debouncedUpdateCart = debounce(() => this.updateCart(), 400);

      listen(EVENTS.ADDRESS_CHANGED, () => debouncedUpdateCart());

      // Back from the gateway can restore this page with the button still disabled.
      window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
          this.loading = false;
        }
      });

      // Save the guest contact email to the cart once it is valid, so email-based
      // coupon rules can be checked before the order is placed.
      const debouncedSyncContactEmail = debounce(() => {
        if (this.hasUnsyncedContactEmail()) {
          void this.updateCart();
        }
      }, 400);

      document
        .querySelector('#contact-form')
        ?.addEventListener('input', () => debouncedSyncContactEmail());

      document.querySelector('#checkout-order-notes')?.addEventListener('blur', () => {
        if (this.orderNotes !== (this.cartData?.order_notes ?? '')) {
          void this.updateCart();
        }
      });

      // The contact form is a child component, so it is only ready on the next tick.
      (this as unknown as AlpineContext).$nextTick(() => {
        const contactForm = getContactForm();
        if (contactForm && !contactForm.values.customer_email && this.cartData?.customer_email) {
          contactForm.setValue('customer_email', this.cartData.customer_email);
        }
      });
    },

    hasUnsyncedContactEmail(): boolean {
      const email = getValidContactEmail();
      return email !== null && email !== this.cartData?.customer_email;
    },

    // ── Address State Setters & Helpers ───────────────────────────────────

    setShippingAddress(address: Partial<CheckoutAddress>) {
      this.shippingAddress = initAddress(address, this.shippingAddress.country);
      this.shippingErrors = {};
    },

    setBillingAddress(address: Partial<CheckoutAddress>) {
      this.billingAddress = initAddress(address, this.billingAddress.country);
      this.billingErrors = {};
    },

    validateShipping(): boolean {
      this.shippingErrors = validateAddress(this.shippingAddress);
      return Object.keys(this.shippingErrors).length === 0;
    },

    validateBilling(): boolean {
      this.billingErrors = validateAddress(this.billingAddress);
      return Object.keys(this.billingErrors).length === 0;
    },

    onShippingCountryChange() {
      this.shippingAddress.state = '';
      // A field the new country does not use must not carry a value over from
      // the old one, or a hidden input would be submitted unseen.
      if (this.shippingRule.postal_code.mode === 'hidden') {
        this.shippingAddress.postal_code = '';
      }
      delete this.shippingErrors.country;
      delete this.shippingErrors.state;
      delete this.shippingErrors.postal_code;
      void this.updateCart();
    },

    onShippingStateChange() {
      delete this.shippingErrors.state;
      void this.updateCart();
    },

    onBillingCountryChange() {
      this.billingAddress.state = '';
      if (this.billingRule.postal_code.mode === 'hidden') {
        this.billingAddress.postal_code = '';
      }
      delete this.billingErrors.country;
      delete this.billingErrors.state;
      delete this.billingErrors.postal_code;
    },

    onBillingStateChange() {
      delete this.billingErrors.state;
    },

    getOtherSavedAddress(): any {
      if (
        defaultBillingSaved &&
        String(defaultBillingSaved.id) !== String(this.shippingAddress.id)
      ) {
        return defaultBillingSaved;
      }

      return (
        this.savedAddresses.find(
          (address: any) => String(address.id) !== String(this.shippingAddress.id),
        ) ?? null
      );
    },

    onBillingSameAsShippingChange() {
      if (!this.billingSameAsShipping) {
        if (this.savedAddresses.length > 1 && !this.billingAddress.id) {
          const otherAddress = this.getOtherSavedAddress();
          if (otherAddress) {
            this.setBillingAddress(otherAddress);
          }
        }
      }
      void this.updateCart();
    },

    // ── Address picker modal ──────────────────────────────────────────────

    openShippingPicker() {
      this.pickerPurpose = 'shipping';
      this.tempSelectedAddressId = this.shippingAddress.id ?? null;
      this.shippingPickerOpen = true;
    },

    openBillingPicker() {
      this.pickerPurpose = 'billing';
      this.tempSelectedAddressId = this.billingAddress.id ?? null;
      this.billingPickerOpen = true;
    },

    closeAddressPicker() {
      this.shippingPickerOpen = false;
      this.billingPickerOpen = false;
      this.tempSelectedAddressId = null;
    },

    confirmAddressSelection() {
      const selected = this.savedAddresses.find(
        (savedAddress) => String(savedAddress.id) === String(this.tempSelectedAddressId),
      );
      if (selected) {
        if (this.pickerPurpose === 'shipping') {
          this.setShippingAddress(selected);
        } else {
          this.setBillingAddress(selected);
        }
      }
      this.closeAddressPicker();
      void this.updateCart();
    },

    async updateCart() {
      const seq = ++this.cartWriteSeq;
      try {
        const customerEmail = getValidContactEmail();
        const cartData = {
          ...(customerEmail ? { customer_email: customerEmail } : {}),
          shipping_address: formatAddressPayload(this.shippingAddress),
          is_billing_same_as_shipping: this.billingSameAsShipping,
          shipping_method: this.selectedShippingMethod,
          order_notes: this.orderNotes,
          ...(!this.billingSameAsShipping
            ? { billing_address: formatAddressPayload(this.billingAddress) }
            : {}),
        };

        const response = await cartApi.update(cartData);
        if (seq !== this.cartWriteSeq) {
          return;
        }
        this.cartData = response.data;
        this.availableShippingMethods = response.data.available_shipping_methods || [];

        // Update selected shipping method if it changed
        if (response.data.shipping_method) {
          this.selectedShippingMethod =
            response.data.shipping_method?.id ?? response.data.shipping_method;
        }

        // Keep discount state in sync with the refreshed cart
        if (response.data?.pricing) {
          this.setCouponLists(response.data.pricing);
        }
      } catch (caughtError: unknown) {
        if (seq !== this.cartWriteSeq) {
          return;
        }
        this.handleApiErrors(
          caughtError as Error & { errors?: Record<string, string[]> },
          __('Failed to update cart', 'kirki-ecommerce'),
          (errorMessage) => {
            this.shippingMethodError = errorMessage;
          },
        );
      }
    },

    setCouponLists(pricing?: CartPricing) {
      this.appliedCoupons = pricing?.applied_coupons ?? [];
      this.discountCoupons = getDiscountCoupons(pricing);
    },

    setShippingMethod(methodId: string) {
      this.selectedShippingMethod = methodId;
      this.shippingMethodError = null;
      (this as unknown as AlpineContext).$dispatch('shipping-method-change', { methodId });
      void this.updateCart();
    },

    async applyCoupon() {
      this.isApplyingCoupon = true;
      this.couponLoading = true;
      this.error = null;

      try {
        // Coupons limited by buyer are checked against the cart's email, so save
        // a contact email the debounced sync has not sent yet.
        if (this.hasUnsyncedContactEmail()) {
          await this.updateCart();
        }

        const seq = ++this.cartWriteSeq;
        const response = await cartApi.applyCoupon(this.couponCode);
        if (seq === this.cartWriteSeq) {
          this.cartData = response.data;
          this.setCouponLists(response.data.pricing);
        }
        this.couponCode = '';
        toastManager.success(__('Coupon applied successfully!', 'kirki-ecommerce'));
      } catch (caughtError: unknown) {
        const error =
          caughtError instanceof Error
            ? caughtError.message
            : __('Failed to apply coupon', 'kirki-ecommerce');
        this.error = error;
        toastManager.error(error);
      } finally {
        this.isApplyingCoupon = false;
        this.couponLoading = false;
      }
    },

    async removeCoupon(couponOrCode?: CartCoupon | string) {
      const code =
        typeof couponOrCode === 'object' && couponOrCode !== null
          ? couponOrCode.code
          : (couponOrCode ?? this.appliedCoupons[0]?.code);

      this.removingCouponCode = code ?? '';
      this.couponLoading = true;
      this.error = null;

      try {
        const seq = ++this.cartWriteSeq;
        const response = await cartApi.removeCoupon(code);
        if (seq === this.cartWriteSeq) {
          this.cartData = response.data;
          this.setCouponLists(response.data.pricing);
        }
        this.couponCode = '';
        toastManager.success(__('Coupon removed successfully!', 'kirki-ecommerce'));
      } catch (caughtError: unknown) {
        const error =
          caughtError instanceof Error
            ? caughtError.message
            : __('Failed to remove coupon', 'kirki-ecommerce');
        this.error = error;
        toastManager.error(error);
      } finally {
        this.removingCouponCode = null;
        this.couponLoading = false;
      }
    },

    getItem(id: number) {
      return this.cartData?.items?.find((item) => item.id === id);
    },

    formatCouponDiscount(coupon: CartCoupon): string {
      if (!coupon) {
        return '';
      }

      let text = coupon.method === 'automatic' ? coupon.title : (coupon.code ?? 'coupon.title');
      if (coupon.discount_value_type === 'percentage' && coupon.discount_amount_percentage) {
        text += ` ${coupon.discount_amount_percentage}%`;
      }
      const discountDisplay = coupon.display_discount_amount_money_object?.display;
      if (discountDisplay) {
        text += `${coupon.discount_value_type === 'percentage' ? '' : ' '}(-${discountDisplay})`;
      }
      const appliedText = __('Discount Applied', 'kirki-ecommerce');
      return `${text} ${appliedText}`;
    },

    get inclusiveTaxSummary(): string {
      const taxDisplay = this.cartData?.pricing?.display_tax_total_money_object?.display;
      if (!taxDisplay) {
        return '';
      }
      const taxLines = this.cartData?.pricing?.tax_lines ?? [];
      const names = [...new Set(taxLines.map((t: any) => t.name).filter(Boolean))] as string[];
      const taxLabel = names.length === 1 ? names[0] : __('Taxes', 'kirki-ecommerce');
      return `${__('Incl.', 'kirki-ecommerce')} ${taxDisplay} ${taxLabel}`.trim();
    },

    pickupTimeRange(shipping: ShippingMethod): string {
      if (!shipping.pickup_time_start || !shipping.pickup_time_end) {
        return '';
      }
      const formatter = new Intl.DateTimeFormat(navigator.language, {
        hour: '2-digit',
        minute: '2-digit',
      });
      const formatLocalTime = (time: string): string => {
        const [hours, minutes] = time.split(':').map(Number);
        return formatter.format(new Date(2000, 0, 1, hours, minutes));
      };
      return `${formatLocalTime(shipping.pickup_time_start)} – ${formatLocalTime(shipping.pickup_time_end)}`;
    },

    couponValueLabel(coupon: CartCoupon): string {
      const value =
        coupon.discount_value_type === 'percentage'
          ? `${Number(coupon.discount_amount_percentage)}%`
          : coupon.display_discount_amount_fixed_money_object?.display;

      if (!value) {
        return coupon.title || coupon.code;
      }

      /* translators: %s: discount value, e.g. 40% or $100 */
      return sprintf(__('%s off', 'kirki-ecommerce'), value);
    },

    taxLineLabel(taxLine: any): string {
      if (!taxLine) {
        return '';
      }
      const name = taxLine.name || __('Tax', 'kirki-ecommerce');
      return taxLine.rate ? `${name} ${Number(taxLine.rate)}%` : name;
    },

    formatTaxLine(taxLine: any): string {
      if (!taxLine) {
        return '';
      }
      const rate = taxLine.rate ? `${Number(taxLine.rate)}%` : '';
      const name = taxLine.name || __('Tax', 'kirki-ecommerce');
      const amount = taxLine.display_amount_money_object?.display || '';
      const prefix = rate ? `${rate} ${name}` : name;
      return amount ? `${prefix}: ${amount}` : prefix;
    },

    setPaymentMethod(method: string) {
      this.selectedPaymentMethod = method;
      this.paymentMethodError = null;
      emit(EVENTS.PAYMENT_METHOD_CHANGED, { method });
    },

    async placeOrder() {
      this.error = null;

      try {
        // Validate contact form if present
        const contactFormElement = document.querySelector('#contact-form');
        if (contactFormElement) {
          emit(EVENTS.CONTACT_FORM_VALIDATE);
          const contactResult = await waitForEvent(EVENTS.CONTACT_FORM_VALIDATED);
          if (!contactResult.isValid) {
            scrollToFirstError();
            return;
          }
        }

        // Validate shipping form if inline (no saved addresses)
        if (!this.hasSavedAddresses) {
          if (!this.validateShipping()) {
            scrollToFirstError();
            return;
          }
        }

        // Validate billing form if inline (different from shipping and no 2+ saved addresses)
        if (!this.billingSameAsShipping && !this.showSavedBillingAddress) {
          if (!this.validateBilling()) {
            scrollToFirstError();
            return;
          }
        }

        if (!this.selectedShippingMethod) {
          this.shippingMethodError = __('Please select a shipping method.', 'kirki-ecommerce');
          scrollToFirstError();
          return;
        }

        if (!this.selectedPaymentMethod) {
          this.paymentMethodError = document.querySelector('input[name="payment_provider"]')
            ? __('Please select a payment method.', 'kirki-ecommerce')
            : __('No payment method is available.', 'kirki-ecommerce');
          scrollToFirstError();
          return;
        }

        this.consentError = null;

        const unacceptedConsents = (config.checkout_consents ?? []).filter(
          (consent) => consent.method === 'mandatory_checkbox' && !this.consents[consent.id],
        );

        if (unacceptedConsents.length > 0) {
          this.consentError = __(
            'Please accept the required terms to continue.',
            'kirki-ecommerce',
          );
          scrollToFirstError();
          return;
        }

        if (!this.cartData?.items?.length) {
          toastManager.error(__('Your cart is empty', 'kirki-ecommerce'));
          return;
        }

        // Start loading after validation passes
        this.loading = true;

        const customerEmail = contactFormElement
          ? (getValidContactEmail() ?? '')
          : (config.current_user?.email ?? '');

        const shippingFields = toShippingOrderFields(this.shippingAddress);
        const billingFields = !this.billingSameAsShipping
          ? toBillingOrderFields(this.billingAddress)
          : {};

        const customerPhone = this.shippingAddress.phone || '';

        // Prepare order data
        const orderData: CheckoutRequest = {
          items: (this.cartData?.items ?? []).map((item) => ({
            variant_id: item.product.variant_id,
            quantity: item.quantity,
          })),
          payment_provider: this.selectedPaymentMethod,
          coupon_codes: this.appliedCoupons?.map((coupon) => coupon.code) || undefined,
          shipping_method: this.selectedShippingMethod || undefined,
          is_billing_same_as_shipping: this.billingSameAsShipping,
          ...shippingFields,
          ...billingFields,
          customer_email: customerEmail,
          customer_phone: customerPhone,
          order_notes: this.orderNotes || null,
          consents: Object.keys(this.consents).filter((id) => this.consents[id]),
        };

        // Create order
        const { data } = await checkoutApi.create(orderData);
        toastManager.success(__('Order placed successfully!', 'kirki-ecommerce'));

        if (data.payment_next_step) {
          const { type, value } = data.payment_next_step;
          if (type === 'redirect') {
            window.location.href = value;
          } else if (type === 'html') {
            await renderPaymentGatewayHTML(value);
          }
        } else {
          const url = new URL(window.location.href);
          url.searchParams.set('order', 'success');
          url.searchParams.set('uuid', data.uuid);
          window.location.href = url.toString();
        }
      } catch (caughtError: unknown) {
        // Reset only on failure: after success the page is leaving or shows the payment step.
        this.loading = false;
        const apiError = caughtError as Error & { errors?: Record<string, string[]> };
        this.error = apiError.message ?? __('Checkout failed', 'kirki-ecommerce');
        this.handleApiErrors(apiError, __('Checkout failed', 'kirki-ecommerce'), (errorMessage) => {
          this.shippingMethodError = errorMessage;
        });
      }
    },

    handleApiErrors(
      apiError: Error & { errors?: Record<string, string[]> },
      fallbackMessage: string,
      onShippingMethodError?: (errorMessage: string) => void,
    ) {
      if (!apiError.errors) {
        toastManager.error(apiError.message ?? fallbackMessage);
        return;
      }

      const contactFormElement = document.querySelector('#contact-form');
      const contactForm: AlpineFormData | null = contactFormElement
        ? window.Alpine.$data(contactFormElement)
        : null;

      let hasFieldErrors = false;
      let countryError: string | null = null;

      for (const [key, messages] of Object.entries(apiError.errors)) {
        const rawMessage = messages[0];
        if (key === 'customer_email' || key === 'email') {
          contactForm?.setError('customer_email', rawMessage);
          hasFieldErrors = true;
        } else if (key === 'shipping_method') {
          onShippingMethodError?.(rawMessage);
          hasFieldErrors = true;
        } else if (key === 'consents') {
          this.consentError = rawMessage;
          hasFieldErrors = true;
        } else if (key.startsWith('shipping_')) {
          const field = key.replace('shipping_', '');
          this.shippingErrors[field] = rawMessage;
          hasFieldErrors = true;
          if (field === 'country') {
            countryError ??= rawMessage;
          }
        } else if (key.startsWith('billing_')) {
          const field = key.replace('billing_', '');
          this.billingErrors[field] = rawMessage;
          hasFieldErrors = true;
          if (field === 'country') {
            countryError ??= rawMessage;
          }
        }
      }

      // A saved address shows no country field, so the field error alone would go unseen.
      if (countryError) {
        toastManager.error(countryError);
      }

      if (!hasFieldErrors) {
        const firstError = Object.values(apiError.errors).flat()[0];
        toastManager.error(firstError ?? fallbackMessage);
      } else {
        scrollToFirstError();
      }
    },
  };
}
