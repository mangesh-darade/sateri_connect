/* Smart form builder: add / remove / drag fields and dropdown options. */
$(function () {
    var $fields = $('#sfFields');
    if (!$fields.length) return;
    var next = $fields.find('.sf-field').length;

    function sortable(el, handle) {
        if (window.Sortable) {
            Sortable.create(el, {handle: handle, animation: 150});
        }
    }

    $('#sfTemplate').on('change', function () {
        window.location = $(this).data('url') + (this.value ? '?template=' + encodeURIComponent(this.value) : '');
    });

    sortable($fields[0], '.sf-field-handle');
    $fields.find('.sf-option-list').each(function () {
        sortable(this, '.sf-option-handle');
    });

    function addOption($box) {
        $box.find('.sf-option-list').append($('#sfOptionTpl').html());
    }

    $('#sfAddField').on('click', function () {
        var $row = $($('#sfFieldTpl').html().replace(/__i__/g, next++));
        $fields.append($row);
        sortable($row.find('.sf-option-list')[0], '.sf-option-handle');
    });

    $fields.on('change', '.sf-type', function () {
        var $box = $(this).closest('.sf-field').find('.sf-options');
        var hasList = this.value === 'select' || this.value === 'slot';
        $box.toggleClass('d-none', !hasList);
        $box.find('.sf-days').toggleClass('d-none', this.value !== 'slot');
        $box.find('.sf-options-title').text(this.value === 'slot' ? 'Time slots' : 'Dropdown options');
        if (hasList && !$box.find('.sf-option').length) addOption($box);
    });
    $fields.on('click', '.sf-add-option', function () {
        addOption($(this).closest('.sf-options'));
    });
    $fields.on('click', '.sf-remove-option', function () {
        $(this).closest('.sf-option').remove();
    });
    $fields.on('click', '.sf-remove-field', function () {
        $(this).closest('.sf-field').remove();
    });

    // One JSON value per field keeps long lists under PHP's max_input_vars.
    $fields.closest('form').on('submit', function () {
        $fields.find('.sf-options').each(function () {
            var list = $(this).find('.sf-option').map(function () {
                return {key: $(this).find('.sf-option-key').val(), value: $(this).find('.sf-option-value').val()};
            }).get();
            $(this).find('.sf-options-json').val(JSON.stringify(list));
        });
    });
});
