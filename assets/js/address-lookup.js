/**
 * "Hämta adress" on the classic checkout. The server answers with masked
 * values only; the real address reaches the order server-side.
 */
(function ($) {
	'use strict';

	var params = window.repejoWcAddress;
	if (!params || !$) return;

	var FIELD = '#repejo_personal_identity_number';
	var ADDRESS_ROWS = ['billing_first_name', 'billing_last_name', 'billing_country', 'billing_address_1', 'billing_address_2', 'billing_postcode', 'billing_city']
		.map(function (id) {
			return '#' + id + '_field';
		})
		.join(', ');

	function $box() {
		return $('.repejo-address-box');
	}

	function status(text) {
		$('.repejo-address-status').text(text || '');
	}

	function showFetched(address) {
		var lines = [address.first_name + ' ' + address.last_name, address.street, address.postal_code + ' ' + address.city];
		var $lines = $box().find('.repejo-address-lines').empty();
		lines.forEach(function (line, index) {
			if (index > 0) $lines.append(document.createElement('br'));
			$lines.append(document.createTextNode(line));
		});
		$box().prop('hidden', false);
		$(ADDRESS_ROWS).hide();
		var $country = $('#billing_country');
		if ($country.length && $country.val() !== 'SE') $country.val('SE').trigger('change');
	}

	function showFields() {
		$box().prop('hidden', true);
		$(ADDRESS_ROWS).show();
	}

	function forget() {
		if ($box().prop('hidden')) return;
		showFields();
		$.post(params.clearUrl, { nonce: params.clearNonce });
	}

	function fetchAddress() {
		var typed = $.trim($(FIELD).val() || '');
		if (!typed) {
			status(params.i18n.empty);
			return;
		}

		var $button = $('.repejo-address-fetch').prop('disabled', true);
		status(params.i18n.fetching);
		showFields();

		$.ajax({
			type: 'POST',
			url: params.lookupUrl,
			data: { nonce: params.lookupNonce, personal_identity_number: typed },
			dataType: 'json',
		})
			.done(function (response) {
				status('');
				showFetched(response.address);
			})
			.fail(function (xhr) {
				status((xhr.responseJSON && xhr.responseJSON.message) || params.i18n.failed);
			})
			.always(function () {
				$button.prop('disabled', false);
			});
	}

	function syncCompany() {
		var company = $('#repejo_is_company').is(':checked');
		$('#repejo_personal_identity_number_field').toggle(!company);
		if (company) {
			status('');
			forget();
		}
	}

	var $body = $(document.body);
	$body.on('click', '.repejo-address-fetch', function (event) {
		event.preventDefault();
		fetchAddress();
	});
	$body.on('click', '.repejo-address-change', function (event) {
		event.preventDefault();
		forget();
	});
	$body.on('input', FIELD, function () {
		status('');
		forget();
	});
	$body.on('keydown', FIELD, function (event) {
		if (event.key !== 'Enter') return;
		event.preventDefault();
		fetchAddress();
	});
	$body.on('change', '#repejo_is_company', syncCompany);
	syncCompany();
})(window.jQuery);
