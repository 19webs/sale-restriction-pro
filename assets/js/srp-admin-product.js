/**
 * Sale Restriction Pro - Admin Product UI Logic
 */
jQuery(function ($) {
    'use strict';

    var $overrideCheckbox = $('#_srp_override_rules');
    var $container = $('#srp_override_fields_container');

    function initSelect2() {
        if ($.fn.select2) {
            $('#_srp_restricted_countries').filter(':not(.select2-hidden-accessible)').select2({
                placeholder: $('#_srp_restricted_countries').data('placeholder') || 'Buscar y seleccionar países...',
                allowClear: true,
                width: '100%'
            });
        }
    }

    function toggleOverrideFields() {
        if ($overrideCheckbox.is(':checked')) {
            $container.slideDown(200, function () {
                initSelect2();
            });
        } else {
            $container.slideUp(200);
        }
    }

    $overrideCheckbox.on('change', toggleOverrideFields);

    // Enlace rápido desde la pestaña General a la pestaña dedicada
    $(document).on('click', '.srp-switch-to-tab', function (e) {
        e.preventDefault();
        $('ul.product_data_tabs li.srp_country_restrictions_options a, ul.product_data_tabs li.srp_country_restrictions_tab a').trigger('click');
    });

    // Inicializar select2 al cambiar a la pestaña de Restricción País
    $(document).on('click', 'ul.product_data_tabs li.srp_country_restrictions_options a, ul.product_data_tabs a[href="#srp_country_restrictions_data"]', function () {
        setTimeout(initSelect2, 100);
    });

    // Inicializar al cargar si ya está marcada la casilla
    if ($overrideCheckbox.is(':checked')) {
        initSelect2();
    }
});
