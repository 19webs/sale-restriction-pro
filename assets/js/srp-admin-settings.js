/**
 * Sale Restriction Pro - Admin Settings Table UI Logic
 */
jQuery(function ($) {
    'use strict';

    var $tbody = $('#srp_limits_tbody');
    var $addBtn = $('#srp_add_limit_row_btn');

    function initSelect2(element) {
        if ($.fn.select2) {
            $(element).filter(':not(.select2-hidden-accessible)').select2({
                placeholder: (window.srpSettingsData && window.srpSettingsData.i18n_select) || 'Selecciona un país...',
                allowClear: true,
                width: '100%'
            });
        }
    }

    // Inicializar select2 en las filas ya existentes
    $tbody.find('.srp-country-select').each(function () {
        initSelect2(this);
    });

    // Añadir nueva fila
    $addBtn.on('click', function (e) {
        e.preventDefault();

        var countries = (window.srpSettingsData && window.srpSettingsData.countries) || {};
        var optionsHtml = '<option value="">-- ' + ((window.srpSettingsData && window.srpSettingsData.i18n_select) || 'Selecciona un país...') + ' --</option>';

        $.each(countries, function (code, name) {
            optionsHtml += '<option value="' + code + '">' + name + ' (' + code + ')</option>';
        });

        var newRowHtml =
            '<tr class="srp-limit-row">' +
                '<td>' +
                    '<select name="srp_limit_country[]" class="wc-enhanced-select srp-country-select" style="width: 100%;">' +
                        optionsHtml +
                    '</select>' +
                '</td>' +
                '<td>' +
                    '<input type="number" step="0.01" min="0" name="srp_limit_max_weight[]" placeholder="Ilimitado" style="width: 100%;" />' +
                '</td>' +
                '<td>' +
                    '<input type="number" step="0.01" min="0" name="srp_limit_max_volume[]" placeholder="Ilimitado" style="width: 100%;" />' +
                '</td>' +
                '<td style="text-align: center;">' +
                    '<button type="button" class="button button-secondary srp-remove-row-btn" title="Eliminar regla">&times;</button>' +
                '</td>' +
            '</tr>';

        var $newRow = $(newRowHtml);
        $tbody.append($newRow);

        initSelect2($newRow.find('.srp-country-select'));
    });

    // Eliminar fila
    $tbody.on('click', '.srp-remove-row-btn', function (e) {
        e.preventDefault();
        var confirmMsg = (window.srpSettingsData && window.srpSettingsData.i18n_confirm) || '¿Estás seguro de que deseas eliminar este límite de país?';
        if (confirm(confirmMsg)) {
            $(this).closest('tr').fadeOut(200, function () {
                $(this).remove();
            });
        }
    });

    // Buscador AJAX de productos por Nombre, SKU o ID (Select2)
    function initProductAjaxSearch() {
        var selectFn = $.fn.selectWoo || $.fn.select2;
        if (!selectFn) {
            return;
        }

        $('.srp-product-ajax-search').each(function () {
            var $el = $(this);
            if ($el.hasClass('select2-hidden-accessible')) {
                return;
            }

            var initOpts = {
                placeholder: $el.data('placeholder') || 'Buscar por nombre, SKU o ID...',
                allowClear: true,
                minimumInputLength: 0,
                width: '100%',
                language: {
                    searching: function () {
                        return (window.srpSettingsData && window.srpSettingsData.i18n_searching) || 'Buscando por nombre, SKU o ID...';
                    },
                    noResults: function () {
                        return (window.srpSettingsData && window.srpSettingsData.i18n_no_results) || 'No se encontraron productos';
                    }
                },
                ajax: {
                    url: (window.srpSettingsData && window.srpSettingsData.ajax_url) || window.ajaxurl || '/wp-admin/admin-ajax.php',
                    dataType: 'json',
                    delay: 250,
                    data: function (params) {
                        return {
                            action: 'srp_search_products',
                            security: (window.srpSettingsData && window.srpSettingsData.search_nonce) || '',
                            q: params.term || ''
                        };
                    },
                    processResults: function (data) {
                        return {
                            results: (data && data.results) ? data.results : []
                        };
                    },
                    cache: true
                }
            };

            if ($.fn.selectWoo) {
                $el.selectWoo(initOpts);
            } else {
                $el.select2(initOpts);
            }
        });
    }

    initProductAjaxSearch();

    // Comprobación manual de actualización vía AJAX en cabecera
    $(document).on('click', '#srp_force_update_check_btn', function (e) {
        e.preventDefault();
        var $btn = $(this);
        if ($btn.hasClass('disabled')) {
            return;
        }
        var $statusText = $('#srp_updater_widget_status');
        var $actionContainer = $('#srp_updater_widget_action');
        var checkingTxt = (window.srpSettingsData && window.srpSettingsData.i18n_checking_update) || 'Comprobando...';
        var checkAgainTxt = (window.srpSettingsData && window.srpSettingsData.i18n_check_again) || 'Comprobar versión';
        var updateNowTxt = (window.srpSettingsData && window.srpSettingsData.i18n_update_now) || 'Actualizar ahora';

        $btn.addClass('disabled').text(checkingTxt);

        $.ajax({
            url: (window.srpSettingsData && window.srpSettingsData.ajax_url) || window.ajaxurl || '/wp-admin/admin-ajax.php',
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'srp_force_update_check',
                security: (window.srpSettingsData && window.srpSettingsData.updater_nonce) || ''
            },
            success: function (response) {
                if (response && response.success && response.data) {
                    var data = response.data;
                    if (data.has_update) {
                        $statusText.html(
                            '<span style="display:block; font-weight:700; color:#c2410c;">¡Nueva versión disponible!</span>' +
                            'Última versión: <strong>v' + data.new_version + '</strong>'
                        );
                        $actionContainer.html(
                            '<a href="' + data.update_url + '" class="button button-primary" style="background:#ea580c; border-color:#c2410c; color:#fff; font-weight:700;">' +
                                updateNowTxt +
                            '</a>'
                        );
                    } else {
                        $statusText.html(
                            '<span style="color:#116329; font-weight:600; display:inline-flex; align-items:center; gap:5px;">' +
                                '<span style="width:7px; height:7px; background:#16a34a; border-radius:50%; display:inline-block;"></span>' +
                                'Plugin actualizado (v' + data.current_version + ')' +
                            '</span>'
                        );
                        $btn.removeClass('disabled').text(checkAgainTxt);
                        alert('Tu plugin Sale Restriction Pro ya está actualizado a la última versión disponible (v' + data.current_version + ').');
                    }
                } else {
                    var errMsg = (response && response.data && response.data.message) ? response.data.message : 'No se pudo comprobar en GitHub.';
                    $statusText.html('<span style="color:#b45309; font-weight:600;">' + errMsg + '</span>');
                    $btn.removeClass('disabled').text(checkAgainTxt);
                }
            },
            error: function () {
                $btn.removeClass('disabled').text(checkAgainTxt);
                alert('Error de conexión con el servidor.');
            }
        });
    });
});
