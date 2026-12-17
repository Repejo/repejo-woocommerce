/**
 * The only file that knows the <repejo-payment> element's interface. Adapt
 * this file when the element changes; checkout.js talks to it through
 * window.RepejoElement.
 */
(function () {
	'use strict';

	var TAG = 'repejo-payment';
	var LOAD_TIMEOUT_MS = 15000;

	/** The element inside root: #repejo-home, or a gateway's slot on the order-pay page. */
	function find(root) {
		return root ? root.querySelector(TAG) : null;
	}

	function all() {
		return Array.prototype.slice.call(document.querySelectorAll(TAG));
	}

	function whenDefined(el) {
		if (!window.customElements || !el) {
			return Promise.reject({ reason: 'not_loaded' });
		}
		return Promise.race([
			window.customElements.whenDefined(TAG),
			new Promise(function (_resolve, reject) {
				setTimeout(function () {
					reject({ reason: 'not_loaded' });
				}, LOAD_TIMEOUT_MS);
			}),
		]).then(function () {
			return settled(el);
		});
	}

	// After setMethod the element picks its method in a follow-up render, so
	// validate and pay wait until no render is pending.
	function settled(el) {
		return el.updateComplete.then(function (done) {
			return done ? el : settled(el);
		});
	}

	/** method: "card", "swish" or "invoice"; the element shows only that method. */
	function setMethod(el, method) {
		if (el && method && el.getAttribute('method') !== method) el.setAttribute('method', method);
	}

	function setAmount(el, amount, currency) {
		if (!el) return;
		if (amount && el.getAttribute('amount') !== amount) el.setAttribute('amount', amount);
		if (currency && el.getAttribute('currency') !== currency) el.setAttribute('currency', currency);
	}

	/**
	 * details: null for a private buyer, else { company_name,
	 * organisation_number, invoice_email, invoice_reference, invoice_address:
	 * { street, zip, city, country } }.
	 */
	function setCompany(el, details) {
		if (!el) return;
		if (details) {
			el.setAttribute('company', '');
			el.invoiceDetails = {
				reference: details.invoice_reference,
				email: details.invoice_email,
				address: {
					street: details.invoice_address.street,
					zip: details.invoice_address.zip,
					city: details.invoice_address.city,
				},
			};
		} else {
			el.removeAttribute('company');
			el.invoiceDetails = null;
		}
	}

	/** Resolves { ok: boolean, reason?: string, message?: string }. */
	function validate(el) {
		return whenDefined(el).then(function (el) {
			return el.validate();
		});
	}

	/**
	 * session: { sessionToken, shortCode, returnUrl }. Resolves { status,
	 * paymentMethod }; rejects { reason, message }.
	 */
	function pay(el, session) {
		return whenDefined(el).then(function (el) {
			return el.pay({
				sessionToken: session.sessionToken,
				shortCode: session.shortCode,
				returnUrl: session.returnUrl,
			});
		});
	}

	function isPaid(result) {
		return !!result && ['succeeded', 'processing', 'awaiting_payment'].indexOf(result.status) !== -1;
	}

	/** fn: () => Promise<{ sessionToken, shortCode, returnUrl }>. */
	function onBeforeWalletPay(el, fn) {
		whenDefined(el).then(function (el) {
			el.onBeforeWalletPay = function () {
				return fn().then(function (session) {
					return { sessionToken: session.sessionToken, returnUrl: session.returnUrl };
				});
			};
		}, function () {});
	}

	function on(name, handler) {
		document.addEventListener('repejo:' + name, function (event) {
			handler(event.detail || {}, event);
		});
	}

	window.RepejoElement = {
		find: find,
		all: all,
		setMethod: setMethod,
		setAmount: setAmount,
		setCompany: setCompany,
		validate: validate,
		pay: pay,
		isPaid: isPaid,
		onBeforeWalletPay: onBeforeWalletPay,
		on: on,
	};
})();
