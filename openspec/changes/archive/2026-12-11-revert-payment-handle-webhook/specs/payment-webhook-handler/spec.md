## REMOVED Requirements

### Requirement: Webhook requests go to handle_webhook
**Reason**: `handle_webhook()` is removed before its release.
**Migration**: Implement `webhook()`, as in Kirki eCommerce 1.0.4.

### Requirement: Gateways that implement only the deprecated method keep working
**Reason**: `webhook()` is not deprecated.
**Migration**: None. Released gateways need no change.

### Requirement: The deprecated method still reaches the handler
**Reason**: There is only one method.
**Migration**: Call `webhook()`.

### Requirement: Updated bundled gateways work on Kirki eCommerce 1.0.4
**Reason**: Bundled gateways use `webhook()`, which Kirki eCommerce 1.0.4 calls.
**Migration**: None.
