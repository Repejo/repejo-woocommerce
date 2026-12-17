/**
 * Classic checkout and order-pay page integration of <repejo-payment>.
 *
 * The checkout handlers are bound when this script runs, not on jQuery ready:
 * with deferred scripts (WP Rocket) WooCommerce may already have fired its
 * first update_checkout by then.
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

	// The checkout has one element, in #repejo-home, whose method follows the
	// chosen gateway; the order-pay page has one per gateway, in its slot.
	function current() {
		if (params.mode === 'order_pay') return R.find(slotOf(chosenGateway()));
		return R.find(document.getElementById('repejo-home'));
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
	// cancel Swish, type a phone number or choose another method.
	function elementBox() {
		var home = document.getElementById('repejo-home');
		return home || slotOf(chosenGateway());
	}

	function setPaying(paying) {
		var box = elementBox();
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

	function fieldValue(id) {
		return $.trim($('#' + id).val() || '');
	}

	function companyDetails() {
		if (!$('#repejo_is_company').is(':checked')) return null;
		return {
			company_name: fieldValue('billing_company'),
			organisation_number: fieldValue('repejo_organisation_number'),
			invoice_email: fieldValue('billing_email'),
			invoice_reference: $.trim(fieldValue('billing_first_name') + ' ' + fieldValue('billing_last_name')),
			invoice_address: {
				street: $.trim(fieldValue('billing_address_1') + ' ' + fieldValue('billing_address_2')),
				zip: fieldValue('billing_postcode'),
				city: fieldValue('billing_city'),
				country: fieldValue('billing_country'),
			},
		};
	}

	var TABBABLE = 'a[href], button, input, select, textarea, iframe, [tabindex]';

	function isTabbable(el) {
		if (el.disabled || el.tabIndex < 0 || el.closest('[inert]')) return false;
		if (el.type === 'hidden') return false;
		if (el.type === 'radio' && !el.checked && el.name) {
			var group = (el.form || document).querySelectorAll('input[type="radio"][name="' + el.name + '"]');
			for (var i = 0; i < group.length; i++) if (group[i].checked) return false;
		}
		var rect = el.getBoundingClientRect();
		// A collapsed Stripe iframe (no wallet, card not chosen) holds no stop.
		if (el.tagName === 'IFRAME' && (rect.width < 20 || rect.height < 20)) return false;
		return el.getClientRects().length > 0 && window.getComputedStyle(el).visibility !== 'hidden';
	}

	// Tab stops in composed order: open shadow roots and the light-DOM
	// children slotted into them (the Stripe iframes) included.
	function composedTabbables(root, out) {
		var children = root.shadowRoot ? root.shadowRoot.children : root.children;
		for (var i = 0; i < children.length; i++) {
			var child = children[i];
			if (child.tagName === 'SLOT') {
				child.assignedElements({ flatten: true }).forEach(function (assigned) {
					if (assigned.matches(TABBABLE) && isTabbable(assigned)) out.push(assigned);
					composedTabbables(assigned, out);
				});
				continue;
			}
			if (child.matches(TABBABLE) && isTabbable(child)) out.push(child);
			composedTabbables(child, out);
		}
		return out;
	}

	function documentTabbables() {
		return Array.prototype.filter.call(document.querySelectorAll(TABBABLE), function (el) {
			return !el.classList.contains('repejo-focus-guard') && !el.closest('#repejo-home') && isTabbable(el);
		});
	}

	function tabbableNextTo(anchor, after) {
		var list = documentTabbables();
		var found = null;
		for (var i = 0; i < list.length; i++) {
			var following = anchor.compareDocumentPosition(list[i]) & Node.DOCUMENT_POSITION_FOLLOWING;
			if (after && following) return list[i];
			if (!after && !following) found = list[i];
		}
		return found;
	}

	function focusInside(el, last) {
		var stops = composedTabbables(el, []);
		var target = last ? stops[stops.length - 1] : stops[0];
		if (target) target.focus();
		return !!target;
	}

	// The element sits after #payment in the DOM but is shown in
	// the chosen gateway's slot. Guards make Tab follow the screen: the slot's guard jumps
	// into the element, the element's guards jump back to the slot's
	// neighbours, and coming from elsewhere they skip the element.
	function bindFocusGuards() {
		// Focus leaving a cross-origin iframe has no relatedTarget.
		var lastFocus = null;
		document.addEventListener('focusin', function (event) {
			var guard = event.target;
			var previous = lastFocus;
			lastFocus = guard;
			if (!guard.classList || !guard.classList.contains('repejo-focus-guard')) return;
			var home = document.getElementById('repejo-home');
			var element = current();
			var slot = slotOf(chosenGateway());
			var slotGuard = slot && slot.querySelector('.repejo-focus-guard');
			var from = event.relatedTarget || previous;
			var fromElement = !!(from && home && home.contains(from));
			var name = guard.getAttribute('data-repejo-guard');
			var target = null;

			if (name === 'slot') {
				var backwards = !!(from && slotGuard && slotGuard.compareDocumentPosition(from) & Node.DOCUMENT_POSITION_FOLLOWING && !fromElement);
				if (element && focusInside(element, backwards)) return;
				target = tabbableNextTo(guard, !backwards);
			} else if (name === 'start') {
				target = fromElement && slotGuard ? tabbableNextTo(slotGuard, false) : tabbableNextTo(home, true);
			} else if (name === 'end') {
				target = fromElement && slotGuard ? tabbableNextTo(slotGuard, true) : tabbableNextTo(home, false);
			}
			if (target) target.focus();
		});
	}

	function initCheckout() {
		var $form = $('form.checkout');
		var validated = false;
		var frame = null;

		function place() {
			frame = null;
			var home = document.getElementById('repejo-home');
			var review = document.getElementById('order_review');
			var gateway = chosenGateway();
			var slot = slotOf(gateway);
			if (!home || !review) return;

			if (window.getComputedStyle(review).position === 'static') {
				review.style.position = 'relative';
			}

			if (!slot || !selected() || slot.offsetParent === null) {
				home.inert = true;
				home.classList.add('repejo-home--hidden');
				home.style.left = '';
				home.style.top = '';
				home.style.width = '';
				return;
			}

			var base = review.getBoundingClientRect();
			var rect = slot.getBoundingClientRect();
			home.inert = false;
			home.classList.remove('repejo-home--hidden');
			home.style.left = rect.left - base.left - review.clientLeft + 'px';
			home.style.top = rect.top - base.top - review.clientTop + 'px';
			home.style.width = rect.width + 'px';

			var height = home.offsetHeight + 'px';
			if (slot.style.height !== height) slot.style.height = height;

			var box = slot.closest('.payment_box');
			if (box) {
				var empty = home.offsetHeight === 0 && Array.prototype.every.call(box.children, function (child) {
					return child === slot || child.offsetHeight === 0;
				});
				box.classList.toggle('repejo-box-empty', empty);
			}
		}

		function syncMethod() {
			var gateway = chosenGateway();
			if (gateway && params.mode !== 'order_pay') R.setMethod(current(), GATEWAYS[gateway]);
		}

		function schedule() {
			if (frame === null) frame = window.requestAnimationFrame(place);
		}

		function syncAmount() {
			var carrier = document.getElementById('repejo-amount');
			if (carrier) R.setAmount(current(), carrier.getAttribute('data-amount'), carrier.getAttribute('data-currency'));
		}

		// Company fields are optional to WooCommerce, which labels them so,
		// but required once the company box is ticked.
		function markCompanyFieldsRequired(required) {
			$form.find('.repejo-company-field').each(function () {
				var $label = $(this).find('label').first();
				$label.find('.optional').toggle(!required);
				$label.find('abbr.repejo-required').remove();
				if (required) $label.append('<abbr class="required repejo-required" title="' + escapeHtml(params.i18n.required) + '">*</abbr>');
				$(this).find(':input').attr('aria-required', required ? 'true' : null);
			});
		}

		function syncCompany() {
			var details = companyDetails();
			markCompanyFieldsRequired(!!details);
			$form.toggleClass('repejo-is-company', !!details);
			R.setCompany(current(), details);
			schedule();
		}

		$body.on('updated_checkout', function () {
			syncAmount();
			syncCompany();
			schedule();
		});
		$body.on('payment_method_selected init_checkout update_checkout', schedule);
		$body.on('change', 'input[name="payment_method"]', function () {
			syncMethod();
			schedule();
			window.setTimeout(schedule, 400);
		});
		$body.on('change input', '#repejo_is_company, .woocommerce-billing-fields :input', syncCompany);
		$(window).on('resize', schedule);

		if (window.ResizeObserver) {
			var observer = new window.ResizeObserver(schedule);
			['repejo-home', 'order_review'].forEach(function (id) {
				var el = document.getElementById(id);
				if (el) observer.observe(el);
			});
		}

		// WooCommerce shows a notice's data-id field error inline only for
		// classic notices (li[data-id]), not for a block theme's banners.
		$body.on('checkout_error', function () {
			$('.woocommerce-NoticeGroup-checkout [data-id]').each(function () {
				var id = this.getAttribute('data-id');
				var $field = $('#' + id);
				var $row = $field.closest('.form-row');
				if ($field.length !== 1 || !$row.length || $row.find('.checkout-inline-error-message').length) return;
				var message = document.createElement('p');
				message.id = id + '_description';
				message.className = 'checkout-inline-error-message';
				message.textContent = $.trim($(this).text());
				$row.append(message).removeClass('woocommerce-validated').addClass('woocommerce-invalid');
				$field.attr({ 'aria-describedby': message.id, 'aria-invalid': 'true' });
			});
		});

		function placeOrder() {
			if (validated) {
				validated = false;
				return true;
			}
			syncMethod();
			clearErrors();
			R.validate(current()).then(
				function (result) {
					if (result && result.ok) {
						validated = true;
						$form.trigger('submit');
					} else {
						showError($form, (result && result.message) || params.i18n.incomplete);
					}
				},
				function () {
					showError($form, params.i18n.notLoaded);
				}
			);
			return false;
		}

		Object.keys(GATEWAYS).forEach(function (id) {
			$form.on('checkout_place_order_' + id, placeOrder);
		});

		$form.on('checkout_place_order_success', function (_event, result) {
			if (!result || !result.repejo) return true;
			startPay($form, result.repejo);
			return true;
		});

		R.onBeforeWalletPay(current(), function () {
			return new Promise(function (resolve, reject) {
				clearErrors();
				$form.addClass('processing');
				block($form);
				$.ajax({
					type: 'POST',
					url: window.wc_checkout_params.checkout_url,
					data: $form.serialize(),
					dataType: 'json',
				})
					.done(function (result) {
						if (result && result.result === 'success' && result.repejo) {
							returnUrl = result.repejo.returnUrl;
							resolve(result.repejo);
							return;
						}
						if (result && result.result === 'success' && result.redirect) {
							window.location.href = result.redirect;
							reject({ reason: 'already_paid' });
							return;
						}
						unblock($form);
						if (result && result.messages) {
							showErrorHtml($form, result.messages);
						} else {
							showError($form, params.i18n.payFailed);
						}
						reject({ reason: 'checkout_invalid' });
					})
					.fail(function () {
						unblock($form);
						showError($form, params.i18n.payFailed);
						reject({ reason: 'checkout_failed' });
					});
			});
		});

		R.on('failed', function (detail) {
			if (returnUrl) failPayment($form, detail);
		});

		bindFocusGuards();
		syncAmount();
		syncCompany();
		schedule();
	}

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

	function init() {
		if (params.mode === 'order_pay') {
			initOrderPay();
		} else {
			initCheckout();
		}
	}

	if (document.querySelector('form.checkout, #order_review')) {
		init();
	} else {
		document.addEventListener('DOMContentLoaded', init);
	}
})(window.jQuery);
