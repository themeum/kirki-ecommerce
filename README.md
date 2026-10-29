# Ecommerce base elements

This module registers ecommerce elements separately from the ecommerce asset library. Its first element, Add to cart, is available in Insert > Base Elements > Ecommerce.

The editor bundle registers the element with `kirki.RegisterElement`. A registered element may provide `CustomSettings`; Kirki renders it for a single selected element and passes `element` and `elementId`. The Add to cart settings use the shared `kirki.molecules` and `kirki.icons` APIs and save their values under `properties.settings`.

The current variants and stock states are placeholders. The editor can add, remove, and open placeholder success and failure responses; these do not perform any action in preview. No product or cart integration is performed. Preview uses the saved/staged page, as with the rest of the editor.

The editor bundle is built by the builder webpack configuration to `assets/js/editor.min.js`. `controller/ElementGenerator.php` renders ecommerce elements in preview and can be extended as new elements are added.
