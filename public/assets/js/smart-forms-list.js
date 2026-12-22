/* Smart Forms list: row actions, multi select, export and delete. */
$(function () {
    var $table = $('#smartFormsTable');
    $('#sfImportFile').on('change', function () {
        if (this.value) this.form.submit();
    });
    if (!$table.length) return;

    var esc = AppDT.esc;
    var canExport = $table.data('can-export') === 1;
    var canDelete = $table.data('can-delete') === 1;

    function button(cls, icon, title, attrs) {
        return '<button type="button" class="btn btn-sm btn-outline-' + (cls || 'secondary') + '" title="' + title + '" aria-label="' + title + '" ' + (attrs || '') + '><i class="fas ' + icon + '"></i></button>';
    }

    function link(href, icon, title, attrs) {
        return '<a class="btn btn-sm btn-outline-secondary" href="' + esc(href) + '" title="' + title + '" aria-label="' + title + '" ' + (attrs || '') + '><i class="fas ' + icon + '"></i></a>';
    }

    var dt = AppDT.table('#smartFormsTable', {
        url: $table.data('url'),
        order: [[1, 'asc']],
        emptyText: 'No forms found',
        columns: [
            {data: 'id', orderable: false, className: 'dt-check-col', render: function (v) {
                return '<input type="checkbox" class="form-check-input sf-check" value="' + Number(v) + '" aria-label="Select form">';
            }},
            {data: 'name', render: function (v, t, r) {
                return '<a class="fw-semibold text-decoration-none" href="' + esc(r.edit_url) + '">' + esc(v) + '</a><div class="small text-muted">' + esc(r.slug) + '</div>';
            }},
            {data: 'status', render: function (v) {
                return '<span class="badge ' + (v === 'active' ? 'text-bg-success' : 'text-bg-secondary') + '">' + (v === 'active' ? 'Active' : 'Paused') + '</span>';
            }},
            {data: 'responses'},
            {data: null, orderable: false, className: 'text-end text-nowrap', render: function (r) {
                var html = link(r.url, 'fa-eye', 'View form', 'target="_blank" rel="noopener"')
                    + button('', 'fa-link', 'Copy link', 'data-copy="url"')
                    + button('', 'fa-code', 'Copy embed code', 'data-copy="embed"')
                    + link(r.edit_url, 'fa-pen', 'Edit');
                if (canExport) {
                    html += link(r.export_url, 'fa-file-export', 'Export form') + link(r.csv_url, 'fa-file-csv', 'Export responses (CSV)');
                }
                if (canDelete) {
                    html += button('danger', 'fa-trash', 'Delete', 'data-delete="' + Number(r.id) + '"');
                }
                return '<div class="d-inline-flex gap-1">' + html + '</div>';
            }}
        ],
        drawCallback: function () {
            $('#sfCheckAll').prop('checked', false);
            showSelected();
        }
    });

    function selected() {
        return $table.find('.sf-check:checked').map(function () { return this.value; }).get();
    }

    function showSelected() {
        var count = selected().length;
        $('#sfBulkBar').toggleClass('d-none', count === 0);
        $('#sfBulkCount').text(count + ' selected');
    }

    function copy(text) {
        var $box = $('<textarea>').val(text).appendTo('body');
        $box[0].select();
        var ok = document.execCommand('copy');
        $box.remove();
        APP.toast(ok ? 'Copied.' : 'Could not copy. Copy it from the edit page.', ok ? 'success' : 'error');
    }

    function remove(ids) {
        APP.confirm({
            title: 'Delete?',
            text: 'Delete ' + ids.length + ' form(s) and their responses? Contacts are kept.',
            confirmText: 'Delete'
        }).then(function (result) {
            if (!result.isConfirmed) return;
            var $form = $('#sfDeleteForm');
            $form.find('input[name="ids"]').val(ids.join(','));
            $form[0].submit();
        });
    }

    $('#sfCheckAll').on('change', function () {
        $table.find('.sf-check').prop('checked', this.checked);
        showSelected();
    });
    $table.on('change', '.sf-check', showSelected);
    $table.on('click', '[data-copy]', function () {
        var row = dt.row($(this).closest('tr')).data();
        copy($(this).data('copy') === 'url' ? row.url : row.embed);
    });
    $table.on('click', '[data-delete]', function () {
        remove([String($(this).data('delete'))]);
    });
    $('#sfBulkDelete').on('click', function () {
        remove(selected());
    });
    $('#sfBulkExport').on('click', function () {
        window.location = $(this).data('url') + '?ids=' + selected().join(',');
    });
});
