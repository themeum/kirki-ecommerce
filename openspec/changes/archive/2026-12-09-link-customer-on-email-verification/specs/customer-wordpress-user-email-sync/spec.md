# Spec Delta

## MODIFIED Requirements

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
