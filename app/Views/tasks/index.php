<?= $this->extend('layouts/main') ?>

<?= $this->section('header_actions') ?>
<?php if (! empty($canManage)): ?>
    <button type="button" class="btn btn-wa btn-sm" data-crud-new>
        <i class="fas fa-plus me-1"></i> Add Task
    </button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="page-list" data-crud="/tasks" data-modal="#taskModal">

<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h2 class="card-title mb-0">Tasks</h2>
        <div class="d-flex flex-wrap gap-2">
            <select class="form-select form-select-sm" id="taskStatus" aria-label="Status filter">
                <option value="open">Open</option>
                <option value="done">Done</option>
                <option value="">All</option>
            </select>
            <select class="form-select form-select-sm" id="taskMine" aria-label="Assigned filter">
                <option value="">Everyone</option>
                <option value="1">Only Mine</option>
            </select>
        </div>
    </div>
    <div class="card-body py-3">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle w-100" id="taskTable">
                <thead>
                    <tr>
                        <th>Task</th>
                        <th style="width:180px">Contact</th>
                        <th style="width:140px">Assigned To</th>
                        <th style="width:150px">Due</th>
                        <th style="width:80px">Status</th>
                        <th class="text-end" style="width:130px">Action</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>
</div>

<?php if (! empty($canManage)): ?>
<div class="modal fade" id="taskModal" tabindex="-1" aria-hidden="true" data-title-new="Add Task" data-title-edit="Edit Task">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form autocomplete="off">
                <div class="modal-header">
                    <h5 class="modal-title">Add Task</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label" for="taskTitle">Task <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="taskTitle" name="title" maxlength="191" required placeholder="Call back about the quotation">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="taskContact">Contact Mobile</label>
                        <input type="text" class="form-control" id="taskContact" name="contact_mobile" maxlength="30" placeholder="919876543210">
                        <div class="form-text">Optional. The contact must already exist.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="taskDue">Due</label>
                        <input type="datetime-local" class="form-control" id="taskDue" name="due_at">
                    </div>
                    <div class="mb-1">
                        <label class="form-label" for="taskAssignee">Assigned To</label>
                        <select class="form-select" id="taskAssignee" name="assigned_to">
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
    function escAttr(v) { return AppDT.esc(v).replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
    var canManage = <?= ! empty($canManage) ? 'true' : 'false' ?>;

    AppDT.table('#taskTable', {
        url: <?= json_encode(site_url('tasks/data')) ?>,
        order: [[3, 'asc']],
        emptyText: 'No tasks here. Add one to remember a follow-up.',
        filters: { status: '#taskStatus', mine: '#taskMine' },
        columns: [
            { data: null, className: 'fw-medium', render: function (r) {
                return r.status === 'done' ? '<s class="text-muted">' + AppDT.esc(r.title) + '</s>' : AppDT.esc(r.title);
            } },
            { data: null, className: 'small', render: function (r) {
                if (!r.contact_id) { return '<span class="text-muted">-</span>'; }
                return '<a href="' + escAttr(<?= json_encode(site_url('contacts')) ?> + '/' + r.contact_id) + '">' + AppDT.esc(r.contact_name || r.contact_mobile) + '</a>';
            } },
            { data: null, className: 'small', render: function (r) { return AppDT.esc(r.user_name) || '<span class="text-muted">-</span>'; } },
            { data: null, className: 'small', render: function (r) {
                if (!r.due_label) { return '<span class="text-muted">-</span>'; }
                return r.overdue ? '<span class="text-danger fw-semibold">' + AppDT.esc(r.due_label) + '</span>' : AppDT.esc(r.due_label);
            } },
            { data: null, render: function (r) {
                return r.status === 'done' ? '<span class="badge bg-success">Done</span>' : '<span class="badge bg-secondary">Open</span>';
            } },
            { data: null, orderable: false, className: 'text-end', render: function (r) {
                if (!canManage) { return ''; }
                return '<div class="table-actions justify-content-end">' +
                    '<button type="button" class="btn btn-sm btn-outline-secondary" title="' + (r.status === 'done' ? 'Reopen' : 'Mark done') + '" data-task-done data-id="' + escAttr(r.id) + '" data-done="' + (r.status === 'done' ? 0 : 1) + '"><i class="fas ' + (r.status === 'done' ? 'fa-rotate-left' : 'fa-check') + '"></i></button> ' +
                    '<button type="button" class="btn btn-sm btn-outline-secondary" title="Edit" data-crud-edit data-row="' + escAttr(JSON.stringify(r)) + '"><i class="fas fa-pen"></i></button> ' +
                    '<button type="button" class="btn btn-sm btn-outline-danger" title="Delete" data-crud-delete data-id="' + escAttr(r.id) + '" data-name="' + escAttr(r.title) + '"><i class="fas fa-trash"></i></button>' +
                    '</div>';
            } }
        ]
    });

    $('#taskTable').on('click', '[data-task-done]', function () {
        var $b = $(this);
        APP.post(<?= json_encode(site_url('tasks')) ?> + '/' + $b.data('id') + '/done', { done: $b.data('done') })
            .done(function (res) { APP.toast((res && res.message) || 'Saved', 'success'); $('#taskTable').DataTable().ajax.reload(null, false); })
            .fail(function (xhr) { APP.toast((xhr.responseJSON && xhr.responseJSON.message) || 'Could not save', 'error'); });
    });
})(jQuery);
</script>
<?= $this->endSection() ?>
