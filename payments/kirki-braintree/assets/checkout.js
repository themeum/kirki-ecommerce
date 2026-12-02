/**
 * Kirki eCommerce Braintree payment dialog.
 *
 * BraintreeCheckout::markup() loads this file after the Braintree client script and then calls
 * kirkiBraintreeCheckout(config). The dialog shows the payment methods that the Braintree account
 * and the browser support. Each method ends in a payment method nonce, which goes to the charge URL
 * in a form that is built only at that moment: the storefront submits every form that is in the
 * gateway markup, so the markup and the dialog never hold a form.
 *
 * Plain ES5: no build step. Never log a nonce, card data or bank data.
 */
(function () {
    'use strict';

    var SETUP_TIMEOUT_MS = 30000;
    var APPLE_PAY_VERSION = 3;
    var PAYPAL_BUTTON_HEIGHT = 44;
    var WALLETS = ['applePay', 'googlePay', 'paypal', 'payLater', 'venmo'];
    var SECTIONS = ['card', 'bank', 'ach'];
    var SECTION_LABELS = { card: 'card', bank: 'bank', ach: 'usBankAccount' };
    var CARD_FIELDS = [
        ['number', 'cardNumber'],
        ['expirationDate', 'expirationDate'],
        ['cvv', 'cvv'],
        ['cardholderName', 'cardholderName']
    ];
    var HOSTED_FIELD_STYLES = {
        input: {
            'font-size': '16px',
            'font-family': '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif',
            color: '#1f2328'
        },
        '.invalid': { color: '#b42318' }
    };
    var FIELDS_INVALID_CODES = ['HOSTED_FIELDS_FIELDS_EMPTY', 'HOSTED_FIELDS_FIELDS_INVALID'];
    var VENMO_CANCEL_CODES = [
        'VENMO_CANCELED',
        'VENMO_APP_CANCELED',
        'VENMO_CUSTOMER_CANCELED',
        'VENMO_DESKTOP_CANCELED',
        'VENMO_MOBILE_POLLING_TOKENIZATION_CANCELED'
    ];
    var LOCAL_CANCEL_CODES = ['LOCAL_PAYMENT_CANCELED', 'LOCAL_PAYMENT_WINDOW_CLOSED'];
    var LOCAL_POPUP_BLOCKED_CODE = 'LOCAL_PAYMENT_WINDOW_OPEN_FAILED';
    var GOOGLE_PAY_CANCEL_CODE = 'CANCELED';

    var loadedScripts = {};

    /* Helpers ------------------------------------------------------------------------------- */

    function createElement(tag, className, text) {
        var element = document.createElement(tag);

        if (className) {
            element.className = className;
        }
        if (text !== undefined) {
            element.textContent = text;
        }

        return element;
    }

    function createButton(className, text) {
        var button = createElement('button', className, text);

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
        var result = {};
        var object = asObject(source);

        Object.keys(object).forEach(function (key) {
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
        return String(template).replace(/%(1\$)?s/, function () {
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
        return new Promise(function (resolve, reject) {
            var timer = setTimeout(function () {
                reject({ code: 'KECOM_SETUP_TIMEOUT', message: 'Setup took too long.' });
            }, milliseconds);

            promise.then(function (value) {
                clearTimeout(timer);
                resolve(value);
            }, function (error) {
                clearTimeout(timer);
                reject(error);
            });
        });
    }

    /** Run a setup step; a failure or a timeout only hides that method. */
    function guard(context, start) {
        var promise;

        try {
            promise = Promise.resolve(start());
        } catch (error) {
            promise = Promise.reject(error);
        }

        return withTimeout(promise, SETUP_TIMEOUT_MS).catch(function (error) {
            logWarning(context, error);
        });
    }

    function loadScript(script) {
        if (!loadedScripts[script.url]) {
            loadedScripts[script.url] = new Promise(function (resolve, reject) {
                var element = document.createElement('script');

                if (script.integrity) {
                    element.setAttribute('integrity', script.integrity);
                    element.setAttribute('crossorigin', 'anonymous');
                }
                element.onload = function () {
                    resolve();
                };
                element.onerror = function () {
                    reject({ code: 'KECOM_SCRIPT_LOAD_FAILED', message: script.url });
                };
                element.src = script.url;
                document.head.appendChild(element);
            });
        }

        return loadedScripts[script.url];
    }

    function loadScripts(ctx, names) {
        return Promise.all(names.map(function (name) {
            var script = ctx.config.scripts && ctx.config.scripts[name];

            return script ? loadScript(script) : Promise.reject({ code: 'KECOM_SCRIPT_MISSING', message: name });
        }));
    }

    /* Dialog -------------------------------------------------------------------------------- */

    function buildDialog(ctx) {
        var config = ctx.config;
        var i18n = ctx.i18n;
        var root = document.getElementById(config.rootId);
        var titleId = config.rootId + '-title';
        var overlay = createElement('div', 'kecom-braintree__overlay');
        var panel = createElement('div', 'kecom-braintree__panel');
        var title = createElement('h2', 'kecom-braintree__title', i18n.title);
        var total = createElement('p', 'kecom-braintree__total');
        var status = createElement('p', 'kecom-braintree__status');
        var alert = createElement('div', 'kecom-braintree__alert');
        var methods = createElement('div', 'kecom-braintree__methods kecom-braintree__methods--loading');
        var walletList = createElement('div', 'kecom-braintree__wallets');
        var separator = createElement('p', 'kecom-braintree__separator', i18n.or);
        var chooser = createElement('div', 'kecom-braintree__chooser');
        var cancel = createButton('kecom-braintree__cancel', i18n.cancel);
        var ui = {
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

        WALLETS.forEach(function (key) {
            ui.wallets[key] = createElement('div', 'kecom-braintree__wallet kecom-braintree__wallet--' + key);
            walletList.appendChild(ui.wallets[key]);
        });

        methods.appendChild(walletList);
        methods.appendChild(separator);
        methods.appendChild(chooser);

        SECTIONS.forEach(function (key) {
            ui.sections[key] = createElement('div', 'kecom-braintree__section kecom-braintree__section--' + key);
            methods.appendChild(ui.sections[key]);
        });

        cancel.addEventListener('click', function () {
            window.location.href = config.cancelUrl;
        });

        panel.appendChild(title);
        panel.appendChild(total);
        panel.appendChild(status);
        panel.appendChild(alert);
        panel.appendChild(methods);
        panel.appendChild(cancel);

        overlay.appendChild(createFocusSentinel(function () {
            focusLast(ui);
        }));
        overlay.appendChild(panel);
        overlay.appendChild(createFocusSentinel(function () {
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
        var sentinel = createElement('span', 'kecom-braintree__sentinel');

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
        var controls = ctx.ui.methods.querySelectorAll('button, input, select');

        Array.prototype.forEach.call(controls, function (control) {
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
        var ended = false;

        return function (message, error) {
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
        var input = document.createElement('input');

        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    }

    /** Post the nonce to the charge URL. Runs once; every later call does nothing. */
    function submitNonce(ctx, method, nonce) {
        var config = ctx.config;
        var form;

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

        form = document.createElement('form');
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

        return loadScripts(ctx, ['three-d-secure']).then(function () {
            return window.braintree.threeDSecure.create({ client: ctx.client, version: 2 });
        }).then(function (instance) {
            ctx.threeDSecure = instance;
        });
    }

    /**
     * Verify a card nonce with 3D Secure when the account has it. Rejects with the 3D Secure
     * message when the bank could not verify the card and liability could have shifted.
     */
    function verifyWithThreeDSecure(ctx, payload) {
        var data = asObject(ctx.config.threeDSecure);
        var billingAddress = withoutEmpty(data.billingAddress);
        var options;

        if (!ctx.threeDSecure) {
            return payload;
        }

        options = {
            amount: ctx.config.amount,
            nonce: payload.nonce,
            onLookupComplete: function (lookup, next) {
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

        return ctx.threeDSecure.verifyCard(options).then(function (result) {
            if (result.liabilityShiftPossible && !result.liabilityShifted) {
                throw paymentError(ctx.i18n.threeDSecureFailed, { code: 'KECOM_LIABILITY_NOT_SHIFTED' });
            }

            return result;
        }, function (error) {
            throw paymentError(ctx.i18n.threeDSecureFailed, error);
        });
    }

    /* Data collector ------------------------------------------------------------------------ */

    function setUpDataCollector(ctx) {
        return loadScripts(ctx, ['data-collector']).then(function () {
            return window.braintree.dataCollector.create({ client: ctx.client });
        }).then(function (instance) {
            ctx.deviceData = instance.deviceData || '';
        });
    }

    /* Card ---------------------------------------------------------------------------------- */

    function setUpCard(ctx) {
        var section = ctx.ui.sections.card;
        var grid = createElement('div', 'kecom-braintree__fields');
        var containers = {};
        var fields = {};
        var button = createButton('kecom-braintree__pay', format(ctx.i18n.pay, ctx.config.amountDisplay));

        CARD_FIELDS.forEach(function (item) {
            var key = item[0];
            var id = ctx.config.rootId + '-card-' + key;
            var field = createElement('div', 'kecom-braintree__field kecom-braintree__field--' + key);
            var label = createElement('label', 'kecom-braintree__label', ctx.i18n[item[1]]);
            var container = createElement('div', 'kecom-braintree__hosted-field');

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

        return loadScripts(ctx, ['hosted-fields']).then(function () {
            return window.braintree.hostedFields.create({ client: ctx.client, fields: fields, styles: HOSTED_FIELD_STYLES });
        }).then(function (hostedFields) {
            hostedFields.on('validityChange', function (event) {
                var state = event.fields[event.emittedBy];

                containers[event.emittedBy].classList.toggle('kecom-braintree__hosted-field--invalid', !state.isValid && !state.isPotentiallyValid);
            });
            button.addEventListener('click', function () {
                payWithCard(ctx, hostedFields);
            });
            ctx.available.card = true;
        });
    }

    function payWithCard(ctx, hostedFields) {
        if (!beginFlow(ctx)) {
            return;
        }

        hostedFields.tokenize().then(function (payload) {
            return verifyWithThreeDSecure(ctx, payload);
        }, function (error) {
            var invalid = FIELDS_INVALID_CODES.indexOf(errorCode(error)) !== -1;

            throw paymentError(invalid ? ctx.i18n.fieldsInvalid : ctx.i18n.paymentFailed, error);
        }).then(function (payload) {
            submitNonce(ctx, ctx.config.methods.card, payload.nonce);
        }).catch(function (error) {
            failFlow(ctx, error, ctx.i18n.paymentFailed);
        });
    }

    /* PayPal and Pay Later ------------------------------------------------------------------ */

    function setUpPayPal(ctx) {
        var checkout;

        if (!ctx.gateway.paypalEnabled) {
            return null;
        }

        return loadScripts(ctx, ['paypal-checkout']).then(function () {
            return window.braintree.paypalCheckout.create({ client: ctx.client });
        }).then(function (instance) {
            checkout = instance;

            return instance.loadPayPalSDK({ currency: ctx.config.currency, intent: 'capture', 'enable-funding': 'paylater' });
        }).then(function () {
            return renderPayPalButton(ctx, checkout, window.paypal.FUNDING.PAYPAL, 'paypal');
        }).then(function (shown) {
            if (!shown) {
                return null;
            }

            // Pay Later is optional: its failure must not hide PayPal.
            return Promise.resolve().then(function () {
                return renderPayPalButton(ctx, checkout, window.paypal.FUNDING.PAYLATER, 'payLater');
            }).catch(function (error) {
                logWarning('pay-later', error);
            });
        });
    }

    function payPalPaymentOptions(ctx) {
        var config = ctx.config;
        var options = { flow: 'checkout', amount: config.amount, currency: config.currency, intent: 'capture' };

        if (config.paypalShippingAddress) {
            options.enableShippingAddress = true;
            options.shippingAddressEditable = false;
            options.shippingAddressOverride = config.paypalShippingAddress;
        }

        return options;
    }

    /** Render one PayPal button. Resolves with false when PayPal says it is not eligible. */
    function renderPayPalButton(ctx, checkout, fundingSource, key) {
        var button;

        // Without a funding source, paypal.Buttons renders every button.
        if (!fundingSource) {
            return Promise.resolve(false);
        }

        button = window.paypal.Buttons({
            fundingSource: fundingSource,
            style: { height: PAYPAL_BUTTON_HEIGHT },
            onClick: function (data, actions) {
                return beginFlow(ctx) ? actions.resolve() : actions.reject();
            },
            createOrder: function () {
                return checkout.createPayment(payPalPaymentOptions(ctx));
            },
            onApprove: function (data) {
                return checkout.tokenizePayment(data).then(function (payload) {
                    submitNonce(ctx, ctx.config.methods.paypal, payload.nonce);
                }).catch(function (error) {
                    failFlow(ctx, error, ctx.i18n.paymentFailed);
                });
            },
            onCancel: function () {
                endFlowWithError(ctx, ctx.i18n.paymentCancelled);
            },
            onError: function (error) {
                endFlowWithError(ctx, ctx.i18n.paymentFailed, error);
            }
        });

        if (!button.isEligible()) {
            return Promise.resolve(false);
        }

        return button.render(ctx.ui.wallets[key]).then(function () {
            ctx.available[key] = true;

            return true;
        });
    }

    /* Venmo --------------------------------------------------------------------------------- */

    function setUpVenmo(ctx) {
        if (!ctx.gateway.payWithVenmo || !ctx.config.venmoAllowed) {
            return null;
        }

        return loadScripts(ctx, ['venmo']).then(function () {
            return window.braintree.venmo.create({
                client: ctx.client,
                allowDesktop: true,
                allowNewBrowserTab: false,
                mobileWebFallBack: true,
                paymentMethodUsage: 'single_use'
            });
        }).then(function (venmo) {
            var button;

            // The shopper came back from the Venmo app to this tab: finish that payment.
            if (venmo.hasTokenizationResult()) {
                ctx.onReady = function () {
                    payWithVenmo(ctx, venmo);
                };
            }

            if (!venmo.isBrowserSupported()) {
                return;
            }

            button = createButton('kecom-braintree__wallet-button kecom-braintree__wallet-button--venmo', 'Venmo');
            button.addEventListener('click', function () {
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

        venmo.tokenize().then(function (payload) {
            submitNonce(ctx, ctx.config.methods.venmo, payload.nonce);
        }).catch(function (error) {
            var cancelled = VENMO_CANCEL_CODES.indexOf(errorCode(error)) !== -1;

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

        return loadScripts(ctx, ['apple-pay']).then(function () {
            return window.braintree.applePay.create({ client: ctx.client });
        }).then(function (applePay) {
            var button = createButton('kecom-braintree__apple-pay');

            button.setAttribute('aria-label', 'Apple Pay');
            button.appendChild(createElement('span', 'kecom-braintree__apple-pay-text', 'Apple Pay'));
            button.addEventListener('click', function () {
                payWithApplePay(ctx, applePay);
            });
            ctx.ui.wallets.applePay.appendChild(button);
            ctx.available.applePay = true;
        });
    }

    /** Apple requires the session to be created and begun synchronously in the click. */
    function payWithApplePay(ctx, applePay) {
        var config = ctx.config;
        var end;
        var session;

        if (!beginFlow(ctx)) {
            return;
        }

        end = createFlowEnd(ctx);

        try {
            session = new window.ApplePaySession(APPLE_PAY_VERSION, applePay.createPaymentRequest({
                total: { label: walletLabel(ctx), amount: config.amount },
                currencyCode: config.currency
            }));
        } catch (error) {
            end(ctx.i18n.paymentFailed, error);

            return;
        }

        session.onvalidatemerchant = function (event) {
            applePay.performValidation({ validationURL: event.validationURL, displayName: walletLabel(ctx) }).then(function (merchantSession) {
                session.completeMerchantValidation(merchantSession);
            }).catch(function (error) {
                end(ctx.i18n.paymentFailed, error);
                session.abort();
            });
        };

        session.onpaymentauthorized = function (event) {
            applePay.tokenize({ token: event.payment.token }).then(function (payload) {
                session.completePayment(window.ApplePaySession.STATUS_SUCCESS);
                submitNonce(ctx, config.methods.applePay, payload.nonce);
            }).catch(function (error) {
                session.completePayment(window.ApplePaySession.STATUS_FAILURE);
                end(ctx.i18n.paymentFailed, error);
            });
        };

        session.oncancel = function () {
            end(ctx.i18n.paymentCancelled);
        };

        session.begin();
    }

    /* Google Pay ---------------------------------------------------------------------------- */

    function setUpGooglePay(ctx) {
        var config = ctx.config;
        var googlePayment;

        if (!ctx.gateway.androidPay || (config.environment !== 'sandbox' && !config.googleMerchantId)) {
            return null;
        }

        return loadScripts(ctx, ['google-payment', 'google-pay']).then(function () {
            return window.braintree.googlePayment.create({
                client: ctx.client,
                googlePayVersion: 2,
                googleMerchantId: config.googleMerchantId || undefined
            });
        }).then(function (instance) {
            var paymentsClient = new window.google.payments.api.PaymentsClient({
                environment: config.environment === 'sandbox' ? 'TEST' : 'PRODUCTION'
            });

            googlePayment = instance;

            return paymentsClient.isReadyToPay({
                apiVersion: 2,
                apiVersionMinor: 0,
                allowedPaymentMethods: googlePayment.createPaymentDataRequest().allowedPaymentMethods,
                existingPaymentMethodRequired: true
            }).then(function (response) {
                if (!response.result) {
                    return;
                }

                ctx.ui.wallets.googlePay.appendChild(paymentsClient.createButton({
                    buttonSizeMode: 'fill',
                    onClick: function () {
                        payWithGooglePay(ctx, googlePayment, paymentsClient);
                    }
                }));
                ctx.available.googlePay = true;
            });
        });
    }

    function payWithGooglePay(ctx, googlePayment, paymentsClient) {
        var config = ctx.config;
        var request;

        if (!beginFlow(ctx)) {
            return;
        }

        request = googlePayment.createPaymentDataRequest({
            transactionInfo: { currencyCode: config.currency, totalPriceStatus: 'FINAL', totalPrice: config.amount }
        });

        paymentsClient.loadPaymentData(request).then(function (paymentData) {
            return googlePayment.parseResponse(paymentData);
        }).then(function (payload) {
            // A card that is not network tokenized (PAN_ONLY) can still take 3D Secure.
            if (payload.details && payload.details.isNetworkTokenized === false) {
                return verifyWithThreeDSecure(ctx, payload);
            }

            return payload;
        }).then(function (payload) {
            submitNonce(ctx, config.methods.googlePay, payload.nonce);
        }).catch(function (error) {
            if (error && error.statusCode === GOOGLE_PAY_CANCEL_CODE) {
                endFlowWithError(ctx, ctx.i18n.paymentCancelled);

                return;
            }

            failFlow(ctx, error, ctx.i18n.paymentFailed);
        });
    }

    /* Local methods (Bank) ------------------------------------------------------------------ */

    function localMethodsForCustomer(config) {
        var country = String(asObject(asObject(config.localPayment).address).countryCode || '').toUpperCase();

        if (!country || !Array.isArray(config.localMethods)) {
            return [];
        }

        return config.localMethods.filter(function (method) {
            return Array.isArray(method.countries) && method.countries.indexOf(country) !== -1;
        });
    }

    function setUpLocalMethods(ctx) {
        var methods = localMethodsForCustomer(ctx.config);

        if (ctx.gateway.paypalEnabled !== true || !methods.length) {
            return null;
        }

        return loadScripts(ctx, ['local-payment']).then(function () {
            return window.braintree.localPayment.create({ client: ctx.client });
        }).then(function (localPayment) {
            var section = ctx.ui.sections.bank;
            var list = createElement('div', 'kecom-braintree__bank-list');

            section.appendChild(createElement('p', 'kecom-braintree__hint', ctx.i18n.chooseBank));
            methods.forEach(function (method) {
                var button = createButton('kecom-braintree__bank-button', method.label);

                button.addEventListener('click', function () {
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
        var config = ctx.config;
        var body = new FormData();

        body.append(config.fields.attempt, config.attempt);
        body.append(config.fields.paymentId, paymentId);

        return fetch(config.localStartUrl, { method: 'POST', credentials: 'same-origin', body: body }).then(function (response) {
            return response.ok;
        }, function () {
            return false;
        });
    }

    /** startPayment opens the pop-up, so it runs synchronously in the click. */
    function payWithLocalMethod(ctx, localPayment, method) {
        var config = ctx.config;
        var data = asObject(config.localPayment);
        var address = withoutEmpty(data.address);
        var end;
        var options;

        if (!beginFlow(ctx)) {
            return;
        }

        end = createFlowEnd(ctx);
        options = {
            paymentType: method.type,
            amount: config.amount,
            currencyCode: config.currency,
            givenName: data.givenName || '',
            surname: data.surname || '',
            fallback: { url: config.localFallbackUrl, buttonText: ctx.i18n.returnToStore },
            onPaymentStart: function (paymentData, start) {
                return registerLocalPayment(ctx, paymentData.paymentId).then(function (registered) {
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

        localPayment.startPayment(options).then(function (payload) {
            submitNonce(ctx, config.methods.local, payload.nonce);
        }).catch(function (error) {
            var code = errorCode(error);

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
        var field = createElement('div', 'kecom-braintree__field kecom-braintree__field--' + name);
        var label = createElement('label', 'kecom-braintree__label', labelText);

        control.id = ctx.config.rootId + '-ach-' + name;
        label.htmlFor = control.id;
        field.appendChild(label);
        field.appendChild(control);
        parent.appendChild(field);

        return control;
    }

    function addInput(ctx, parent, name, labelText, value, numeric) {
        var input = createElement('input', 'kecom-braintree__input');

        input.type = 'text';
        input.value = value || '';
        if (numeric) {
            input.setAttribute('inputmode', 'numeric');
            input.setAttribute('autocomplete', 'off');
        }

        return addField(ctx, parent, name, labelText, input);
    }

    function addSelect(ctx, parent, name, labelText, options) {
        var select = createElement('select', 'kecom-braintree__input');

        options.forEach(function (option) {
            var element = createElement('option', '', option[1]);

            element.value = option[0];
            select.appendChild(element);
        });

        return addField(ctx, parent, name, labelText, select);
    }

    function setUpAch(ctx) {
        if (!ctx.gateway.usBankAccount || !ctx.config.ach) {
            return null;
        }

        return loadScripts(ctx, ['us-bank-account']).then(function () {
            return window.braintree.usBankAccount.create({ client: ctx.client });
        }).then(function (usBankAccount) {
            buildAchForm(ctx, usBankAccount);
            ctx.available.ach = true;
        });
    }

    function buildAchForm(ctx, usBankAccount) {
        var i18n = ctx.i18n;
        var ach = ctx.config.ach;
        var holder = asObject(ach.accountHolder);
        var section = ctx.ui.sections.ach;
        var personal = createElement('div', 'kecom-braintree__fields');
        var business = createElement('div', 'kecom-braintree__fields');
        var button = createButton('kecom-braintree__pay', ach.buttonLabel);
        var inputs = {};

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

        inputs.ownershipType.addEventListener('change', function () {
            business.hidden = inputs.ownershipType.value !== 'business';
            personal.hidden = !business.hidden;
        });
        button.addEventListener('click', function () {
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
        var routingNumber = inputs.routingNumber.value.replace(/\s+/g, '');
        var accountNumber = inputs.accountNumber.value.replace(/\s+/g, '');
        var ownershipType = inputs.ownershipType.value;
        var billingAddress = withoutEmpty(asObject(ctx.config.ach.accountHolder).billingAddress);
        var names = ownershipType === 'business' ? ['businessName'] : ['firstName', 'lastName'];
        var invalid = false;
        var details = {
            routingNumber: routingNumber,
            accountNumber: accountNumber,
            accountType: inputs.accountType.value,
            ownershipType: ownershipType
        };

        invalid = markInvalid(inputs.routingNumber, !/^\d{9}$/.test(routingNumber)) || invalid;
        invalid = markInvalid(inputs.accountNumber, !/^\d{1,17}$/.test(accountNumber)) || invalid;
        names.forEach(function (name) {
            details[name] = inputs[name].value.trim();
            invalid = markInvalid(inputs[name], details[name] === '') || invalid;
        });

        if (hasKeys(billingAddress)) {
            details.billingAddress = billingAddress;
        }

        return invalid ? null : details;
    }

    function payWithBankAccount(ctx, usBankAccount, inputs) {
        var details;

        if (ctx.busy || ctx.submitted) {
            return;
        }

        details = readBankDetails(ctx, inputs);
        if (!details) {
            showError(ctx, ctx.i18n.bankFieldsInvalid);

            return;
        }

        beginFlow(ctx);
        usBankAccount.tokenize({ bankDetails: details, mandateText: ctx.config.ach.mandateText }).then(function (payload) {
            submitNonce(ctx, ctx.config.methods.ach, payload.nonce);
        }).catch(function (error) {
            failFlow(ctx, error, ctx.i18n.paymentFailed);
        });
    }

    /* Layout -------------------------------------------------------------------------------- */

    function selectSection(ctx, selected) {
        Object.keys(ctx.ui.chooserButtons).forEach(function (key) {
            ctx.ui.chooserButtons[key].setAttribute('aria-pressed', key === selected ? 'true' : 'false');
            ctx.ui.sections[key].hidden = key !== selected;
        });
    }

    function buildChooser(ctx, sections) {
        sections.forEach(function (key) {
            var button = createButton('kecom-braintree__choice', ctx.i18n[SECTION_LABELS[key]]);

            button.addEventListener('click', function () {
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
        var ui = ctx.ui;
        var wallets = WALLETS.filter(function (key) {
            return ctx.available[key];
        });
        var sections = SECTIONS.filter(function (key) {
            return ctx.available[key];
        });

        WALLETS.concat(SECTIONS).forEach(function (key) {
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
            guard('data-collector', function () {
                return setUpDataCollector(ctx);
            }),
            guard('three-d-secure', function () {
                return setUpThreeDSecure(ctx);
            }),
            guard('apple-pay', function () {
                return setUpApplePay(ctx);
            }),
            guard('google-pay', function () {
                return setUpGooglePay(ctx);
            }),
            guard('paypal', function () {
                return setUpPayPal(ctx);
            }),
            guard('venmo', function () {
                return setUpVenmo(ctx);
            }),
            guard('hosted-fields', function () {
                return setUpCard(ctx);
            }),
            guard('local-payment', function () {
                return setUpLocalMethods(ctx);
            }),
            guard('us-bank-account', function () {
                return setUpAch(ctx);
            })
        ]).then(function () {
            showAvailableMethods(ctx);
        });
    }

    /* Entry point --------------------------------------------------------------------------- */

    window.kirkiBraintreeCheckout = function (config) {
        var ctx = {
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

        window.braintree.client.create({ authorization: config.clientToken }).then(function (client) {
            ctx.client = client;
            ctx.gateway = client.getConfiguration().gatewayConfiguration || {};

            return setUpMethods(ctx);
        }).catch(function (error) {
            logWarning('client', error);
            showSetupError(ctx);
        });
    };
}());
