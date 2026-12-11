/**
 * Wishlist actions open their configured success or failure asset through the shared global asset flow.
 *
 * Inside a wishlist item (WishlistItemInstance.php, e.g. in the mini wishlist), remove-from-wishlist
 * shows the item's removing state first and removes the product after REMOVE_DELAY, unless its undo
 * button (undo-remove-from-wishlist) is pressed. Then the global asset it sits in loads again.
 */
import {
  ASSET_ATTRIBUTE,
  openGlobalAsset,
  refreshGlobalAsset,
} from "../globalAssets/globalAssets";

const BUTTON_SELECTOR =
  '[kirki-ecom-action="add-to-wishlist"], [kirki-ecom-action="remove-from-wishlist"]';
const STATE_SELECTOR = '[data-ecom-state="add-to-wishlist"]';
const UNDO_SELECTOR = '[kirki-ecom-action="undo-remove-from-wishlist"]';
const ITEM_STATE_SELECTOR = '[data-ecom-state="wishlist-item"]';
const DEFAULT = "default";
const REMOVING = "removing";
const REMOVE_DELAY = 3000;

const pendingRemovals = new Map();

const getState = (button, wishlisted) => {
  const instance = button.closest(STATE_SELECTOR)?.parentElement;
  if (!instance) {
    return;
  }

  const active = wishlisted ? "remove-from-wishlist" : "add-to-wishlist";
  instance.querySelectorAll(STATE_SELECTOR).forEach((state) => {
    if (state.parentElement !== instance) {
      return;
    }

    if (state.dataset.ecomStateValue === active) {
      state.removeAttribute("data-element_hide");
    } else {
      state.setAttribute("data-element_hide", "true");
    }
  });
};

/** Adds or removes a product in the current shopper's wishlist, optionally selecting a variant. */
const updateWishlist = async (productId, variantId, removing) => {
  const { restUrl, nonce } = window.wp_kirki_ecommerce || {};
  const headers = { "Content-Type": "application/json" };
  if (nonce) {
    headers["X-WP-Nonce"] = nonce;
  }

  const endpoint = removing
    ? `account/wishlist/${productId}`
    : "account/wishlist";
  const options = {
    method: removing ? "DELETE" : "POST",
    credentials: "same-origin",
    headers,
  };
  if (!removing) {
    const body = { product_id: productId };
    if (variantId) {
      body.variant_id = variantId;
    }
    options.body = JSON.stringify(body);
  }

  const response = await fetch(`${restUrl}${endpoint}`, options);
  if (!response.ok) {
    throw new Error(`Wishlist update failed: ${response.status}`);
  }
};

/** @param {HTMLElement} itemState A state copy of a wishlist item. Every copy of the same item. */
const itemStates = (itemState) => {
  const itemId = CSS.escape(itemState.dataset.ecomWishlistLine || "");
  return [
    ...itemState.parentElement.querySelectorAll(
      `${ITEM_STATE_SELECTOR}[data-ecom-wishlist-line="${itemId}"]`,
    ),
  ];
};

const showItemState = (states, value) => {
  states.forEach((state) => {
    if (state.dataset.ecomStateValue === value) {
      state.removeAttribute("data-element_hide");
    } else {
      state.setAttribute("data-element_hide", "true");
    }
  });
};

/** Removes the item's product from the wishlist, then loads its global asset again. */
const removeItem = async (states, button) => {
  const { productId, variantId } = button.dataset;
  try {
    await updateWishlist(Number(productId), undefined, true);
  } catch (error) {
    console.error(error);
    showItemState(states, DEFAULT);
    return;
  }

  button.dispatchEvent(
    new CustomEvent("kirki:ecom-wishlist-update", {
      bubbles: true,
      detail: { productId, variantId, wishlisted: false },
    }),
  );

  const asset = states[0].closest(`[${ASSET_ATTRIBUTE}]`);
  if (asset) {
    await refreshGlobalAsset(asset, {});
    return;
  }
  states.forEach((state) => state.remove());
};

/** @returns {boolean} False when the button is not in a wishlist item with a removing state. */
const startRemoving = (button) => {
  const itemState = button.closest(ITEM_STATE_SELECTOR);
  const states = itemState ? itemStates(itemState) : [];
  if (!states.some((state) => state.dataset.ecomStateValue === REMOVING)) {
    return false;
  }

  const itemId = itemState.dataset.ecomWishlistLine;
  showItemState(states, REMOVING);

  const timer = setTimeout(() => {
    pendingRemovals.delete(itemId);
    removeItem(states, button);
  }, REMOVE_DELAY);
  pendingRemovals.set(itemId, timer);

  return true;
};

/** @param {HTMLElement} undoButton */
const undoRemoving = (undoButton) => {
  const itemState = undoButton.closest(ITEM_STATE_SELECTOR);
  const itemId = itemState?.dataset.ecomWishlistLine;
  if (!pendingRemovals.has(itemId)) {
    return;
  }

  clearTimeout(pendingRemovals.get(itemId));
  pendingRemovals.delete(itemId);
  showItemState(itemStates(itemState), DEFAULT);
};

const handleClick = async (event) => {
  const target = event.target;
  if (!(target instanceof Element)) {
    return;
  }

  const undoButton = target.closest(UNDO_SELECTOR);
  if (undoButton) {
    event.preventDefault();
    undoRemoving(undoButton);
    return;
  }

  const button = target.closest(BUTTON_SELECTOR);
  if (!button || button.getAttribute("aria-busy") === "true") {
    return;
  }

  event.preventDefault();
  const { productId, variantId, ecomSuccess, ecomFail } = button.dataset;
  const removing =
    button.getAttribute("kirki-ecom-action") === "remove-from-wishlist";
  if (removing && startRemoving(button)) {
    return;
  }

  let updated = false;

  button.setAttribute("aria-busy", "true");
  try {
    const product = Number(productId);
    const variant = variantId ? Number(variantId) : undefined;
    if (!Number.isInteger(product) || product <= 0) {
      throw new Error("Wishlist update: the button has no valid product ID.");
    }
    if (
      !removing &&
      variantId &&
      (!Number.isInteger(variant) || variant <= 0)
    ) {
      throw new Error("Wishlist update: the button has no valid variant ID.");
    }
    await updateWishlist(product, variant, removing);
    updated = true;
  } catch (error) {
    console.error(error);
  } finally {
    button.removeAttribute("aria-busy");
  }

  if (updated) {
    getState(button, !removing);
    button.dispatchEvent(
      new CustomEvent("kirki:ecom-wishlist-update", {
        bubbles: true,
        detail: { productId, variantId, wishlisted: !removing },
      }),
    );
  }

  const assetId = updated ? ecomSuccess : ecomFail;
  if (assetId) {
    openGlobalAsset(assetId, { productId, variantId, trigger: button });
  }
};

/**
 * After a wishlist change, every add-to-wishlist instance of the product on the page (product cards,
 * product details, quick view) shows the new state.
 */
const syncProductButtons = (event) => {
  const { productId, wishlisted } = event.detail || {};
  if (!productId) {
    return;
  }

  const id = CSS.escape(String(productId));
  document
    .querySelectorAll(
      `[kirki-ecom-action="add-to-wishlist"][data-product-id="${id}"], [kirki-ecom-action="remove-from-wishlist"][data-product-id="${id}"]`,
    )
    .forEach((button) => getState(button, wishlisted));
};

document.addEventListener("click", handleClick);
document.addEventListener("kirki:ecom-wishlist-update", syncProductButtons);
