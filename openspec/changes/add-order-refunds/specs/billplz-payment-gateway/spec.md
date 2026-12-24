# Spec Delta

## MODIFIED Requirements

### Requirement: Refunds are done in the Billplz dashboard
Billplz has no refund API for bills. The Billplz gateway SHALL report that it does not support refunds, so a refund of a Billplz order is recorded as pending and no call goes to Billplz. The merchant sends the money in the Billplz dashboard, and then completes the refund in the store.

#### Scenario: Admin starts a refund
- **WHEN** an admin refunds a paid Billplz order
- **THEN** the refund is pending, no call goes to Billplz, and the admin can complete or cancel the refund
