<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * GraphQL documents that the Braintree client sends.
 *
 * Each document that returns a transaction asks for the same fields (TRANSACTION_FIELDS), so every
 * path reads a transaction the same way.
 */
class BraintreeQuery
{
    /**
     * The transaction fields that the gateway reads. A wallet card (Apple Pay, Google Pay) is a
     * CreditCardTransactionDetails with an origin.
     */
    const TRANSACTION_FIELDS = <<<'GRAPHQL'
fragment KirkiBraintreeTransaction on Transaction {
  id
  legacyId
  status
  orderId
  merchantAccountId
  amount { value currencyCode }
  riskData { decision }
  processorAuthorizationResponse { legacyCode message }
  paymentMethodSnapshot {
    __typename
    ... on CreditCardTransactionDetails {
      creditCard {
        brandCode
        last4
        origin { type }
        threeDSecure { authentication { liabilityShifted } }
      }
    }
    ... on CreditCardDetails { brandCode last4 }
    ... on PayPalTransactionDetails {
      payer { email }
      transactionFee { value currencyCode }
    }
    ... on VenmoAccountDetails { username }
    ... on LocalPaymentDetails { type }
    ... on UsBankAccountTransactionDetails { usBankAccount { last4 } }
    ... on UsBankAccountDetails { last4 }
  }
}
GRAPHQL;

    const REFUND_FIELDS = <<<'GRAPHQL'
fragment KirkiBraintreeRefund on Refund {
  id
  status
  orderId
  amount { value currencyCode }
}
GRAPHQL;

    const MERCHANT_ACCOUNTS = <<<'GRAPHQL'
query KirkiBraintreeMerchantAccounts {
  viewer {
    merchant {
      merchantAccounts(first: 50) {
        edges { node { id currencyCode isDefault status } }
      }
    }
  }
}
GRAPHQL;

    const CREATE_CLIENT_TOKEN = <<<'GRAPHQL'
mutation KirkiBraintreeClientToken($input: CreateClientTokenInput) {
  createClientToken(input: $input) { clientToken }
}
GRAPHQL;

    const CHARGE_CREDIT_CARD = <<<'GRAPHQL'
mutation KirkiBraintreeChargeCreditCard($input: ChargeCreditCardInput!) {
  chargeCreditCard(input: $input) { transaction { ...KirkiBraintreeTransaction } }
}
GRAPHQL;

    const CHARGE_PAYMENT_METHOD = <<<'GRAPHQL'
mutation KirkiBraintreeChargePaymentMethod($input: ChargePaymentMethodInput!) {
  chargePaymentMethod(input: $input) { transaction { ...KirkiBraintreeTransaction } }
}
GRAPHQL;

    const VAULT_US_BANK_ACCOUNT = <<<'GRAPHQL'
mutation KirkiBraintreeVaultUsBankAccount($input: VaultUsBankAccountInput!) {
  vaultUsBankAccount(input: $input) {
    paymentMethod {
      id
      details { ... on UsBankAccountDetails { verified last4 } }
    }
    verification { status }
  }
}
GRAPHQL;

    const CHARGE_US_BANK_ACCOUNT = <<<'GRAPHQL'
mutation KirkiBraintreeChargeUsBankAccount($input: ChargeUsBankAccountInput!) {
  chargeUsBankAccount(input: $input) { transaction { ...KirkiBraintreeTransaction } }
}
GRAPHQL;

    const FIND_TRANSACTIONS = <<<'GRAPHQL'
query KirkiBraintreeFindTransactions($input: TransactionSearchInput!, $first: Int) {
  transactions(input: $input, first: $first) {
    edges { node { ...KirkiBraintreeTransaction } }
  }
}
GRAPHQL;

    const NODE = <<<'GRAPHQL'
query KirkiBraintreeNode($id: ID!) {
  node(id: $id) {
    __typename
    ... on Transaction {
      ...KirkiBraintreeTransaction
      refunds { ...KirkiBraintreeRefund }
    }
    ... on Refund { ...KirkiBraintreeRefund }
  }
}
GRAPHQL;

    const REFUND_TRANSACTION = <<<'GRAPHQL'
mutation KirkiBraintreeRefundTransaction($input: RefundTransactionInput!) {
  refundTransaction(input: $input) { refund { ...KirkiBraintreeRefund } }
}
GRAPHQL;

    const REVERSE_TRANSACTION = <<<'GRAPHQL'
mutation KirkiBraintreeReverseTransaction($input: ReverseTransactionInput!) {
  reverseTransaction(input: $input) {
    reversal {
      __typename
      ... on Refund { ...KirkiBraintreeRefund }
      ... on Transaction { id status }
    }
  }
}
GRAPHQL;
}
