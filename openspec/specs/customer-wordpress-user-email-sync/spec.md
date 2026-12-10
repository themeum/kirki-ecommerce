# customer-wordpress-user-email-sync Specification

## Purpose

Keeps a customer's email and its linked WordPress user consistent after creation, in both directions, without requiring an administrator to manually reconcile them when either side changes independently.

## Requirements

### Requirement: Customer email follows its linked WordPress user's email
When the email of a WordPress user that is linked to a customer changes by any means, the system SHALL update that customer's email to match the new value.

#### Scenario: Linked WordPress user's email is changed
- **WHEN** the email of a WordPress user linked to a customer is changed
- **THEN** the linked customer's email is updated to the new value

#### Scenario: A WordPress user's profile is updated without changing the email
- **WHEN** a WordPress user linked to a customer has their profile updated, but their email is unchanged
- **THEN** the linked customer's email is left unchanged

### Requirement: A newly created WordPress user attaches to a matching unlinked customer
When a WordPress user verifies their email and the email matches an existing customer that has no linked WordPress user, the system SHALL link that customer to the user. The system SHALL NOT link a customer when the user is created, before the email is verified.

#### Scenario: New WordPress user matches an existing unlinked customer
- **WHEN** a new WordPress user is created with an email matching an existing customer that has no linked WordPress user
- **THEN** that customer stays without a linked WordPress user
- **AND WHEN** that user later verifies the email
- **THEN** the customer becomes linked to the user

### Requirement: An already-linked customer is never relinked
When a WordPress user verifies their email and the email matches an existing customer that already has a linked WordPress user, the system SHALL NOT change that customer's existing link.

#### Scenario: New WordPress user matches an already-linked customer
- **WHEN** a WordPress user verifies an email matching an existing customer that already has a different linked WordPress user
- **THEN** the existing customer's WordPress user link is unchanged
