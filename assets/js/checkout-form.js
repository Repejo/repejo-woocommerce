/**
 * Repejo's checkout page: answers <repejo-checkout-form>'s hooks with the
 * shop. The buyer's details go into WooCommerce's hidden checkout form, which
 * this script posts by AJAX; the order's payment session comes back from the
 * gateway's process_payment and the element pays it in place.
 */
(function ($) {
	'use strict';

	var params = window.repejoWcCheckoutForm;
	if (!params || !$) return;

	var TAG = 'repejo-checkout-form';
	var FIELDS = params.fields;

	var ELEMENT_KEY_OF_FIELD = {
		billing_first_name: 'first_name',
		billing_last_name: 'last_name',
		billing_email: 'email',
		billing_phone: 'phone',
		billing_address_1: 'street',
		billing_address_2: 'street',
		billing_postcode: 'postal_code',
		billing_city: 'city',
		billing_company: 'company_name',
	};
	ELEMENT_KEY_OF_FIELD[FIELDS.organisationNumber] = 'organisation_number';

	var $body = $(document.body);
	var returnUrl = null;
	var extrasQueue = Promise.resolve();
	var latestExtras = null;
	var chosenExtras = null;

	function post(url, data) {
		return new Promise(function (resolve, reject) {
			$.ajax({ type: 'POST', url: url, data: data, dataType: 'json' }).then(
				function (body) {
					resolve(body);
				},
				function (xhr) {
					reject(xhr.responseJSON || {});
				}
			);
		});
	}

	function $form() {
		return $('form.checkout');
	}

	function setField(name, value) {
		$form().find('[name="' + name + '"]').val(value);
	}

	function setHidden(name, value) {
		var $field = $form().find('input[type="hidden"][name="' + name + '"]');
		if ($field.length === 0) {
			$field = $('<input type="hidden">').attr('name', name).appendTo($form());
		}
		$field.val(value);
	}

	/**
	 * WooCommerce's notices as element errors: a notice that names a field
	 * the element shows goes to that field, any other to one message.
	 */
	function errorsFromNotices(html) {
		var errors = {};
		var general = [];
		var doc = new DOMParser().parseFromString('<div>' + (html || '') + '</div>', 'text/html');
		var notices = doc.querySelectorAll('[data-id], .woocommerce-error > li, .wc-block-components-notice-banner__content');
		var seen = [];
		Array.prototype.forEach.call(notices, function (notice) {
			if (seen.some(function (outer) { return outer.contains(notice); })) return;
			seen.push(notice);
			if (notice.querySelector('a.wc-backward')) {
				general.push(params.i18n.cartEmpty);
				return;
			}
			var text = $.trim(notice.textContent || '');
			if (!text) return;
			var key = ELEMENT_KEY_OF_FIELD[notice.getAttribute('data-id') || ''];
			if (key && !errors[key]) {
				errors[key] = text;
			} else {
				general.push(text);
			}
		});
		if (general.length || Object.keys(errors).length === 0) {
			errors.order = general.length ? general.join(' ') : params.i18n.orderFailed;
		}
		return errors;
	}

	function fillForm(details) {
		var company = details.company;
		setField('billing_first_name', details.first_name || '');
		setField('billing_last_name', details.last_name || '');
		setField('billing_address_1', details.street || '');
		setField('billing_address_2', '');
		setField('billing_postcode', details.postal_code || '');
		setField('billing_city', details.city || '');
		setField('billing_email', details.email || '');
		setField('billing_phone', details.phone || '');
		setField(FIELDS.addressFetched, details.addressFetched ? '1' : '0');
		$form().find('[name="' + FIELDS.company + '"]').prop('checked', !!company);
		setField('billing_company', company ? company.name : '');
		setField(FIELDS.organisationNumber, company ? company.organisation_number : '');
		setField(FIELDS.paymentMethod, details.paymentMethod || '');

		if (params.extras) {
			setHidden(FIELDS.cover, chosenExtras && chosenExtras.coverTransactionCost ? '1' : '0');
			setHidden(FIELDS.gift, chosenExtras && chosenExtras.extraGift !== null ? String(chosenExtras.extraGift) : '');
		}

		var gateway = params.gatewayOfMethod[details.paymentMethod];
		if (!gateway) return false;
		$form().find('input[name="payment_method"]').prop('checked', false);
		setHidden('payment_method', gateway);
		return true;
	}

	function placeOrder(el, details) {
		if (!fillForm(details)) {
			el.showErrors({ order: params.i18n.methodUnavailable });
			return Promise.reject(new Error('method unavailable'));
		}

		return post(window.wc_checkout_params.checkout_url, $form().serialize()).then(
			function (result) {
				if (result && result.result === 'success' && result.repejo) {
					returnUrl = result.repejo.returnUrl;
					return result.repejo;
				}
				if (result && result.result === 'success' && result.redirect) {
					window.location.href = result.redirect;
					return new Promise(function () {});
				}
				if (result && result.reload) {
					window.location.reload();
					return new Promise(function () {});
				}
				if (result && result.refresh) $body.trigger('update_checkout');
				el.showErrors(errorsFromNotices(result && result.messages));
				throw new Error('order refused');
			},
			function () {
				el.showErrors({ order: params.i18n.orderFailed });
				throw new Error('order failed');
			}
		);
	}

	function addressLookup(pnr) {
		return post(params.address.lookupUrl, { nonce: params.address.lookupNonce, personal_identity_number: pnr }).then(
			function (body) {
				return { address: body.address };
			},
			function (body) {
				return { error: body.error || 'lookup_failed', message: body.message || params.address.failed };
			}
		);
	}

	function clearAddress() {
		return post(params.address.clearUrl, { nonce: params.address.clearNonce }).then(
			function () {},
			function () {}
		);
	}

	function postExtras(input) {
		return post(params.extras.url, {
			nonce: params.extras.nonce,
			cover_transaction_cost: input.coverTransactionCost ? '1' : '0',
			extra_gift: input.extraGift === null ? '' : String(input.extraGift),
			payment_method: input.paymentMethod || '',
			payer_type: input.company ? 'company' : 'private',
		});
	}

	/**
	 * One repejo_extras call at a time, in the order the element made them.
	 * A call that a newer one replaced before its turn is not sent, and every
	 * caller gets the newest call's answer.
	 */
	function updateExtras(input) {
		chosenExtras = input;
		var sent = extrasQueue.then(function () {
			return latestExtras === answer ? postExtras(input) : null;
		});
		var answer = sent.then(
			function (body) {
				if (latestExtras !== answer) return latestExtras;
				$body.trigger('update_checkout');
				return { amount: body.amount, transactionCost: body.transaction_cost };
			},
			function (error) {
				if (latestExtras !== answer) return latestExtras;
				throw error;
			}
		);
		latestExtras = answer;
		extrasQueue = sent.then(
			function () {},
			function () {}
		);
		return answer;
	}

	function wire(el) {
		if (params.address) {
			el.addressLookup = addressLookup;
			el.clearAddress = clearAddress;
		}
		if (params.extras) el.updateExtras = updateExtras;
		el.placeOrder = function (details) {
			return placeOrder(el, details);
		};

		$body.on('updated_checkout', function () {
			var carrier = document.getElementById('repejo-amount');
			var amount = carrier && carrier.getAttribute('data-amount');
			if (amount && el.amount !== amount) el.amount = amount;
		});
		$body.on('checkout_error', function (_event, html) {
			el.showErrors(errorsFromNotices(html));
		});
		document.addEventListener('repejo:completed', function () {
			if (returnUrl) window.location.href = returnUrl;
		});
		document.addEventListener('repejo:failed', function () {
			returnUrl = null;
		});
	}

	var el = document.querySelector(TAG);
	if (!el || !window.customElements) return;
	window.customElements.whenDefined(TAG).then(function () {
		wire(el);
	});
})(window.jQuery);
