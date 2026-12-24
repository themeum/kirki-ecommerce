# guest-order-merge Specification

## Purpose

Makes sure that when a shopper's earlier guest orders are attached to their account, the customer record that may be created for them carries their real name.

## Requirements

### Requirement: A customer created during guest-order merge uses the user's own first and last name

When guest orders are attached to a user who has no customer record yet, the store SHALL create the customer with the user's first name as the first name and the user's last name as the last name. The last name SHALL NOT be copied from the first name.

#### Scenario: User with both names

- **WHEN** a user named Ada Lovelace verifies their email and has earlier guest orders under that email
- **THEN** a customer is created with first name Ada and last name Lovelace
- **AND** the guest orders are attached to that customer

#### Scenario: User without a last name

- **WHEN** the user has a first name but no last name
- **THEN** the created customer's last name is empty, not the first name

#### Scenario: Customer already exists

- **WHEN** the user already has a customer record
- **THEN** no new customer is created and the guest orders are attached to the existing one

### Requirement: An email change invalidates pending email verification

When the email address of a WordPress user changes, by any means, the store SHALL delete that user's pending verification token and SHALL mark the user's email as unverified. A profile update that keeps the same email SHALL NOT change the verification state or the pending token.

#### Scenario: Email changed while a verification link is pending

- **WHEN** a user has a pending verification link and then changes the account email
- **THEN** the pending verification link no longer verifies the account

#### Scenario: Verified user changes email

- **WHEN** a user with a verified email changes the account email
- **THEN** the user's email is unverified until the user verifies the new address

#### Scenario: Profile update without an email change

- **WHEN** a user updates the profile but keeps the same email
- **THEN** a pending verification link still works
- **AND** a verified email stays verified

### Requirement: Guest orders merge only for an address the user proved

The store SHALL attach guest orders to a user's account only after the user opened a verification link that was sent to the account's current email. A link that was sent to an earlier address SHALL NOT attach guest orders placed with the current address.

#### Scenario: Link requested, then email changed to another buyer's address

- **WHEN** a user requests a verification link, then changes the account email to the address of a guest buyer, then opens the link
- **THEN** the email is not verified
- **AND** the guest orders of that buyer stay without a customer

#### Scenario: New address verified after a change

- **WHEN** a user changes the account email, requests a new verification link, and opens it
- **THEN** the email is verified
- **AND** guest orders placed with the new address attach to the user's customer

### Requirement: Verification attaches an existing unlinked customer before merging orders

When a user verifies their email and an existing customer with that email has no linked WordPress user, the store SHALL link that customer to the user and attach the guest orders to it. The store SHALL NOT create a second customer with the same email.

#### Scenario: Unlinked customer with the same email

- **WHEN** a user verifies an email that matches an unlinked customer, and guest orders exist under that email
- **THEN** that customer is linked to the user
- **AND** the guest orders are attached to that customer
- **AND** no new customer is created

### Requirement: A verification link verifies only the address it was sent to

The store SHALL record the email address a verification link is sent to, and SHALL accept the link only while the account's email is that same address. The check SHALL NOT depend on any other step that runs when the email changes.

#### Scenario: Account email differs from the address the link was sent to

- **WHEN** a user opens a verification link and the account email is not the address the link was sent to
- **THEN** the email is not verified
- **AND** no guest orders are attached

#### Scenario: Link sent before the address was recorded

- **WHEN** a user opens a verification link that has no recorded address
- **THEN** the email is not verified
- **AND** the user can request a new link

#### Scenario: Link for the current address

- **WHEN** a user opens a link that was sent to the account's current email
- **THEN** the email is verified

#### Scenario: Case of the address

- **WHEN** the account email differs from the recorded address only in letter case
- **THEN** the link is accepted
