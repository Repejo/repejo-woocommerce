/**
 * The order-pay page: each Repejo gateway shows its own <repejo-payment>, and
 * "Betala för order" starts a payment session for the order and pays it.
 */
(function ($) {
	'use strict';

	var params = window.repejoWc;
	var R = window.RepejoElement;
	if (!params || !R || !$) return;

	var GATEWAYS = params.gateways;
	var PAY_HASH = '#repejo-pay';
	var $body = $(document.body);
	var returnUrl = null;

	function chosenGateway() {
		var id = $('input[name="payment_method"]:checked').val();
		return Object.prototype.hasOwnProperty.call(GATEWAYS, id) ? id : null;
	}

	function selected() {
		return chosenGateway() !== null;
	}

	function slotOf(id) {
		return id ? document.querySelector('.repejo-slot[data-repejo-gateway="' + id + '"]') : null;
	}

	function current() {
		return R.find(slotOf(chosenGateway()));
	}

	function escapeHtml(text) {
		return $('<div>').text(String(text)).html();
	}

	function clearHash() {
		if (window.location.hash === PAY_HASH && window.history.replaceState) {
			window.history.replaceState(null, '', window.location.pathname + window.location.search);
		}
	}

	function clearErrors() {
		$('.woocommerce-NoticeGroup-checkout, .woocommerce-error, .woocommerce-message, .is-error, .is-success, .checkout-inline-error-message').remove();
	}

	function showErrorHtml($form, html) {
		clearErrors();
		$form.prepend('<div class="woocommerce-NoticeGroup woocommerce-NoticeGroup-checkout">' + html + '</div>');
		var $notices = $('.woocommerce-NoticeGroup-checkout');
		if ($.scroll_to_notices) {
			$.scroll_to_notices($notices);
		}
		$body.trigger('checkout_error', [html]);
	}

	function showError($form, message) {
		showErrorHtml($form, '<ul class="woocommerce-error" role="alert"><li>' + escapeHtml(message) + '</li></ul>');
	}

	function unblock($form) {
		$form.removeClass('processing');
		if ($form.unblock) $form.unblock();
	}

	function block($form) {
		if (!$form.block) return;
		$form.block({ message: null, overlayCSS: { background: '#fff', opacity: 0.6 } });
	}

	// The form stays blocked while pay() runs, so it cannot be submitted twice;
	// the element is lifted over WooCommerce's overlay so the buyer can still
	// cancel Swish or type a phone number.
	function setPaying(paying) {
		var box = slotOf(chosenGateway());
		if (box) box.classList.toggle('repejo-paying', paying);
	}

	function isSilentRejection(error) {
		var reason = error && error.reason;
		return reason === 'cancelled' || reason === 'canceled' || reason === 'aborted';
	}

	function failPayment($form, error) {
		returnUrl = null;
		setPaying(false);
		clearHash();
		unblock($form);
		if (isSilentRejection(error)) return;
		showError($form, (error && error.message) || params.i18n.payFailed);
	}

	function startPay($form, session) {
		returnUrl = session.returnUrl;
		setPaying(true);
		R.pay(current(), session).then(
			function (result) {
				if (R.isPaid(result)) {
					window.location.href = session.returnUrl;
				} else {
					failPayment($form, null);
				}
			},
			function (error) {
				failPayment($form, error && error.reason === 'not_loaded' ? { message: params.i18n.notLoaded } : error);
			}
		);
	}

	R.on('completed', function () {
		if (returnUrl) window.location.href = returnUrl;
	});

	function initOrderPay() {
		if (!params.orderId) return;
		var $form = $('#order_review');
		var busy = false;

		R.all().forEach(function (el) {
			R.setCompany(el, params.company || null);
		});

		$form.on('submit', function (event) {
			if (!selected()) return true;
			event.preventDefault();
			if (busy) return false;
			busy = true;
			clearErrors();
			block($form);

			R.validate(current())
				.then(function (result) {
					if (!result || !result.ok) {
						throw { message: (result && result.message) || params.i18n.incomplete };
					}
					return $.ajax({
						type: 'POST',
						url: params.ajaxUrl,
						data: { nonce: params.nonce, order_id: params.orderId, key: params.key, payment_method: chosenGateway() },
						dataType: 'json',
					}).then(null, function (xhr) {
						throw { message: (xhr.responseJSON && xhr.responseJSON.message) || params.i18n.payFailed };
					});
				})
				.then(function (response) {
					if (response.redirect) {
						window.location.href = response.redirect;
						return;
					}
					startPay($form, response.repejo);
				})
				.then(null, function (error) {
					failPayment($form, error && error.reason === 'not_loaded' ? { message: params.i18n.notLoaded } : error);
				})
				.then(function () {
					busy = false;
				});
			return false;
		});
	}

	if (document.querySelector('#order_review')) {
		initOrderPay();
	} else {
		document.addEventListener('DOMContentLoaded', initOrderPay);
	}
})(window.jQuery);
