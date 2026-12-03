/**
 * JavaScript Frontend para Sale Restriction Pro
 * Apertura/cierre de modal y envío AJAX del formulario de contacto.
 */

jQuery(document).ready(function ($) {
	// 1. Abrir Modal
	$(document).on('click', '#srp_btn_open_modal', function (e) {
		e.preventDefault();
		$('#srp_contact_modal').fadeIn(200);
		$('#srp_input_name').focus();
	});

	// 2. Cerrar Modal (botón cerrar, botón cancelar o clic fuera)
	$(document).on('click', '#srp_btn_close_modal, #srp_btn_cancel_modal', function (e) {
		e.preventDefault();
		$('#srp_contact_modal').fadeOut(200);
	});

	$(document).on('click', '.srp-modal-backdrop', function (e) {
		if ($(e.target).hasClass('srp-modal-backdrop')) {
			$('#srp_contact_modal').fadeOut(200);
		}
	});

	// Cerrar con tecla Escape
	$(document).on('keydown', function (e) {
		if (e.key === 'Escape' && $('#srp_contact_modal').is(':visible')) {
			$('#srp_contact_modal').fadeOut(200);
		}
	});

	// 3. Envío del Formulario vía AJAX
	$(document).on('submit', '#srp_contact_form', function (e) {
		e.preventDefault();

		var $form = $(this);
		var $submitBtn = $('#srp_btn_submit_contact');
		var $alert = $form.find('.srp-form-alert');

		var originalBtnText = $submitBtn.text();
		var sendingText = (typeof srp_vars !== 'undefined' && srp_vars.sending_text) ? srp_vars.sending_text : 'Enviando...';
		var ajaxUrl = (typeof srp_vars !== 'undefined' && srp_vars.ajax_url) ? srp_vars.ajax_url : '/wp-admin/admin-ajax.php';

		$submitBtn.prop('disabled', true).text(sendingText);
		$alert.hide().removeClass('srp-alert-success srp-alert-error').empty();

		$.ajax({
			url: ajaxUrl,
			type: 'POST',
			data: $form.serialize(),
			dataType: 'json',
			success: function (response) {
				if (response && response.success) {
					$alert.addClass('srp-alert-success').text(response.data.message || 'Mensaje enviado con éxito.').fadeIn(200);
					$form[0].reset();
					setTimeout(function () {
						$('#srp_contact_modal').fadeOut(300);
					}, 2500);
				} else {
					var errMsg = (response && response.data && response.data.message) ? response.data.message : 'Error al enviar el formulario.';
					$alert.addClass('srp-alert-error').text(errMsg).fadeIn(200);
				}
			},
			error: function () {
				$alert.addClass('srp-alert-error').text('Ocurrió un error de conexión al enviar el formulario. Inténtalo de nuevo.').fadeIn(200);
			},
			complete: function () {
				$submitBtn.prop('disabled', false).text(originalBtnText);
			}
		});
	});
});
