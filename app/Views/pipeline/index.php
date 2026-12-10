<?= $this->extend('layouts/main') ?>

<?= $this->section('header_actions') ?>
<?php if (! empty($canManage)): ?>
    <button type="button" class="btn btn-wa btn-sm" data-crud-new>
        <i class="fas fa-plus me-1"></i> Add Deal
    </button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<style>
    .pipe-board { display: grid; grid-template-columns: repeat(6, minmax(220px, 1fr)); gap: 10px; overflow-x: auto; padding-bottom: 6px; }
    .pipe-col { background: #f4f8f8; border: 1px solid #d3e3e4; border-radius: 10px; padding: 8px; min-height: 120px; }
    .pipe-col h3 { font-size: 13px; font-weight: 700; margin: 0 0 2px; }
    .pipe-sum { font-size: 12px; color: #6c757d; margin-bottom: 8px; }
    .pipe-card { background: #fff; border: 1px solid #dbe7e8; border-radius: 8px; padding: 8px 10px; margin-bottom: 8px; font-size: 13px; }
    .pipe-card .pipe-title { font-weight: 600; word-break: break-word; }
    .pipe-card .pipe-value { text-align: right; font-weight: 600; }
    .pipe-card .pipe-meta { font-size: 12px; color: #6c757d; }
</style>
<div class="page-list" data-crud="/pipeline" data-modal="#dealModal">
    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h2 class="card-title mb-0">Pipeline</h2>
            <span class="small text-muted">Won and Lost show the last 30 days</span>
        </div>
        <div class="card-body py-3">
            <div class="pipe-board" id="pipeBoard" aria-live="polite"><div class="text-muted small">Loading...</div></div>
        </div>
    </div>
</div>

<?php if (! empty($canManage)): ?>
<div class="modal fade" id="dealModal" tabindex="-1" aria-hidden="true" data-title-new="Add Deal" data-title-edit="Edit Deal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form autocomplete="off">
                <div class="modal-header">
                    <h5 class="modal-title">Add Deal</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label" for="dealTitle">Deal <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="dealTitle" name="title" maxlength="191" required placeholder="Website package for Sharma Traders">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="dealContact">Contact Mobile</label>
                        <input type="text" class="form-control" id="dealContact" name="contact_mobile" maxlength="30" placeholder="919876543210">
                        <div class="form-text">Optional. The contact must already exist.</div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label" for="dealValue">Value</label>
                            <input type="number" class="form-control text-end" id="dealValue" name="value" min="0" step="0.01" value="0">
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="dealStage">Stage <span class="text-danger">*</span></label>
                            <select class="form-select" id="dealStage" name="stage" required>
                                <?php foreach ($stages as $key => $label): ?>
                                    <option value="<?= esc($key, 'attr') ?>"><?= esc($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-1">
                        <label class="form-label" for="dealAssignee">Owner</label>
                        <select class="form-select" id="dealAssignee" name="assigned_to">
                            <option value="">Nobody</option>
                            <?php foreach ($assignees as $u): ?>
                                <option value="<?= (int) $u['id'] ?>"><?= esc($u['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-wa">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/simple-crud.js') ?>"></script>
<script>
(function ($) {
    function esc(v) { return $('<div>').text(v == null ? '' : String(v)).html().replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
    var canManage = <?= ! empty($canManage) ? 'true' : 'false' ?>;
    var stages = <?= json_encode($stages) ?>;
    var base = <?= json_encode(site_url('pipeline')) ?>;

    function card(d) {
        var move = '';
        if (canManage) {
            move = '<select class="form-select form-select-sm mt-2" data-deal-move data-id="' + esc(d.id) + '" aria-label="Move deal">';
            $.each(stages, function (key, label) {
                move += '<option value="' + esc(key) + '"' + (key === d.stage ? ' selected' : '') + '>' + esc(label) + '</option>';
            });
            move += '</select>';
        }
        var actions = canManage
            ? '<div class="table-actions justify-content-end mt-2">' +
              '<button type="button" class="btn btn-sm btn-outline-secondary" title="Edit" data-crud-edit data-row="' + esc(JSON.stringify(d)) + '"><i class="fas fa-pen"></i></button> ' +
              '<button type="button" class="btn btn-sm btn-outline-danger" title="Delete" data-crud-delete data-id="' + esc(d.id) + '" data-name="' + esc(d.title) + '"><i class="fas fa-trash"></i></button></div>'
            : '';
        var who = d.contact_id ? '<a href="' + esc(<?= json_encode(site_url('contacts')) ?> + '/' + d.contact_id) + '">' + esc(d.contact_name || d.contact_mobile) + '</a>' : '';
        return '<div class="pipe-card"><div class="pipe-title">' + esc(d.title) + '</div>' +
            (who ? '<div class="pipe-meta">' + who + '</div>' : '') +
            (d.user_name ? '<div class="pipe-meta">' + esc(d.user_name) + '</div>' : '') +
            '<div class="pipe-value">' + esc(d.value) + '</div>' + move + actions + '</div>';
    }

    function load() {
        $.getJSON(base + '/board', function (res) {
            var html = '';
            $.each((res.data && res.data.stages) || [], function (_i, s) {
                html += '<div class="pipe-col"><h3>' + esc(s.label) + ' (' + esc(s.count) + ')</h3><div class="pipe-sum text-end">' + esc(s.total) + '</div>';
                if (!s.deals.length) { html += '<div class="small text-muted">No deals</div>'; }
                $.each(s.deals, function (_j, d) { html += card(d); });
                html += '</div>';
            });
            $('#pipeBoard').html(html);
        }).fail(function () {
            $('#pipeBoard').html('<div class="text-danger small">Could not load the pipeline. Reload the page and try again.</div>');
        });
    }

    $('#pipeBoard').on('change', '[data-deal-move]', function () {
        var $s = $(this);
        APP.post(base + '/' + $s.data('id') + '/move', { stage: $s.val() })
            .done(function (res) { APP.toast((res && res.message) || 'Moved', 'success'); load(); })
            .fail(function (xhr) { APP.toast((xhr.responseJSON && xhr.responseJSON.message) || 'Could not move the deal', 'error'); load(); });
    });

    // simple-crud removes a card's table row only; a deleted deal needs the board redrawn.
    $(document).ajaxSuccess(function (_e, _xhr, settings) {
        if (settings.url && settings.url.indexOf('/pipeline/') !== -1 && /\/delete$/.test(settings.url)) { load(); }
    });

    load();
})(jQuery);
</script>
<?= $this->endSection() ?>
