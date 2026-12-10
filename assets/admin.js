jQuery(function ($) {
	// Media picker (settings page)
	$(document).on('click', '.sb-media', function (e) {
		e.preventDefault();
		var t = $($(this).data('target'));
		var f = wp.media({ multiple: false, library: { type: 'image' } });
		f.on('select', function () {
			t.val(f.state().get('selection').first().toJSON().url);
		});
		f.open();
	});

	var $box = $('#sb-box');
	if (!$box.length) return;

	var idx = $box.find('.sb-row').length;
	var num = function (v) { v = parseFloat(v); return isNaN(v) ? 0 : v; };
	var r2 = function (v) { return Math.round(v * 100) / 100; };

	function calc() {
		var sub = 0, tax = 0;
		$box.find('.sb-row').each(function () {
			var r = $(this);
			var a = num(r.find('.q').val()) * num(r.find('.r').val());
			r.find('.a').text(a.toFixed(2));
			sub += a;
			tax += a * num(r.find('.t').val()) / 100;
		});
		var d = Math.min(num($('#sb-discount').val()), sub);
		if (sub > 0) tax *= (sub - d) / sub;
		tax = r2(tax);
		var cgst = r2(tax / 2), sgst = r2(tax - cgst);
		$('#sb-sub').text(r2(sub).toFixed(2));
		$('#sb-cgst').text(cgst.toFixed(2));
		$('#sb-sgst').text(sgst.toFixed(2));
		$('#sb-total').text(r2(sub - d + tax).toFixed(2));
	}

	// Only offer items that match the invoice type (Product / Service)
	function filt() {
		var t = String($('#sb-type').val()).toLowerCase();
		$box.find('.sb-pick option[data-type]').each(function () {
			var ok = $(this).data('type') === t || $(this).is(':selected');
			$(this).prop('hidden', !ok).prop('disabled', !ok);
		});
	}
	$('#sb-type').on('change', filt);

	// Customer -> fill addresses and place of supply
	$('#sb-customer').on('change', function () {
		var o = $(this).find(':selected');
		if (!o.val()) return;
		$('#sb-billing').val(o.data('billing') || '');
		$('#sb-shipping').val(o.data('shipping') || '');
		if (o.data('state')) $('#sb-pos').val(o.data('state'));
	});

	// Item pick -> fill the row
	$box.on('change', '.sb-pick', function () {
		var o = $(this).find(':selected'), r = $(this).closest('tr');
		if (!o.val()) return;
		r.find('.n').val(o.data('name'));
		r.find('.d').val(o.data('desc') || '');
		r.find('.r').val(o.data('rate') || 0);
		var v = o.data('tax');
		if (v !== '' && v !== undefined) {
			var t = r.find('.t');
			var has = t.find('option').filter(function () { return parseFloat(this.value) === parseFloat(v); }).length;
			if (!has) t.append(new Option(v + '%', v));
			t.val(String(v));
		}
		if (!num(r.find('.q').val())) r.find('.q').val(1);
		calc();
	});

	$('#sb-add').on('click', function () {
		$('#sb-rows').append($('#sb-tpl').html().replace(/__i__/g, idx++));
		filt();
		calc();
	});

	$box.on('click', '.sb-del', function (e) {
		e.preventDefault();
		var tr = $(this).closest('tr');
		if ($box.find('.sb-row').length > 1) {
			tr.remove();
		} else {
			tr.find('input,textarea').val('');
			tr.find('.sb-pick').val('');
		}
		calc();
	});

	$box.on('input change', '.q,.r,.t,#sb-discount', calc);
	filt();
	calc();
});
