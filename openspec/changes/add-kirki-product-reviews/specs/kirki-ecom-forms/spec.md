# Spec Delta

## Purpose

Defines the module's form and input elements and the shared behaviour that every module form uses: browser checks, sending to the plugin REST API, field errors, counters and states.

## ADDED Requirements

### Requirement: Form and input elements
The module SHALL provide a `kirki-ecom-form` element and a `kirki-ecom-input` element. Each SHALL pick its renderer by `properties.type` through a factory. A form SHALL render a `<form>` with its endpoint, method, REST nonce and hidden context fields. An input SHALL render the field named by `properties.field`, with the rules of its form type as HTML attributes.

#### Scenario: Insert a review form
- **WHEN** a designer inserts a form of type `review` with a `content` input
- **THEN** the page has a `<form kirki-ecom-form="review">` and a textarea named `content` with `minlength="20"` and `maxlength="1500"`

#### Scenario: Unknown type
- **WHEN** an input has a type that no renderer handles
- **THEN** the input renders as a text input and the page does not fail

### Requirement: Browser checks and server errors
The form script SHALL check each field against its rules before it sends the form, and SHALL show a message in the `field-error` meta of each failed field. When the server answers 422, the script SHALL show each message of `errors` in the `field-error` meta of that field. The server answer SHALL be the authority.

#### Scenario: Text too short
- **WHEN** a shopper sends a review with 10 characters of text
- **THEN** the form is not sent and the text field's error meta says the text needs at least 20 characters

#### Scenario: Server refuses a field
- **WHEN** the server answers 422 with `errors.author_email`
- **THEN** the email field's error meta shows the server message

### Requirement: Counters and states
A `field-count` meta SHALL show the current length and the maximum of its field while the shopper types. A `form-state` item SHALL show `default`, `submitting`, `success` or `fail`. After a successful answer the script SHALL fire the `kirki-ecom:form-submitted` event with the form type and the response.

#### Scenario: Counter
- **WHEN** a shopper types 42 characters in a field with a maximum of 1500
- **THEN** the counter shows "42 / 1500"

#### Scenario: Success event
- **WHEN** the server accepts a review form
- **THEN** the success state shows and `kirki-ecom:form-submitted` fires with type `review`

### Requirement: Reusable for other forms
A new form type SHALL need only a form class (fields, rules, endpoint) and a preset. The input, meta, action and item renderers and the form script SHALL NOT need a change for a new form type.

#### Scenario: Coupon form later
- **WHEN** a developer adds a form type `coupon` with one field `code`
- **THEN** the existing input, error meta, submit action, state item and script work for it without a change
