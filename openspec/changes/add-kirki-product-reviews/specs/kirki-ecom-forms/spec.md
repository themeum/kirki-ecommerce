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
- **WHEN** the server answers 422 with `errors.title`
- **THEN** the title field shows its error state and its error meta shows the server message

### Requirement: Counters
A `field-count` meta SHALL show the current length and the maximum of its field while the shopper types.

#### Scenario: Counter
- **WHEN** a shopper types 42 characters in a field with a maximum of 1500
- **THEN** the counter shows "42 / 1500"

### Requirement: Form states come from the form instance
A form other than the review form (which has the states of its popup, see below) SHALL show its states through an `instance` of the `form` library asset inside it. The asset SHALL have the states `default` (with the form's Cancel and Submit buttons), `submitting`, `success` and `fail`, and no state for a field error. The form SHALL NOT hold its own Cancel and Submit buttons, so in `submitting`, `success` and `fail` only that state's blocks show. The page SHALL render every state and show only the current one, `default` first. The form SHALL NOT hold its own state blocks, and its settings SHALL NOT have a State control: the designer edits the states in Library Edit. After a successful answer the script SHALL fire the `kirki:ecom-form-submitted` event with the form type and the response.

#### Scenario: Page load
- **WHEN** a shopper opens a page with a review form
- **THEN** the `submitting`, `success` and `fail` states of the instance are in the page and hidden

#### Scenario: Success event
- **WHEN** the server accepts a review form
- **THEN** the instance shows its `success` state and `kirki:ecom-form-submitted` fires with type `review`

#### Scenario: Try again after a failure
- **WHEN** the instance shows its `fail` state and the shopper clicks "Try again"
- **THEN** the instance shows its `default` state and the fields keep the typed values

#### Scenario: Buttons give way to the state
- **WHEN** the shopper submits a review form and the answer is a success
- **THEN** Cancel and Submit are not shown while it submits and in the success state; only "Submitting…", then the message and "Done", show

#### Scenario: Edit the messages once
- **WHEN** a designer changes the success message of the `form` asset in Library Edit
- **THEN** every form that uses the asset shows the new message

### Requirement: Field states
A field SHALL have one `kirki-ecom-item` of type `field-state` for each of its states, `default` and `error`, side by side in the field group. Each SHALL hold its own blocks: the input as designed for that state, and in the `error` state the `field-error` meta. The page SHALL show the `default` state first, with the inputs of the hidden state disabled. The script SHALL show the `error` state while the field is invalid and the `default` state again when it passes. It SHALL move the typed value, the picked rating and the focus to the input that shows. Only the input of the shown state SHALL be checked and sent. A `field-error` meta outside a field state SHALL still work.

#### Scenario: Invalid field
- **WHEN** a shopper sends the form with 10 characters of review text
- **THEN** the text field shows its `error` state with the message and the same 10 characters, and its default input is disabled

#### Scenario: Field is fixed
- **WHEN** the shopper types until the text has 20 characters
- **THEN** the field shows its `default` state with the same text and keeps the focus

#### Scenario: Rating
- **WHEN** a shopper sends the form without a rating
- **THEN** the rating field shows its `error` state, with its own stars and message

#### Scenario: Design the error state
- **WHEN** a designer selects an input in a field state and sets State to Error
- **THEN** the canvas shows the `error` blocks of that field and hides its `default` blocks

### Requirement: Button words from the form class
A `kirki-ecom-meta` type `form-button-label` inside a form button SHALL show the word that the form class gives for the button it sits in (`form-submit` → `submit`, `form-cancel` → `cancel`, `form-retry` → `retry`), translated. The meta SHALL have no setting for the key. A form class without that key SHALL leave the meta's designed text. On the canvas and in Library Edit the meta SHALL show its designed text. The meta SHALL NOT change the button's role or the form's request.

#### Scenario: New review
- **WHEN** a customer without a review opens the review form
- **THEN** the submit button shows "Submit review" and the cancel button "Cancel"

#### Scenario: Edit a review
- **WHEN** a customer opens the review form with their review
- **THEN** the submit button shows "Update review"

#### Scenario: Word follows the button
- **WHEN** a `form-button-label` meta sits in the `form-cancel` button
- **THEN** it shows the form's `cancel` word, never the `submit` word

#### Scenario: Form type without labels
- **WHEN** a form class gives no labels
- **THEN** the button labels keep the text designed in the `form` asset

### Requirement: Reusable for other forms
A new form type SHALL need only a form class (fields, rules, endpoint, button labels) and a preset. The input, meta, action, item and instance renderers and the form script SHALL NOT need a change for a new form type.

#### Scenario: Coupon form later
- **WHEN** a developer adds a form type `coupon` with one field `code`
- **THEN** the existing input, field states, error meta, submit action, form instance and script work for it without a change

### Requirement: The review form popup has the form states
The review form popup SHALL have one wrapper, one overlay, one close button and one form, in the canvas and on the page; only the form's content SHALL change per state. The states `default`, `submitting`, `success` and `fail` SHALL be the states of the hidden `review-form` asset, held by an instance inside the form, and both variants of `review-form-popup` (`base` and `inline`) SHALL use it. `default` SHALL hold the fields and the Cancel and Submit buttons. `success` and `fail` SHALL show their design with no field. The inputs of the hidden states SHALL NOT be sent. The form SHALL NOT hold a `form` instance. `submitting` SHALL show the form with the typed values, every field disabled, and a "Submitting…" button in place of Cancel and Submit. After a send the popup SHALL show the state of the answer; "Try again" SHALL show `default` again with the typed values.

#### Scenario: Success shows only the success design
- **WHEN** the server accepts a review
- **THEN** the popup shows the success message and "Done", and no field, label, heading or Cancel and Submit button

#### Scenario: Fail shows only the error design
- **WHEN** the send fails
- **THEN** the popup shows the error message and "Try again" and no field; after "Try again" the form shows with the typed values

#### Scenario: Submitting keeps the fields
- **WHEN** the shopper submits the form
- **THEN** the popup shows the fields with the typed values, all disabled, and one "Submitting…" button, and the values are sent

#### Scenario: One frame for all states
- **WHEN** the form changes from `default` to `submitting`, `success` or `fail`
- **THEN** the same popup, overlay, close button and form stay, and only the content inside the form changes
