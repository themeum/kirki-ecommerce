## MODIFIED Requirements

### Requirement: Merchant chooses the other payment methods

The system SHALL provide one option list setting that holds Google Pay, Apple Pay, GrabPay, TrueMoney
(app), ShopeePay (QR), Alipay CN, Alipay HK, GCash, DANA, KakaoPay, Touch 'n Go, Rabbit LINE Pay,
Boost, DuitNow Online Banking/Wallets, DuitNow QR, Malaysia FPX, Maybank QR, Krungsri, Bangkok
Bank, KBank, Krungthai, and SCB mobile banking, Installments, Konbini, Pay-easy, Online Banking
(Japan), PromptPay, PayNow, Atome, Atome QR, PayPay, ShopeePay (app), WeChat Pay, OCBC Digital, and
TrueMoney QR. The options SHALL be in groups. A method is on when it is in the list. A store
that has never saved the list SHALL start with PromptPay and TrueMoney (app). A saved empty list SHALL
stay empty. The system SHALL ignore a value that is not a known method. The Omise
payment form SHALL offer the card and the turned-on methods that the form supports, and no other.

#### Scenario: New installation

- **WHEN** the merchant opens the Omise settings for the first time
- **THEN** PromptPay and TrueMoney (app) are added, and no other method

#### Scenario: Merchant removes the default methods

- **WHEN** the merchant removes both default methods and saves
- **THEN** the list stays empty

#### Scenario: No method is turned on

- **WHEN** a customer starts a payment and the list is empty
- **THEN** the form offers the card only

#### Scenario: Methods are turned on

- **WHEN** GrabPay and Google Pay are on
- **THEN** the form offers the card, GrabPay, and Google Pay

#### Scenario: Google Pay merchant ID

- **WHEN** Google Pay is on and a Google Pay merchant ID is set
- **THEN** the form receives that merchant ID

#### Scenario: Unknown value

- **WHEN** a save holds a value that is not a known method, or the same method two times
- **THEN** the stored list holds each known method one time and nothing else

### Requirement: Wallet settings show only while the wallet is on

The payment settings form SHALL show the Google Pay merchant ID as a field of the Google Pay option,
and the Apple Pay merchant ID, certificate, and private key as required fields of the Apple Pay
option. It SHALL show them only while that option is added. A hidden value SHALL be kept when the
merchant saves.

#### Scenario: Switch is off

- **WHEN** Google Pay is not added
- **THEN** the form does not show the Google Pay merchant ID

#### Scenario: Switch is turned on

- **WHEN** the merchant adds Apple Pay
- **THEN** the merchant ID, certificate, and private key fields show under it, before any save

#### Scenario: Switch is turned off again

- **WHEN** the merchant removes an option, saves, and adds it later
- **THEN** the fields hold the saved values
