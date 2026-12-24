# Spec Delta

## ADDED Requirements

### Requirement: Verification attaches an existing unlinked customer before merging orders

When a user verifies their email and an existing customer with that email has no linked WordPress user, the store SHALL link that customer to the user and attach the guest orders to it. The store SHALL NOT create a second customer with the same email.

#### Scenario: Unlinked customer with the same email

- **WHEN** a user verifies an email that matches an unlinked customer, and guest orders exist under that email
- **THEN** that customer is linked to the user
- **AND** the guest orders are attached to that customer
- **AND** no new customer is created
