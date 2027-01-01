## ADDED Requirements

### Requirement: Merchant orders lifecycle and refund coverage
The merchant E2E suite SHALL verify editing an order, updating order/payment/fulfillment statuses, recording order notes, and issuing refunds in the merchant dashboard UI, and SHALL verify that persisted status and refund changes reflect cleanly after reload and on the Customer Account view.

#### Scenario: Merchant edits order, updates status, adds note, and issues refund
- **WHEN** the Orders lifecycle spec opens a seeded customer order in the merchant dashboard, updates order details and statuses, adds an order note, and processes a refund
- **THEN** all changes persist across page reload and match backend REST state
- **AND** the customer's Account Order Details view reflects the updated order status and refund

### Requirement: Variable product authoring, taxonomies, inventory, and bulk edit coverage
The merchant E2E suite SHALL verify creating and editing variable products with options and variants in the merchant UI, full CRUD for all four product taxonomies (Categories, Tags, Collections, Brands), Inventory stock adjustments, and Bulk Edit variant updates.

#### Scenario: Variable product UI authoring persists options and variants
- **WHEN** the Variable Products spec creates a variable product with options and variants in the merchant UI, edits variant pricing or SKU, reloads, and cleans up
- **THEN** the options and variants persist through the real REST backend and MariaDB

#### Scenario: Taxonomies CRUD persists across Categories, Tags, Collections, and Brands
- **WHEN** the Taxonomies spec creates, edits, verifies after reload, and deletes uniquely named records in Categories, Tags, Collections, and Brands
- **THEN** every taxonomy record persists accurately and is removed non-destructively in cleanup

#### Scenario: Inventory stock adjustment and Bulk Edit persist accurately
- **WHEN** the Inventory and Bulk Edit specs adjust stock quantities in `/inventory` and update variant fields in `/variants/bulk`
- **THEN** updated stock and variant values persist across page reload and match REST API responses

### Requirement: Merchant store configuration settings coverage
The merchant E2E suite SHALL verify persistence and clean snapshot/restore across all remaining store settings modules: Shipping zones and rates, Tax settings, Payment and Checkout settings, Multi-Currency settings, Essentials variation library (Color and List), Products settings, Email notification templates, Advanced settings, and Legal settings.

#### Scenario: Shipping zones, Tax rules, and Payments/Checkout settings persist and restore cleanly
- **WHEN** the Shipping, Tax, and Payments/Checkout specs create or modify shipping zones and rates, tax regions/rates, offline payment methods, and checkout rules in the merchant UI and reload
- **THEN** each configuration change persists accurately through the backend
- **AND** all created records are removed and all pre-existing store settings are restored in teardown whether the test passes or fails

#### Scenario: Multi-Currency, Essentials, Products, Email, Advanced, and Legal settings persist and restore cleanly
- **WHEN** the remaining settings specs update currencies/exchange rates, color/list variations, product defaults, email notification template fields, advanced settings, and legal policy fields, save, and reload
- **THEN** each updated setting persists across reload and original store values are restored cleanly in teardown

### Requirement: Home and Analytics reporting coverage
The merchant E2E suite SHALL verify that Home dashboard KPIs and Analytics views render live store metrics without runtime errors after seeding orders.

#### Scenario: Home dashboard and Analytics reflect live seeded order data
- **WHEN** the Analytics spec seeds a completed order and navigates to `#/` (Home) and `#/analytics`
- **THEN** both views render metric cards and charts cleanly with zero console or uncaught page errors and non-empty data responses
