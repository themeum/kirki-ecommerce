/**
 * Kirki eCommerce Braintree payment dialog.
 *
 * BraintreeCheckout::markup() loads this file after the Braintree client script and then calls
 * kirkiBraintreeCheckout(config). The dialog shows the payment methods that the Braintree account
 * and the browser support. Each method ends in a payment method nonce, which goes to the charge URL
 * in a form that is built only at that moment: the storefront submits every form that is in the
 * gateway markup, so the markup and the dialog never hold a form.
 *
 * Plain browser JavaScript, ES2017 at most (const, let, arrow functions): no build step, so use
 * no syntax that is newer, such as optional chaining. Never log a nonce, card data or bank data.
 */
(function () {
    'use strict';

    const SETUP_TIMEOUT_MS = 30000;
    const APPLE_PAY_VERSION = 3;
    const PAYPAL_BUTTON_HEIGHT = 44;
    const WALLETS = ['applePay', 'googlePay', 'paypal', 'payLater', 'venmo'];
    const SECTIONS = ['card', 'bank', 'ach'];
    const SECTION_LABELS = { card: 'card', bank: 'bank', ach: 'usBankAccount' };
    const CARD_FIELDS = [
        ['number', 'cardNumber'],
        ['expirationDate', 'expirationDate'],
        ['cvv', 'cvv'],
        ['cardholderName', 'cardholderName']
    ];
    const HOSTED_FIELD_STYLES = {
        input: {
            'font-size': '16px',
            'font-family': '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif',
            color: '#1f2328'
        },
        '.invalid': { color: '#b42318' }
    };
    const FIELDS_INVALID_CODES = ['HOSTED_FIELDS_FIELDS_EMPTY', 'HOSTED_FIELDS_FIELDS_INVALID'];
    const VENMO_CANCEL_CODES = [
        'VENMO_CANCELED',
        'VENMO_APP_CANCELED',
        'VENMO_CUSTOMER_CANCELED',
        'VENMO_DESKTOP_CANCELED',
        'VENMO_MOBILE_POLLING_TOKENIZATION_CANCELED'
    ];
    const LOCAL_CANCEL_CODES = ['LOCAL_PAYMENT_CANCELED', 'LOCAL_PAYMENT_WINDOW_CLOSED'];
    const LOCAL_POPUP_BLOCKED_CODE = 'LOCAL_PAYMENT_WINDOW_OPEN_FAILED';
    const GOOGLE_PAY_CANCEL_CODE = 'CANCELED';

    const loadedScripts = {};

    /* Helpers ------------------------------------------------------------------------------- */

    function createElement(tag, className, text) {
        const element = document.createElement(tag);

        if (className) {
            element.className = className;
        }
        if (text !== undefined) {
            element.textContent = text;
        }

        return element;
    }

    function createButton(className, text) {
        const button = createElement('button', className, text);

        button.type = 'button';

        return button;
    }

    function isFilled(value) {
        return typeof value === 'string' ? value.trim() !== '' : value !== undefined && value !== null;
    }

    /** PHP encodes an empty array as [], so treat anything that is not a plain object as empty. */
    function asObject(value) {
        return value && typeof value === 'object' && !Array.isArray(value) ? value : {};
    }

    function withoutEmpty(source) {
        const result = {};
        const object = asObject(source);

        Object.keys(object).forEach((key) => {
            if (isFilled(object[key])) {
                result[key] = object[key];
            }
        });

        return result;
    }

    function hasKeys(object) {
        return Object.keys(object).length > 0;
    }

    /** A function replacement, so a "$1" in a price such as "$10.50" is not read as a pattern. */
    function format(template, value) {
        return String(template).replace(/%(1\$)?s/, () => {
            return value;
        });
    }

    function errorCode(error) {
        return (error && (error.code || error.statusCode)) || 'UNKNOWN';
    }

    /** Log only the code and message of an error: never a payload. */
    function logWarning(context, error) {
        if (window.console && window.console.warn) {
            window.console.warn('Kirki eCommerce Braintree (' + context + '):', errorCode(error), (error && error.message) || '');
        }
    }

    /** An error that carries the message to show in the dialog. */
    function paymentError(message, cause) {
        return { kecomMessage: message, code: errorCode(cause), message: (cause && cause.message) || '' };
    }

    function withTimeout(promise, milliseconds) {
        return new Promise((resolve, reject) => {
            const timer = setTimeout(() => {
                reject({ code: 'KECOM_SETUP_TIMEOUT', message: 'Setup took too long.' });
            }, milliseconds);

            promise.then((value) => {
                clearTimeout(timer);
                resolve(value);
            }, (error) => {
                clearTimeout(timer);
                reject(error);
            });
        });
    }

    /** Run a setup step; a failure or a timeout only hides that method. */
    function guard(context, start) {
        let promise;

        try {
            promise = Promise.resolve(start());
        } catch (error) {
            promise = Promise.reject(error);
        }

        return withTimeout(promise, SETUP_TIMEOUT_MS).catch((error) => {
            logWarning(context, error);
        });
    }

    function loadScript(script) {
        if (!loadedScripts[script.url]) {
            loadedScripts[script.url] = new Promise((resolve, reject) => {
                const element = document.createElement('script');

                if (script.integrity) {
                    element.setAttribute('integrity', script.integrity);
                    element.setAttribute('crossorigin', 'anonymous');
                }
                element.onload = () => {
                    resolve();
                };
                element.onerror = () => {
                    reject({ code: 'KECOM_SCRIPT_LOAD_FAILED', message: script.url });
                };
                element.src = script.url;
                document.head.appendChild(element);
            });
        }

        return loadedScripts[script.url];
    }

    function loadScripts(ctx, names) {
        return Promise.all(names.map((name) => {
            const script = ctx.config.scripts && ctx.config.scripts[name];

            return script ? loadScript(script) : Promise.reject({ code: 'KECOM_SCRIPT_MISSING', message: name });
        }));
    }

    /* Dialog -------------------------------------------------------------------------------- */

    function buildDialog(ctx) {
        const config = ctx.config;
        const i18n = ctx.i18n;
        let root = document.getElementById(config.rootId);
        const titleId = config.rootId + '-title';
        const overlay = createElement('div', 'kecom-braintree__overlay');
        const panel = createElement('div', 'kecom-braintree__panel');
        const title = createElement('h2', 'kecom-braintree__title', i18n.title);
        const total = createElement('p', 'kecom-braintree__total');
        const status = createElement('p', 'kecom-braintree__status');
        const alert = createElement('div', 'kecom-braintree__alert');
        const methods = createElement('div', 'kecom-braintree__methods kecom-braintree__methods--loading');
        const walletList = createElement('div', 'kecom-braintree__wallets');
        const separator = createElement('p', 'kecom-braintree__separator', i18n.or);
        const chooser = createElement('div', 'kecom-braintree__chooser');
        const cancel = createButton('kecom-braintree__cancel', i18n.cancel);
        const ui = {
            root: root,
            panel: panel,
            status: status,
            alert: alert,
            methods: methods,
            separator: separator,
            chooser: chooser,
            cancel: cancel,
            wallets: {},
            sections: {},
            chooserButtons: {}
        };

        if (!root) {
            root = createElement('div', 'kecom-braintree');
            root.id = config.rootId;
            document.body.appendChild(root);
            ui.root = root;
        }

        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-modal', 'true');
        panel.setAttribute('aria-labelledby', titleId);
        panel.tabIndex = -1;
        title.id = titleId;

        total.appendChild(createElement('span', 'kecom-braintree__total-label', i18n.total));
        total.appendChild(createElement('strong', 'kecom-braintree__total-amount', config.amountDisplay));

        status.setAttribute('role', 'status');
        alert.setAttribute('role', 'alert');
        methods.setAttribute('aria-busy', 'true');
        separator.hidden = true;
        chooser.hidden = true;
        chooser.setAttribute('role', 'group');
        chooser.setAttribute('aria-label', i18n.chooseBank);

        WALLETS.forEach((key) => {
            ui.wallets[key] = createElement('div', 'kecom-braintree__wallet kecom-braintree__wallet--' + key);
            walletList.appendChild(ui.wallets[key]);
        });

        methods.appendChild(walletList);
        methods.appendChild(separator);
        methods.appendChild(chooser);

        SECTIONS.forEach((key) => {
            ui.sections[key] = createElement('div', 'kecom-braintree__section kecom-braintree__section--' + key);
            methods.appendChild(ui.sections[key]);
        });

        cancel.addEventListener('click', () => {
            window.location.href = config.cancelUrl;
        });

        panel.appendChild(title);
        panel.appendChild(total);
        panel.appendChild(status);
        panel.appendChild(alert);
        panel.appendChild(methods);
        panel.appendChild(cancel);

        overlay.appendChild(createFocusSentinel(() => {
            focusLast(ui);
        }));
        overlay.appendChild(panel);
        overlay.appendChild(createFocusSentinel(() => {
            panel.focus();
        }));

        root.appendChild(overlay);
        root.hidden = false;

        lockPageScroll();
        panel.focus();

        return ui;
    }

    /**
     * Focus sentinels keep Tab inside the dialog, also from inside a payment iframe. Escape is
     * not handled on purpose, so the shopper does not cancel the payment by accident.
     */
    function createFocusSentinel(onFocus) {
        const sentinel = createElement('span', 'kecom-braintree__sentinel');

        sentinel.tabIndex = 0;
        sentinel.addEventListener('focus', onFocus);

        return sentinel;
    }

    function focusLast(ui) {
        if (ui.cancel.disabled) {
            ui.panel.focus();
        } else {
            ui.cancel.focus();
        }
    }

    function lockPageScroll() {
        document.documentElement.classList.add('kecom-braintree-scroll-lock');
        document.body.classList.add('kecom-braintree-scroll-lock');
    }

    function showStatus(ctx, text) {
        ctx.ui.status.textContent = text || '';
    }

    function showError(ctx, text) {
        ctx.ui.alert.textContent = text || '';
    }

    function setControlsDisabled(ctx, disabled) {
        const controls = ctx.ui.methods.querySelectorAll('button, input, select');

        Array.prototype.forEach.call(controls, (control) => {
            control.disabled = disabled;
        });
        ctx.ui.root.classList.toggle('kecom-braintree--busy', disabled);
    }

    /** Start a payment flow. Returns false while another flow runs or after the submit. */
    function beginFlow(ctx) {
        if (ctx.busy || ctx.submitted) {
            return false;
        }

        ctx.busy = true;
        showError(ctx, '');
        setControlsDisabled(ctx, true);

        return true;
    }

    /** End a flow without a nonce, so the shopper can try again or choose another method. */
    function endFlowWithError(ctx, message, error) {
        if (ctx.submitted) {
            return;
        }
        if (error) {
            logWarning('payment', error);
        }

        ctx.busy = false;
        setControlsDisabled(ctx, false);
        showError(ctx, message);
    }

    function failFlow(ctx, error, fallbackMessage) {
        endFlowWithError(ctx, (error && error.kecomMessage) || fallbackMessage, error);
    }

    /** End a flow once, for flows whose provider can report more than one end. */
    function createFlowEnd(ctx) {
        let ended = false;

        return (message, error) => {
            if (!ended) {
                ended = true;
                endFlowWithError(ctx, message, error);
            }
        };
    }

    function showSetupError(ctx) {
        removeElement(ctx.ui.methods);
        showStatus(ctx, '');
        showError(ctx, ctx.i18n.setupError);
    }

    /* Submit -------------------------------------------------------------------------------- */

    function addHiddenField(form, name, value) {
        const input = document.createElement('input');

        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    }

    /** Post the nonce to the charge URL. Runs once; every later call does nothing. */
    function submitNonce(ctx, method, nonce) {
        const config = ctx.config;

        if (ctx.submitted) {
            return;
        }

        ctx.submitted = true;
        ctx.busy = true;
        setControlsDisabled(ctx, true);
        ctx.ui.cancel.disabled = true;
        ctx.ui.methods.hidden = true;
        showError(ctx, '');
        showStatus(ctx, ctx.i18n.processing);

        const form = document.createElement('form');
        form.method = 'post';
        form.action = config.chargeUrl;
        form.hidden = true;
        addHiddenField(form, config.fields.attempt, config.attempt);
        addHiddenField(form, config.fields.method, method);
        addHiddenField(form, config.fields.nonce, nonce);
        addHiddenField(form, config.fields.deviceData, ctx.deviceData || '');
        document.body.appendChild(form);
        form.submit();
    }

    /* 3D Secure ----------------------------------------------------------------------------- */

    function setUpThreeDSecure(ctx) {
        if (!ctx.gateway.threeDSecureEnabled) {
            return null;
        }

        return loadScripts(ctx, ['three-d-secure']).then(() => {
            return window.braintree.threeDSecure.create({ client: ctx.client, version: 2 });
        }).then((instance) => {
            ctx.threeDSecure = instance;
        });
    }

    /**
     * Verify a card nonce with 3D Secure when the account has it. Rejects with the 3D Secure
     * message when the bank could not verify the card and liability could have shifted.
     */
    function verifyWithThreeDSecure(ctx, payload) {
        const data = asObject(ctx.config.threeDSecure);
        const billingAddress = withoutEmpty(data.billingAddress);

        if (!ctx.threeDSecure) {
            return payload;
        }

        const options = {
            amount: ctx.config.amount,
            nonce: payload.nonce,
            onLookupComplete: (lookup, next) => {
                next();
            }
        };

        if (payload.details && payload.details.bin) {
            options.bin = payload.details.bin;
        }
        if (isFilled(data.email)) {
            options.email = data.email;
        }
        if (isFilled(data.mobilePhoneNumber)) {
            options.mobilePhoneNumber = data.mobilePhoneNumber;
        }
        if (hasKeys(billingAddress)) {
            options.billingAddress = billingAddress;
        }

        return ctx.threeDSecure.verifyCard(options).then((result) => {
            if (result.liabilityShiftPossible && !result.liabilityShifted) {
                throw paymentError(ctx.i18n.threeDSecureFailed, { code: 'KECOM_LIABILITY_NOT_SHIFTED' });
            }

            return result;
        }, (error) => {
            throw paymentError(ctx.i18n.threeDSecureFailed, error);
        });
    }

    /* Data collector ------------------------------------------------------------------------ */

    function setUpDataCollector(ctx) {
        return loadScripts(ctx, ['data-collector']).then(() => {
            return window.braintree.dataCollector.create({ client: ctx.client });
        }).then((instance) => {
            ctx.deviceData = instance.deviceData || '';
        });
    }

    /* Card ---------------------------------------------------------------------------------- */

    function setUpCard(ctx) {
        const section = ctx.ui.sections.card;
        const grid = createElement('div', 'kecom-braintree__fields');
        const containers = {};
        const fields = {};
        const button = createButton('kecom-braintree__pay', format(ctx.i18n.pay, ctx.config.amountDisplay));

        CARD_FIELDS.forEach((item) => {
            const key = item[0];
            const id = ctx.config.rootId + '-card-' + key;
            const field = createElement('div', 'kecom-braintree__field kecom-braintree__field--' + key);
            const label = createElement('label', 'kecom-braintree__label', ctx.i18n[item[1]]);
            const container = createElement('div', 'kecom-braintree__hosted-field');

            label.htmlFor = id;
            container.id = id;
            field.appendChild(label);
            field.appendChild(container);
            grid.appendChild(field);
            containers[key] = container;
            fields[key] = { container: container };
        });

        section.appendChild(grid);
        section.appendChild(button);

        return loadScripts(ctx, ['hosted-fields']).then(() => {
            return window.braintree.hostedFields.create({ client: ctx.client, fields: fields, styles: HOSTED_FIELD_STYLES });
        }).then((hostedFields) => {
            hostedFields.on('validityChange', (event) => {
                const state = event.fields[event.emittedBy];

                containers[event.emittedBy].classList.toggle('kecom-braintree__hosted-field--invalid', !state.isValid && !state.isPotentiallyValid);
            });
            button.addEventListener('click', () => {
                payWithCard(ctx, hostedFields);
            });
            ctx.available.card = true;
        });
    }

    function payWithCard(ctx, hostedFields) {
        if (!beginFlow(ctx)) {
            return;
        }

        hostedFields.tokenize().then((payload) => {
            return verifyWithThreeDSecure(ctx, payload);
        }, (error) => {
            const invalid = FIELDS_INVALID_CODES.indexOf(errorCode(error)) !== -1;

            throw paymentError(invalid ? ctx.i18n.fieldsInvalid : ctx.i18n.paymentFailed, error);
        }).then((payload) => {
            submitNonce(ctx, ctx.config.methods.card, payload.nonce);
        }).catch((error) => {
            failFlow(ctx, error, ctx.i18n.paymentFailed);
        });
    }

    /* PayPal and Pay Later ------------------------------------------------------------------ */

    function setUpPayPal(ctx) {
        let checkout;

        if (!ctx.gateway.paypalEnabled) {
            return null;
        }

        return loadScripts(ctx, ['paypal-checkout']).then(() => {
            return window.braintree.paypalCheckout.create({ client: ctx.client });
        }).then((instance) => {
            checkout = instance;

            return instance.loadPayPalSDK({ currency: ctx.config.currency, intent: 'capture', 'enable-funding': 'paylater' });
        }).then(() => {
            return renderPayPalButton(ctx, checkout, window.paypal.FUNDING.PAYPAL, 'paypal');
        }).then((shown) => {
            if (!shown) {
                return null;
            }

            // Pay Later is optional: its failure must not hide PayPal.
            return Promise.resolve().then(() => {
                return renderPayPalButton(ctx, checkout, window.paypal.FUNDING.PAYLATER, 'payLater');
            }).catch((error) => {
                logWarning('pay-later', error);
            });
        });
    }

    function payPalPaymentOptions(ctx) {
        const config = ctx.config;
        const options = { flow: 'checkout', amount: config.amount, currency: config.currency, intent: 'capture' };

        if (config.paypalShippingAddress) {
            options.enableShippingAddress = true;
            options.shippingAddressEditable = false;
            options.shippingAddressOverride = config.paypalShippingAddress;
        }

        return options;
    }

    /** Render one PayPal button. Resolves with false when PayPal says it is not eligible. */
    function renderPayPalButton(ctx, checkout, fundingSource, key) {

        // Without a funding source, paypal.Buttons renders every button.
        if (!fundingSource) {
            return Promise.resolve(false);
        }

        const button = window.paypal.Buttons({
            fundingSource: fundingSource,
            style: { height: PAYPAL_BUTTON_HEIGHT },
            onClick: (data, actions) => {
                return beginFlow(ctx) ? actions.resolve() : actions.reject();
            },
            createOrder: () => {
                return checkout.createPayment(payPalPaymentOptions(ctx));
            },
            onApprove: (data) => {
                return checkout.tokenizePayment(data).then((payload) => {
                    submitNonce(ctx, ctx.config.methods.paypal, payload.nonce);
                }).catch((error) => {
                    failFlow(ctx, error, ctx.i18n.paymentFailed);
                });
            },
            onCancel: () => {
                endFlowWithError(ctx, ctx.i18n.paymentCancelled);
            },
            onError: (error) => {
                endFlowWithError(ctx, ctx.i18n.paymentFailed, error);
            }
        });

        if (!button.isEligible()) {
            return Promise.resolve(false);
        }

        return button.render(ctx.ui.wallets[key]).then(() => {
            ctx.available[key] = true;

            return true;
        });
    }

    /* Venmo --------------------------------------------------------------------------------- */

    function setUpVenmo(ctx) {
        if (!ctx.gateway.payWithVenmo || !ctx.config.venmoAllowed) {
            return null;
        }

        return loadScripts(ctx, ['venmo']).then(() => {
            return window.braintree.venmo.create({
                client: ctx.client,
                allowDesktop: true,
                allowNewBrowserTab: false,
                mobileWebFallBack: true,
                paymentMethodUsage: 'single_use'
            });
        }).then((venmo) => {

            // The shopper came back from the Venmo app to this tab: finish that payment.
            if (venmo.hasTokenizationResult()) {
                ctx.onReady = () => {
                    payWithVenmo(ctx, venmo);
                };
            }

            if (!venmo.isBrowserSupported()) {
                return;
            }

            const button = createButton('kecom-braintree__wallet-button kecom-braintree__wallet-button--venmo', 'Venmo');
            button.addEventListener('click', () => {
                payWithVenmo(ctx, venmo);
            });
            ctx.ui.wallets.venmo.appendChild(button);
            ctx.available.venmo = true;
        });
    }

    function payWithVenmo(ctx, venmo) {
        if (!beginFlow(ctx)) {
            return;
        }

        venmo.tokenize().then((payload) => {
            submitNonce(ctx, ctx.config.methods.venmo, payload.nonce);
        }).catch((error) => {
            const cancelled = VENMO_CANCEL_CODES.indexOf(errorCode(error)) !== -1;

            endFlowWithError(ctx, cancelled ? ctx.i18n.paymentCancelled : ctx.i18n.paymentFailed, error);
        });
    }

    /* Apple Pay ----------------------------------------------------------------------------- */

    function canUseApplePay() {
        try {
            return Boolean(window.ApplePaySession) &&
                window.ApplePaySession.supportsVersion(APPLE_PAY_VERSION) &&
                window.ApplePaySession.canMakePayments();
        } catch (error) {
            return false;
        }
    }

    /** Apple Pay needs a non-empty label; fall back to the site host when the store has no name. */
    function walletLabel(ctx) {
        return ctx.config.storeName || window.location.hostname;
    }

    function setUpApplePay(ctx) {
        if (!ctx.gateway.applePayWeb || !canUseApplePay()) {
            return null;
        }

        return loadScripts(ctx, ['apple-pay']).then(() => {
            return window.braintree.applePay.create({ client: ctx.client });
        }).then((applePay) => {
            const button = createButton('kecom-braintree__apple-pay');

            button.setAttribute('aria-label', 'Apple Pay');
            button.appendChild(createElement('span', 'kecom-braintree__apple-pay-text', 'Apple Pay'));
            button.addEventListener('click', () => {
                payWithApplePay(ctx, applePay);
            });
            ctx.ui.wallets.applePay.appendChild(button);
            ctx.available.applePay = true;
        });
    }

    /** Apple requires the session to be created and begun synchronously in the click. */
    function payWithApplePay(ctx, applePay) {
        const config = ctx.config;
        let session;

        if (!beginFlow(ctx)) {
            return;
        }

        const end = createFlowEnd(ctx);

        try {
            session = new window.ApplePaySession(APPLE_PAY_VERSION, applePay.createPaymentRequest({
                total: { label: walletLabel(ctx), amount: config.amount },
                currencyCode: config.currency
            }));
        } catch (error) {
            end(ctx.i18n.paymentFailed, error);

            return;
        }

        session.onvalidatemerchant = (event) => {
            applePay.performValidation({ validationURL: event.validationURL, displayName: walletLabel(ctx) }).then((merchantSession) => {
                session.completeMerchantValidation(merchantSession);
            }).catch((error) => {
                end(ctx.i18n.paymentFailed, error);
                session.abort();
            });
        };

        session.onpaymentauthorized = (event) => {
            applePay.tokenize({ token: event.payment.token }).then((payload) => {
                session.completePayment(window.ApplePaySession.STATUS_SUCCESS);
                submitNonce(ctx, config.methods.applePay, payload.nonce);
            }).catch((error) => {
                session.completePayment(window.ApplePaySession.STATUS_FAILURE);
                end(ctx.i18n.paymentFailed, error);
            });
        };

        session.oncancel = () => {
            end(ctx.i18n.paymentCancelled);
        };

        session.begin();
    }

    /* Google Pay ---------------------------------------------------------------------------- */

    function setUpGooglePay(ctx) {
        const config = ctx.config;
        let googlePayment;

        if (!ctx.gateway.androidPay || (config.environment !== 'sandbox' && !config.googleMerchantId)) {
            return null;
        }

        return loadScripts(ctx, ['google-payment', 'google-pay']).then(() => {
            return window.braintree.googlePayment.create({
                client: ctx.client,
                googlePayVersion: 2,
                googleMerchantId: config.googleMerchantId || undefined
            });
        }).then((instance) => {
            const paymentsClient = new window.google.payments.api.PaymentsClient({
                environment: config.environment === 'sandbox' ? 'TEST' : 'PRODUCTION'
            });

            googlePayment = instance;

            return paymentsClient.isReadyToPay({
                apiVersion: 2,
                apiVersionMinor: 0,
                allowedPaymentMethods: googlePayment.createPaymentDataRequest().allowedPaymentMethods,
                existingPaymentMethodRequired: true
            }).then((response) => {
                if (!response.result) {
                    return;
                }

                ctx.ui.wallets.googlePay.appendChild(paymentsClient.createButton({
                    buttonSizeMode: 'fill',
                    onClick: () => {
                        payWithGooglePay(ctx, googlePayment, paymentsClient);
                    }
                }));
                ctx.available.googlePay = true;
            });
        });
    }

    function payWithGooglePay(ctx, googlePayment, paymentsClient) {
        const config = ctx.config;

        if (!beginFlow(ctx)) {
            return;
        }

        const request = googlePayment.createPaymentDataRequest({
            transactionInfo: { currencyCode: config.currency, totalPriceStatus: 'FINAL', totalPrice: config.amount }
        });

        paymentsClient.loadPaymentData(request).then((paymentData) => {
            return googlePayment.parseResponse(paymentData);
        }).then((payload) => {
            // A card that is not network tokenized (PAN_ONLY) can still take 3D Secure.
            if (payload.details && payload.details.isNetworkTokenized === false) {
                return verifyWithThreeDSecure(ctx, payload);
            }

            return payload;
        }).then((payload) => {
            submitNonce(ctx, config.methods.googlePay, payload.nonce);
        }).catch((error) => {
            if (error && error.statusCode === GOOGLE_PAY_CANCEL_CODE) {
                endFlowWithError(ctx, ctx.i18n.paymentCancelled);

                return;
            }

            failFlow(ctx, error, ctx.i18n.paymentFailed);
        });
    }

    /* Local methods (Bank) ------------------------------------------------------------------ */

    function localMethodsForCustomer(config) {
        const country = String(asObject(asObject(config.localPayment).address).countryCode || '').toUpperCase();

        if (!country || !Array.isArray(config.localMethods)) {
            return [];
        }

        return config.localMethods.filter((method) => {
            return Array.isArray(method.countries) && method.countries.indexOf(country) !== -1;
        });
    }

    function setUpLocalMethods(ctx) {
        const methods = localMethodsForCustomer(ctx.config);

        if (ctx.gateway.paypalEnabled !== true || !methods.length) {
            return null;
        }

        return loadScripts(ctx, ['local-payment']).then(() => {
            return window.braintree.localPayment.create({ client: ctx.client });
        }).then((localPayment) => {
            const section = ctx.ui.sections.bank;
            const list = createElement('div', 'kecom-braintree__bank-list');

            section.appendChild(createElement('p', 'kecom-braintree__hint', ctx.i18n.chooseBank));
            methods.forEach((method) => {
                const button = createButton('kecom-braintree__bank-button', method.label);

                button.addEventListener('click', () => {
                    payWithLocalMethod(ctx, localPayment, method);
                });
                list.appendChild(button);
            });
            section.appendChild(list);
            ctx.available.bank = true;
        });
    }

    /** Tell the store the payment ID before the bank opens. Resolves with true or false. */
    function registerLocalPayment(ctx, paymentId) {
        const config = ctx.config;
        const body = new FormData();

        body.append(config.fields.attempt, config.attempt);
        body.append(config.fields.paymentId, paymentId);

        return fetch(config.localStartUrl, { method: 'POST', credentials: 'same-origin', body: body }).then((response) => {
            return response.ok;
        }, () => {
            return false;
        });
    }

    /** startPayment opens the pop-up, so it runs synchronously in the click. */
    function payWithLocalMethod(ctx, localPayment, method) {
        const config = ctx.config;
        const data = asObject(config.localPayment);
        const address = withoutEmpty(data.address);

        if (!beginFlow(ctx)) {
            return;
        }

        end = createFlowEnd(ctx);
        const options = {
            paymentType: method.type,
            amount: config.amount,
            currencyCode: config.currency,
            givenName: data.givenName || '',
            surname: data.surname || '',
            fallback: { url: config.localFallbackUrl, buttonText: ctx.i18n.returnToStore },
            onPaymentStart: (paymentData, start) => {
                return registerLocalPayment(ctx, paymentData.paymentId).then((registered) => {
                    if (registered) {
                        start();

                        return;
                    }

                    end(ctx.i18n.localStartFailed, { code: 'KECOM_LOCAL_START_FAILED' });
                    localPayment.closeWindow();
                });
            }
        };

        if (isFilled(data.email)) {
            options.email = data.email;
        }
        if (isFilled(data.phone)) {
            options.phone = data.phone;
        }
        if (hasKeys(address)) {
            options.address = address;
        }

        localPayment.startPayment(options).then((payload) => {
            submitNonce(ctx, config.methods.local, payload.nonce);
        }).catch((error) => {
            const code = errorCode(error);

            if (LOCAL_CANCEL_CODES.indexOf(code) !== -1) {
                end(ctx.i18n.paymentCancelled, error);
            } else if (code === LOCAL_POPUP_BLOCKED_CODE) {
                end(ctx.i18n.popupBlocked, error);
            } else {
                end(ctx.i18n.paymentFailed, error);
            }
        });
    }

    /* US bank account (ACH) ----------------------------------------------------------------- */

    function addField(ctx, parent, name, labelText, control) {
        const field = createElement('div', 'kecom-braintree__field kecom-braintree__field--' + name);
        const label = createElement('label', 'kecom-braintree__label', labelText);

        control.id = ctx.config.rootId + '-ach-' + name;
        label.htmlFor = control.id;
        field.appendChild(label);
        field.appendChild(control);
        parent.appendChild(field);

        return control;
    }

    function addInput(ctx, parent, name, labelText, value, numeric) {
        const input = createElement('input', 'kecom-braintree__input');

        input.type = 'text';
        input.value = value || '';
        if (numeric) {
            input.setAttribute('inputmode', 'numeric');
            input.setAttribute('autocomplete', 'off');
        }

        return addField(ctx, parent, name, labelText, input);
    }

    function addSelect(ctx, parent, name, labelText, options) {
        const select = createElement('select', 'kecom-braintree__input');

        options.forEach((option) => {
            const element = createElement('option', '', option[1]);

            element.value = option[0];
            select.appendChild(element);
        });

        return addField(ctx, parent, name, labelText, select);
    }

    function setUpAch(ctx) {
        if (!ctx.gateway.usBankAccount || !ctx.config.ach) {
            return null;
        }

        return loadScripts(ctx, ['us-bank-account']).then(() => {
            return window.braintree.usBankAccount.create({ client: ctx.client });
        }).then((usBankAccount) => {
            buildAchForm(ctx, usBankAccount);
            ctx.available.ach = true;
        });
    }

    function buildAchForm(ctx, usBankAccount) {
        const i18n = ctx.i18n;
        const ach = ctx.config.ach;
        const holder = asObject(ach.accountHolder);
        const section = ctx.ui.sections.ach;
        const personal = createElement('div', 'kecom-braintree__fields');
        const business = createElement('div', 'kecom-braintree__fields');
        const button = createButton('kecom-braintree__pay', ach.buttonLabel);
        const inputs = {};

        inputs.routingNumber = addInput(ctx, section, 'routing-number', i18n.routingNumber, '', true);
        inputs.routingNumber.maxLength = 9;
        inputs.accountNumber = addInput(ctx, section, 'account-number', i18n.accountNumber, '', true);
        inputs.accountNumber.maxLength = 17;
        inputs.accountType = addSelect(ctx, section, 'account-type', i18n.accountType, [['checking', i18n.checking], ['savings', i18n.savings]]);
        inputs.ownershipType = addSelect(ctx, section, 'ownership-type', i18n.ownershipType, [['personal', i18n.personal], ['business', i18n.business]]);
        inputs.firstName = addInput(ctx, personal, 'first-name', i18n.firstName, holder.firstName);
        inputs.lastName = addInput(ctx, personal, 'last-name', i18n.lastName, holder.lastName);
        inputs.businessName = addInput(ctx, business, 'business-name', i18n.businessName, '');
        business.hidden = true;

        inputs.ownershipType.addEventListener('change', () => {
            business.hidden = inputs.ownershipType.value !== 'business';
            personal.hidden = !business.hidden;
        });
        button.addEventListener('click', () => {
            payWithBankAccount(ctx, usBankAccount, inputs);
        });

        section.appendChild(personal);
        section.appendChild(business);
        section.appendChild(createElement('p', 'kecom-braintree__mandate', ach.mandateText));
        section.appendChild(button);
    }

    function markInvalid(input, invalid) {
        if (invalid) {
            input.setAttribute('aria-invalid', 'true');
        } else {
            input.removeAttribute('aria-invalid');
        }

        return invalid;
    }

    /** Read and check the bank fields. Returns null when a field is not valid. */
    function readBankDetails(ctx, inputs) {
        const routingNumber = inputs.routingNumber.value.replace(/\s+/g, '');
        const accountNumber = inputs.accountNumber.value.replace(/\s+/g, '');
        const ownershipType = inputs.ownershipType.value;
        const billingAddress = withoutEmpty(asObject(ctx.config.ach.accountHolder).billingAddress);
        const names = ownershipType === 'business' ? ['businessName'] : ['firstName', 'lastName'];
        let invalid = false;
        const details = {
            routingNumber: routingNumber,
            accountNumber: accountNumber,
            accountType: inputs.accountType.value,
            ownershipType: ownershipType
        };

        invalid = markInvalid(inputs.routingNumber, !/^\d{9}$/.test(routingNumber)) || invalid;
        invalid = markInvalid(inputs.accountNumber, !/^\d{1,17}$/.test(accountNumber)) || invalid;
        names.forEach((name) => {
            details[name] = inputs[name].value.trim();
            invalid = markInvalid(inputs[name], details[name] === '') || invalid;
        });

        if (hasKeys(billingAddress)) {
            details.billingAddress = billingAddress;
        }

        return invalid ? null : details;
    }

    function payWithBankAccount(ctx, usBankAccount, inputs) {

        if (ctx.busy || ctx.submitted) {
            return;
        }

        const details = readBankDetails(ctx, inputs);
        if (!details) {
            showError(ctx, ctx.i18n.bankFieldsInvalid);

            return;
        }

        beginFlow(ctx);
        usBankAccount.tokenize({ bankDetails: details, mandateText: ctx.config.ach.mandateText }).then((payload) => {
            submitNonce(ctx, ctx.config.methods.ach, payload.nonce);
        }).catch((error) => {
            failFlow(ctx, error, ctx.i18n.paymentFailed);
        });
    }

    /* Layout -------------------------------------------------------------------------------- */

    function selectSection(ctx, selected) {
        Object.keys(ctx.ui.chooserButtons).forEach((key) => {
            ctx.ui.chooserButtons[key].setAttribute('aria-pressed', key === selected ? 'true' : 'false');
            ctx.ui.sections[key].hidden = key !== selected;
        });
    }

    function buildChooser(ctx, sections) {
        sections.forEach((key) => {
            const button = createButton('kecom-braintree__choice', ctx.i18n[SECTION_LABELS[key]]);

            button.addEventListener('click', () => {
                selectSection(ctx, key);
            });
            ctx.ui.chooserButtons[key] = button;
            ctx.ui.chooser.appendChild(button);
        });

        ctx.ui.chooser.hidden = false;
        selectSection(ctx, sections[0]);
    }

    function removeElement(element) {
        if (element.parentNode) {
            element.parentNode.removeChild(element);
        }
    }

    /** Show the methods that set up, in the fixed order, and remove the rest. */
    function showAvailableMethods(ctx) {
        const ui = ctx.ui;
        const wallets = WALLETS.filter((key) => {
            return ctx.available[key];
        });
        const sections = SECTIONS.filter((key) => {
            return ctx.available[key];
        });

        WALLETS.concat(SECTIONS).forEach((key) => {
            if (!ctx.available[key]) {
                removeElement(ui.wallets[key] || ui.sections[key]);
            }
        });

        showStatus(ctx, '');

        if (!wallets.length && !sections.length) {
            removeElement(ui.methods);
            showError(ctx, ctx.i18n.noMethods);

            return;
        }

        ui.separator.hidden = !wallets.length || !sections.length;

        if (sections.length > 1) {
            buildChooser(ctx, sections);
        } else if (sections.length === 1) {
            ui.chooser.parentNode.replaceChild(
                createElement('h3', 'kecom-braintree__section-title', ctx.i18n[SECTION_LABELS[sections[0]]]),
                ui.chooser
            );
        }

        ui.methods.classList.remove('kecom-braintree__methods--loading');
        ui.methods.setAttribute('aria-busy', 'false');

        if (ctx.onReady) {
            ctx.onReady();
        }
    }

    function setUpMethods(ctx) {
        return Promise.all([
            guard('data-collector', () => {
                return setUpDataCollector(ctx);
            }),
            guard('three-d-secure', () => {
                return setUpThreeDSecure(ctx);
            }),
            guard('apple-pay', () => {
                return setUpApplePay(ctx);
            }),
            guard('google-pay', () => {
                return setUpGooglePay(ctx);
            }),
            guard('paypal', () => {
                return setUpPayPal(ctx);
            }),
            guard('venmo', () => {
                return setUpVenmo(ctx);
            }),
            guard('hosted-fields', () => {
                return setUpCard(ctx);
            }),
            guard('local-payment', () => {
                return setUpLocalMethods(ctx);
            }),
            guard('us-bank-account', () => {
                return setUpAch(ctx);
            })
        ]).then(() => {
            showAvailableMethods(ctx);
        });
    }

    /* Entry point --------------------------------------------------------------------------- */

    window.kirkiBraintreeCheckout = (config) => {
        const ctx = {
            config: config,
            i18n: config.i18n || {},
            ui: null,
            client: null,
            gateway: {},
            threeDSecure: null,
            deviceData: '',
            available: {},
            onReady: null,
            busy: false,
            submitted: false
        };

        ctx.ui = buildDialog(ctx);
        showStatus(ctx, ctx.i18n.loading);

        if (!window.braintree || !window.braintree.client) {
            logWarning('client', { code: 'KECOM_CLIENT_MISSING' });
            showSetupError(ctx);

            return;
        }

        window.braintree.client.create({ authorization: config.clientToken }).then((client) => {
            ctx.client = client;
            ctx.gateway = client.getConfiguration().gatewayConfiguration || {};

            return setUpMethods(ctx);
        }).catch((error) => {
            logWarning('client', error);
            showSetupError(ctx);
        });
    };
}());
