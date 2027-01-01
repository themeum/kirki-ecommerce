/*
 * Kirki eCommerce Global Payments card dialog.
 *
 * The card fields are Global Payments frames. They give a single-use card token, which goes to the
 * store. The store then runs 3-D Secure in steps: enroll, authenticate, and charge. The amount and
 * currency are never sent from here.
 *
 * Plain browser JavaScript, ES2017 at most: no build step. Never log a token or card data.
 */
(function () {
    'use strict';

    const METHOD_TIMEOUT_MS = 10000;
    const FORM_ID = 'kecom-globalpayments-card';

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

    /** Post values into a new hidden frame, for the bank's 3-D Secure pages. */
    function postToFrame(container, name, url, values, className) {
        const frame = createElement('iframe', className);
        const form = document.createElement('form');

        frame.name = name;
        frame.title = name;
        container.appendChild(frame);
        form.method = 'POST';
        form.action = url;
        form.target = name;
        Object.keys(values).forEach((key) => {
            const input = document.createElement('input');

            input.type = 'hidden';
            input.name = key;
            input.value = values[key];
            form.appendChild(input);
        });
        document.body.appendChild(form);
        form.submit();
        form.remove();

        return frame;
    }

    /** Wait for the store page that the bank returns to inside a frame. */
    function waitForMessage(config, type, timeout) {
        return new Promise((resolve) => {
            let timer = null;

            const listener = (event) => {
                const data = event.data;

                if (event.origin !== window.location.origin || !data || data.source !== config.messageSource || data.type !== type) {
                    return;
                }
                clearTimeout(timer);
                window.removeEventListener('message', listener);
                resolve(true);
            };

            window.addEventListener('message', listener);
            if (timeout) {
                timer = setTimeout(() => {
                    window.removeEventListener('message', listener);
                    resolve(false);
                }, timeout);
            }
        });
    }

    async function request(config, url, values) {
        const body = new URLSearchParams();

        body.append(config.fields.token, config.token);
        Object.keys(values).forEach((key) => {
            body.append(key, values[key]);
        });

        const response = await fetch(url, { method: 'POST', body, credentials: 'same-origin' });

        return response.json();
    }

    function browserData(methodStatus) {
        return {
            method_status: methodStatus,
            color_depth: window.screen.colorDepth,
            screen_height: window.screen.height,
            screen_width: window.screen.width,
            language: window.navigator.language,
            timezone: new Date().getTimezoneOffset()
        };
    }

    async function authenticate(ctx, reply) {
        let methodStatus = 'UNAVAILABLE';

        if (reply.methodUrl && reply.methodData) {
            const done = waitForMessage(ctx.config, 'method', METHOD_TIMEOUT_MS);
            const frame = postToFrame(ctx.bank, 'kecom-gp-method', reply.methodUrl, { threeDSMethodData: reply.methodData }, 'kecom-globalpayments__method');

            methodStatus = (await done) ? 'YES' : 'NO';
            frame.remove();
        }

        return request(ctx.config, ctx.config.urls.authenticate, browserData(methodStatus));
    }

    async function challenge(ctx, reply) {
        const done = waitForMessage(ctx.config, 'challenge');

        ctx.status.textContent = ctx.config.i18n.challenge;
        const frame = postToFrame(ctx.bank, 'kecom-gp-challenge', reply.url, { creq: reply.creq }, 'kecom-globalpayments__challenge');

        await done;
        frame.remove();
        ctx.status.textContent = ctx.config.i18n.processing;

        return { step: 'charge' };
    }

    async function pay(ctx, paymentId) {
        ctx.card.hidden = true;
        ctx.status.textContent = ctx.config.i18n.processing;

        try {
            let reply = await request(ctx.config, ctx.config.urls.enroll, { [ctx.config.fields.paymentId]: paymentId });

            while (reply && reply.step !== 'done') {
                if (reply.step === 'authenticate') {
                    reply = await authenticate(ctx, reply);
                } else if (reply.step === 'challenge') {
                    reply = await challenge(ctx, reply);
                } else if (reply.step === 'charge') {
                    reply = await request(ctx.config, ctx.config.urls.charge, {});
                } else {
                    break;
                }
            }

            if (reply && reply.step === 'done') {
                window.location.href = reply.redirect;
                return;
            }
            showError(ctx, reply && reply.message);
        } catch (error) {
            showError(ctx);
        }
    }

    /** A card token works once, so an error builds a new card form. */
    function showError(ctx, message) {
        ctx.status.textContent = message || ctx.config.i18n.error;
        buildCardForm(ctx);
    }

    function buildCardForm(ctx) {
        ctx.card.textContent = '';
        ctx.card.hidden = false;

        const holder = createElement('div');

        holder.id = FORM_ID;
        ctx.card.appendChild(holder);

        const form = window.GlobalPayments.creditCard.form('#' + FORM_ID, { style: 'gp-default' });

        form.on('token-success', (response) => {
            pay(ctx, response.paymentReference);
        });
        form.on('token-error', () => {
            ctx.status.textContent = ctx.config.i18n.error;
        });
    }

    window.kirkiGlobalPaymentsCheckout = (config) => {
        const root = document.getElementById(config.rootId);

        if (!root) {
            return;
        }

        const panel = createElement('div', 'kecom-globalpayments__panel');
        const cancel = createElement('button', 'kecom-globalpayments__cancel', config.i18n.cancel);
        const ctx = {
            config,
            status: createElement('p', 'kecom-globalpayments__status'),
            card: createElement('div'),
            bank: createElement('div')
        };

        cancel.type = 'button';
        cancel.addEventListener('click', () => {
            window.location.href = config.cancelUrl;
        });
        ctx.status.setAttribute('role', 'status');
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-modal', 'true');
        panel.setAttribute('aria-label', config.i18n.title);
        panel.appendChild(createElement('h2', 'kecom-globalpayments__title', config.i18n.title));
        panel.appendChild(createElement('p', 'kecom-globalpayments__amount', config.i18n.amount));
        panel.appendChild(ctx.status);
        panel.appendChild(ctx.card);
        panel.appendChild(ctx.bank);
        panel.appendChild(cancel);
        root.textContent = '';
        root.appendChild(panel);
        document.body.appendChild(root);
        root.hidden = false;

        window.GlobalPayments.configure({
            accessToken: config.accessToken,
            apiVersion: config.apiVersion,
            env: config.env
        });
        buildCardForm(ctx);
    };
}());
