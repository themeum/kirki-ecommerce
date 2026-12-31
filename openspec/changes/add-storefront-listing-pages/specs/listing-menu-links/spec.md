## Purpose
Lets a merchant put category, brand and collection pages in the site menu, in classic themes and block themes, and get the link of each page from the admin.

## ADDED Requirements

### Requirement: Classic menu boxes
**Appearance > Menus** SHALL have a box for product categories, one for product brands and one for product collections. Each box SHALL list the active items by name, and add the selected items to the menu with their name and page address.

#### Scenario: Add a category
- **WHEN** a merchant selects "Denim" in the product categories box, clicks **Add to Menu** and saves the menu
- **THEN** the site menu has the link "Denim" to `/categories/denim`

#### Scenario: No items
- **WHEN** the store has no active collection
- **THEN** the product collections box shows a short text that there are no items

### Requirement: Classic menu links follow the item
A classic menu item that points to a listing page SHALL keep its connection to that category, brand or collection. When the slug changes, the menu link SHALL use the new address. When the item is deleted or not active, the link MUST NOT be shown on the site. A menu item that does not point to a listing page MUST NOT change.

#### Scenario: Slug change
- **WHEN** the menu links to "Denim" and the merchant changes its slug to `jeans`
- **THEN** the menu link goes to `/categories/jeans`, without a new save of the menu

#### Scenario: Deleted brand
- **WHEN** the menu links to a brand and the merchant deletes the brand
- **THEN** visitors do not see the link, and the menu editor marks the item as invalid

#### Scenario: Merchant changes the address
- **WHEN** a merchant changes the address of such a menu item to `https://example.com` and saves
- **THEN** the menu item keeps `https://example.com`

#### Scenario: Other custom link
- **WHEN** a menu has a custom link to a page that is not a listing page
- **THEN** its address stays as the merchant saved it

### Requirement: Store Link block
The block editor SHALL have a **Store Link** block, in a **Kirki eCommerce** block group, that a merchant can add inside the Navigation block and inside its submenus. The merchant SHALL be able to search and select one category, brand or collection, and change the label. The site SHALL show the current address of the selected item. When the item is deleted or not active, or when nothing is selected, the site MUST show nothing for this block.

#### Scenario: Select a collection
- **WHEN** a merchant adds a Store Link block to the navigation and selects "Winter Sale"
- **THEN** the site navigation shows a link "Winter Sale" to `/collections/winter-sale`

#### Scenario: Slug change
- **WHEN** the slug of the selected collection changes
- **THEN** the navigation link uses the new address without a new save

#### Scenario: Own label
- **WHEN** the merchant sets the label "Sale"
- **THEN** the navigation shows "Sale", also after the collection gets a new title

### Requirement: Links in the admin lists
Each active row of the Categories, Brands and Collections lists SHALL have the actions **View page** and **Copy link**. **View page** SHALL open the page in a new tab. **Copy link** SHALL copy the full address and confirm it. A row that is not active MUST NOT show these actions.

#### Scenario: Copy the link
- **WHEN** a merchant selects **Copy link** on the brand "Arden"
- **THEN** the clipboard has the full address of `/brands/arden`, and a message confirms it

#### Scenario: Inactive row
- **WHEN** a category is not active
- **THEN** its row has no **View page** and no **Copy link** action
