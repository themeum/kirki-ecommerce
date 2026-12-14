# Spec Delta

## ADDED Requirements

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
