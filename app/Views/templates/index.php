<?= $this->extend('layouts/main') ?>

<?= $this->section('header_actions') ?>
<?php if (function_exists('can') && can('templates.create')): ?>
    <a href="<?= site_url('templates/create') ?>" class="btn btn-wa btn-sm">
        <i class="fas fa-plus me-1"></i> Create template
    </a>
<?php endif; ?>
<?php if (function_exists('can') && can('templates.delete')): ?>
    <a href="<?= site_url(empty($showDeleted) ? 'templates?deleted=1' : 'templates') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-trash-can-arrow-up me-1"></i> <?= empty($showDeleted) ? 'Deleted templates' : 'Back to templates' ?></a>
<?php endif; ?>
<?php if (function_exists('can') && can('templates.create')): ?>
    <button type="button" class="btn btn-outline-secondary btn-sm" id="btnMigrateTemplates"><i class="fas fa-right-left me-1"></i> Move old templates</button>
<?php endif; ?>
<?php if (function_exists('can') && can('templates.sync')): ?>
    <form action="<?= site_url('templates/sync') ?>" method="post" class="d-inline">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-outline-secondary btn-sm" id="btnSyncTemplates"><i class="fas fa-sync me-1"></i> <?= esc(function_exists('whatsapp_sync_label') ? whatsapp_sync_label() : 'Sync templates') ?></button>
    </form>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$templateStatuses = [];
$templateCategories = [];
$templateLanguages = [];
$statusCounts = $statusCounts ?? ['APPROVED' => 0, 'PENDING' => 0, 'REJECTED' => 0, 'DISABLED' => 0, 'OTHER' => 0];
$variableCount = static function (array $tpl): int {
    $defs = \App\Libraries\WhatsAppTemplateVariables::definitionsForTemplate(
        $tpl['variables'] ?? null,
        (string) ($tpl['body'] ?? ''),
        $tpl['raw_payload'] ?? null
    );

    return count($defs);
};
$normalizeStatus = static function (?string $value): string {
    $normalized = strtolower(trim((string) $value));
    $normalized = str_replace([' ', '-'], '_', $normalized);
    $normalized = preg_replace('/_+/', '_', $normalized);

    return $normalized ?: '';
};
$statusLabel = static function (?string $value): string {
    $normalized = strtolower(trim((string) $value));
    if ($normalized === 'inprogress') {
        $normalized = 'in progress';
    }
    $normalized = str_replace(['-', '_'], ' ', $normalized);
    $normalized = preg_replace('/\s+/', ' ', $normalized);

    return ucwords($normalized ?: '');
};

foreach ($templates ?? [] as $tpl) {
    $status = $normalizeStatus((string) ($tpl['status'] ?? ''));
    $category = trim((string) ($tpl['category'] ?? ''));
    $language = trim((string) ($tpl['language'] ?? ''));

    if ($status !== '' && ! in_array($status, $templateStatuses, true)) {
        $templateStatuses[] = $status;
    }
    if ($category !== '' && ! in_array($category, $templateCategories, true)) {
        $templateCategories[] = $category;
    }
    if ($language !== '' && ! in_array($language, $templateLanguages, true)) {
        $templateLanguages[] = $language;
    }
}

sort($templateStatuses);
sort($templateCategories);
sort($templateLanguages);
?>
<div class="page-list" id="templatesPageRoot"
     data-auto-sync="<?= (function_exists('can') && can('templates.sync')) ? '1' : '0' ?>"
     data-last-synced="<?= esc((string) ($lastSyncedAt ?? ''), 'attr') ?>">

    <!-- Channel Tabs: WhatsApp & Email Templates -->
    <ul class="nav nav-pills mb-3 bg-white p-1 rounded-3 border shadow-sm d-flex flex-nowrap overflow-x-auto" role="tablist">
        <li class="nav-item">
            <a class="nav-link py-2 px-3 text-nowrap fw-medium active" href="<?= site_url('templates') ?>">
                <i class="fab fa-whatsapp me-1 text-success"></i> WhatsApp Templates
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link py-2 px-3 text-nowrap fw-medium text-secondary" href="<?= site_url('templates?channel=email') ?>">
                <i class="fas fa-envelope me-1 text-primary"></i> Email Templates
            </a>
        </li>
    </ul>

    <!-- Status Count Tabs / Cards -->
    <div class="row g-2 mb-3" id="templateStatusTabs">
        <div class="col-6 col-md-4 col-xl">
            <div class="kpi-card kpi-accent-sky js-tpl-status-filter is-active" role="button" data-status="" style="cursor:pointer;" title="All Templates">
                <span class="kpi-icon"><i class="fas fa-layer-group"></i></span>
                <span class="kpi-label">All Templates</span>
                <span class="kpi-value"><?= count($templates ?? []) ?></span>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="kpi-card kpi-accent-green js-tpl-status-filter" role="button" data-status="approved" style="cursor:pointer;" title="Filter Approved Templates">
                <span class="kpi-icon"><i class="fas fa-check-circle"></i></span>
                <span class="kpi-label">Approved</span>
                <span class="kpi-value"><?= (int) ($statusCounts['APPROVED'] ?? 0) ?></span>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="kpi-card kpi-accent-amber js-tpl-status-filter" role="button" data-status="pending" style="cursor:pointer;" title="Filter Pending Templates">
                <span class="kpi-icon"><i class="fas fa-clock"></i></span>
                <span class="kpi-label">Pending</span>
                <span class="kpi-value"><?= (int) ($statusCounts['PENDING'] ?? 0) ?></span>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="kpi-card kpi-accent-danger js-tpl-status-filter" role="button" data-status="rejected" style="cursor:pointer;" title="Filter Rejected Templates">
                <span class="kpi-icon"><i class="fas fa-times-circle"></i></span>
                <span class="kpi-label">Rejected</span>
                <span class="kpi-value"><?= (int) ($statusCounts['REJECTED'] ?? 0) ?></span>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="kpi-card kpi-accent-ink js-tpl-status-filter" role="button" data-status="disabled" style="cursor:pointer;" title="Filter Disabled Templates">
                <span class="kpi-icon"><i class="fas fa-ban"></i></span>
                <span class="kpi-label">Disabled</span>
                <span class="kpi-value"><?= (int) ($statusCounts['DISABLED'] ?? 0) ?></span>
            </div>
        </div>
    </div>

<?php if (! empty($templates)): ?>
<div class="card">
    <div class="card-body py-3">
        <div class="section-toolbar">
            <div class="btn-group btn-group-sm template-tab-group" role="tablist" aria-label="Template view switcher">
                <button type="button" class="btn btn-wa template-view-toggle active" data-view="card">
                    <i class="fas fa-id-card me-1"></i> Card
                </button>
                <button type="button" class="btn btn-outline-secondary template-view-toggle" data-view="grid">
                    <i class="fas fa-table-cells-large me-1"></i> Grid
                </button>
            </div>
            <div class="section-meta">
                Showing <span class="fw-semibold text-dark" id="templateVisibleCount"><?= count($templates) ?></span> of
                <span class="fw-semibold text-dark"><?= count($templates) ?></span> templates
            </div>
        </div>

        <div class="filter-bar mb-0">
            <input type="search" id="templateSearch" class="form-control form-control-sm" placeholder="Search name, body, footer">
            <select id="templateStatusFilter" class="form-select form-select-sm" title="Status">
                <option value="">Status</option>
                <?php foreach ($templateStatuses as $status): ?>
                    <option value="<?= esc($normalizeStatus($status), 'attr') ?>"><?= esc($statusLabel($status)) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="templateCategoryFilter" class="form-select form-select-sm" title="Category">
                <option value="">Category</option>
                <?php foreach ($templateCategories as $category): ?>
                    <option value="<?= esc(strtolower($category), 'attr') ?>"><?= esc($category) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="templateLanguageFilter" class="form-select form-select-sm" title="Language">
                <option value="">Language</option>
                <?php foreach ($templateLanguages as $language): ?>
                    <option value="<?= esc(strtolower($language), 'attr') ?>"><?= esc($language) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="filter-bar-actions">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="templateResetFilters" title="Reset filters">
                    <i class="fas fa-rotate-left me-1"></i> Reset
                </button>
            </div>
        </div>
        <div id="templateActiveFilters" class="d-flex flex-wrap gap-2 mt-2"></div>
    </div>
</div>

<div id="templateCardView" class="template-view-panel page-section">
    <div class="row g-3">
        <?php foreach ($templates as $tpl): ?>
            <?php
            $status = $normalizeStatus((string) ($tpl['status'] ?? ''));
            $category = strtolower(trim((string) ($tpl['category'] ?? '')));
            $language = strtolower(trim((string) ($tpl['language'] ?? '')));
            $varsCount = $variableCount($tpl);
            $isApproved = strtoupper((string) ($tpl['status'] ?? '')) === 'APPROVED' && empty($showDeleted);
            $headerType = strtoupper(trim((string) ($tpl['header_type'] ?? '')));
            $headerText = trim((string) ($tpl['header_content'] ?? ''));
            $bodyText   = trim((string) ($tpl['body'] ?? ''));
            $footerText = trim((string) ($tpl['footer'] ?? ''));
            $mediaIcon  = ['IMAGE' => 'fa-image', 'VIDEO' => 'fa-circle-play', 'DOCUMENT' => 'fa-file-lines'][$headerType] ?? '';
            $searchText = strtolower(trim(implode(' ', [
                (string) ($tpl['name'] ?? ''),
                (string) ($tpl['body'] ?? ''),
                (string) ($tpl['footer'] ?? ''),
                (string) ($tpl['header_content'] ?? ''),
                (string) ($tpl['category'] ?? ''),
                (string) ($tpl['language'] ?? ''),
                (string) ($tpl['status'] ?? ''),
            ])));
            ?>
            <div class="col-md-6 col-xl-4 template-card-item"
                data-status="<?= esc($status, 'attr') ?>"
                data-category="<?= esc($category, 'attr') ?>"
                data-language="<?= esc($language, 'attr') ?>"
                data-search="<?= esc($searchText, 'attr') ?>">
                <article class="tpl-card is-<?= esc($status, 'attr') ?>">
                    <header class="tpl-card-head">
                        <div class="tpl-card-title">
                            <h3 title="<?= esc((string) $tpl['name'], 'attr') ?>"><?= esc($tpl['name']) ?></h3>
                            <div class="tpl-chips">
                                <?php if ($category !== ''): ?><span class="tpl-chip"><i class="fas fa-tag"></i> <?= esc(ucfirst($category)) ?></span><?php endif; ?>
                                <?php if ($language !== ''): ?><span class="tpl-chip"><i class="fas fa-language"></i> <?= esc($tpl['language']) ?></span><?php endif; ?>
                                <span class="tpl-chip"><i class="fas fa-code"></i> <?= (int) $varsCount ?> variable<?= $varsCount === 1 ? '' : 's' ?></span>
                            </div>
                        </div>
                        <?= view('partials/status_badge', ['status' => strtolower($tpl['status'] ?? 'unknown')]) ?>
                    </header>

                    <div class="tpl-preview" aria-label="Message preview">
                        <div class="tpl-bubble">
                            <?php if ($mediaIcon !== ''): ?>
                                <div class="tpl-media"><i class="fas <?= esc($mediaIcon, 'attr') ?>"></i> <?= esc(ucfirst(strtolower($headerType))) ?> header</div>
                            <?php elseif ($headerText !== '' && $headerType === 'TEXT'): ?>
                                <div class="tpl-bubble-header"><?= esc(mb_strimwidth($headerText, 0, 60, '…')) ?></div>
                            <?php endif; ?>
                            <p class="tpl-bubble-body"><?= $bodyText !== '' ? esc(mb_strimwidth($bodyText, 0, 180, '…')) : '<span class="text-muted">No body text</span>' ?></p>
                            <?php if ($footerText !== ''): ?><div class="tpl-bubble-footer"><?= esc(mb_strimwidth($footerText, 0, 60, '…')) ?></div><?php endif; ?>
                        </div>
                    </div>

                    <?php if (! empty($tpl['synced_at'])): ?>
                        <div class="tpl-synced"><i class="far fa-clock"></i> Synced <?= esc(format_app_datetime($tpl['synced_at'] ?? null)) ?></div>
                    <?php endif; ?>

                    <footer class="tpl-actions">
                        <button type="button" class="btn btn-sm btn-outline-secondary btn-preview-tpl"
                            data-id="<?= (int) $tpl['id'] ?>"
                            data-name="<?= esc($tpl['name'], 'attr') ?>"
                            data-body="<?= esc($tpl['body'] ?? '', 'attr') ?>"
                            data-footer="<?= esc($tpl['footer'] ?? '', 'attr') ?>"
                            data-header="<?= esc($tpl['header_content'] ?? '', 'attr') ?>"
                            data-header-type="<?= esc($tpl['header_type'] ?? '', 'attr') ?>">
                            <i class="fas fa-eye"></i> View
                        </button>
                        <?php if (empty($showDeleted)): ?>
                            <a href="<?= site_url('templates/' . (int) $tpl['id']) ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-circle-info"></i> Details</a>
                        <?php endif; ?>
                        <?php if ($isApproved && function_exists('can') && (can('chat.send') || can('templates.sync') || can('templates.create'))): ?>
                            <button type="button"
                                class="btn btn-sm btn-wa btn-send-test-tpl ms-auto"
                                data-id="<?= (int) $tpl['id'] ?>"
                                data-name="<?= esc($tpl['name'], 'attr') ?>"
                                data-language="<?= esc($tpl['language'] ?? '', 'attr') ?>"
                                data-status="<?= esc($tpl['status'] ?? '', 'attr') ?>">
                                <i class="fas fa-paper-plane"></i> Send test
                            </button>
                        <?php endif; ?>
                    </footer>
                </article>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div id="templateGridView" class="template-view-panel d-none">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h2 class="card-title mb-0">All templates</h2>
            <?php if (function_exists('can') && can('templates.delete')): ?>
                <div class="d-flex gap-2">
                    <?php if (! empty($showDeleted)): ?>
                        <button type="button" class="btn btn-wa btn-sm" id="btnBulkDeleteTemplates" data-action="bulk-restore" disabled><i class="fas fa-rotate-left me-1"></i> Restore selected (<span id="bulkSelectedCount">0</span>)</button>
                    <?php else: ?>
                        <button type="button" class="btn btn-outline-danger btn-sm" id="btnBulkDeleteTemplates" data-action="bulk-delete" disabled><i class="fas fa-trash me-1"></i> Delete selected (<span id="bulkSelectedCount">0</span>)</button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="card-body py-3">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle w-100" id="templatesTable">
                    <thead>
                        <tr><?php if (function_exists('can') && can('templates.delete')): ?><th class="no-sort"><input type="checkbox" class="form-check-input" id="tplSelectAll" aria-label="Select all"></th><?php endif; ?><th>Name</th><th>Language</th><th>Category</th><th>Status</th><th>Variables</th><th>Last Synced</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($templates as $tpl): ?>
                            <?php
                            $status = $normalizeStatus((string) ($tpl['status'] ?? ''));
                            $category = strtolower(trim((string) ($tpl['category'] ?? '')));
                            $language = strtolower(trim((string) ($tpl['language'] ?? '')));
                            $varsCount = $variableCount($tpl);
                            $isApproved = strtoupper((string) ($tpl['status'] ?? '')) === 'APPROVED' && empty($showDeleted);
                            $searchText = strtolower(trim(implode(' ', [
                                (string) ($tpl['name'] ?? ''),
                                (string) ($tpl['body'] ?? ''),
                                (string) ($tpl['footer'] ?? ''),
                                (string) ($tpl['header_content'] ?? ''),
                                (string) ($tpl['category'] ?? ''),
                                (string) ($tpl['language'] ?? ''),
                                (string) ($tpl['status'] ?? ''),
                            ])));
                            ?>
                            <tr
                                data-status="<?= esc($status, 'attr') ?>"
                                data-category="<?= esc($category, 'attr') ?>"
                                data-language="<?= esc($language, 'attr') ?>"
                                data-search="<?= esc($searchText, 'attr') ?>">
                                <?php if (function_exists('can') && can('templates.delete')): ?>
                                    <td><input type="checkbox" class="form-check-input tpl-select" value="<?= (int) $tpl['id'] ?>" aria-label="Select <?= esc($tpl['name'], 'attr') ?>"></td>
                                <?php endif; ?>
                                <td class="fw-semibold"><a href="<?= site_url('templates/' . (int) $tpl['id']) ?>" class="text-decoration-none"><?= esc($tpl['name']) ?></a></td>
                                <td><?= esc($tpl['language'] ?? '') ?></td>
                                <td><?= esc($tpl['category'] ?? '') ?></td>
                                <td><?= view('partials/status_badge', ['status' => strtolower($tpl['status'] ?? '')]) ?></td>
                                <td><?= (int) $varsCount ?></td>
                                <td class="text-muted small text-nowrap"><?= esc(format_app_datetime($tpl['synced_at'] ?? null, 'd-M-Y, g:i A', '')) ?></td>
                                <td class="text-nowrap">
                                    <?php if (empty($showDeleted)): ?>
                                        <a href="<?= site_url('templates/' . (int) $tpl['id']) ?>" class="btn btn-sm btn-outline-secondary">View</a>
                                    <?php endif; ?>
                                    <?php if ($isApproved && function_exists('can') && (can('chat.send') || can('templates.sync') || can('templates.create'))): ?>
                                        <button type="button" class="btn btn-sm btn-wa btn-send-test-tpl"
                                            data-id="<?= (int) $tpl['id'] ?>"
                                            data-name="<?= esc($tpl['name'], 'attr') ?>"
                                            data-language="<?= esc($tpl['language'] ?? '', 'attr') ?>"
                                            data-status="<?= esc($tpl['status'] ?? '', 'attr') ?>">Send Test</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div id="templateEmptyState" class="dash-panel d-none mt-2">
    <div class="activity-empty">
        <i class="fas fa-filter-circle-xmark"></i>
        No templates match the current filters.
        <div class="mt-3">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="templateResetEmptyState">Clear filters</button>
        </div>
    </div>
</div>
<?php else: ?>
<div class="row g-2">
    <div class="col-12">
        <?= view('partials/empty_state', [
            'icon'        => 'file-alt',
            'title'       => 'No templates yet',
            'text'        => 'Create one or sync from the active WhatsApp provider.',
            'actionUrl'   => (function_exists('can') && can('templates.create')) ? site_url('templates/create') : null,
            'actionLabel' => (function_exists('can') && can('templates.create')) ? 'Create template' : null,
        ]) ?>
        <?php if (function_exists('can') && can('templates.sync')): ?>
            <div class="text-center mt-n2 mb-3">
                <form action="<?= site_url('templates/sync') ?>" method="post" class="d-inline"><?= csrf_field() ?>
                    <button type="submit" class="btn btn-outline-secondary btn-sm">Sync templates</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
</div>

<div class="modal fade" id="tplPreviewModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="tplPreviewTitle">Template</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="background:var(--wa-chat-bg)">
                <div class="msg-bubble" style="background:var(--wa-bubble-out);display:inline-block;max-width:100%">
                    <div id="tplPreviewHeader"></div>
                    <div id="tplPreviewBody" style="white-space:pre-wrap"></div>
                    <div class="small text-muted" id="tplPreviewFooter"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="tplSendTestModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Send Test — <span id="tplSendTestName"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="tplSendTestId" value="">
                <div class="mb-3">
                    <label class="form-label">Recipient phone (E.164 / digits)</label>
                    <input type="text" class="form-control" id="tplSendTestTo" placeholder="9198XXXXXXXX">
                </div>
                <div id="tplSendTestVars" class="mb-2"></div>
                <div class="small text-muted">Only APPROVED templates for this WABA can be sent. Credentials are taken from Settings — never enter another customer's WABA or token.</div>
                <div id="tplSendTestError" class="alert alert-danger d-none mt-3 mb-0"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-wa" id="tplSendTestSubmit"><i class="fas fa-paper-plane me-1"></i> Send Test</button>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
.template-filter-chip {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    padding: .35rem .65rem;
    border-radius: 999px;
    background: rgba(37, 211, 102, .12);
    color: var(--text);
    font-size: .8rem;
    font-weight: 600;
}
</style>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
$(function () {
    // The grid is paged: use the DataTable so ticked rows on other pages count too.
    function tplBoxes(options) {
        return templateTable ? templateTable.$('.tpl-select', options) : $('.tpl-select');
    }
    function updateBulkCount() {
        var n = tplBoxes().filter(':checked').length;
        $('#bulkSelectedCount').text(n);
        $('#btnBulkDeleteTemplates').prop('disabled', n === 0);
    }
    $(document).on('change', '.tpl-select', updateBulkCount);
    $('#tplSelectAll').on('change', function () {
        tplBoxes({ search: 'applied' }).prop('checked', this.checked);
        updateBulkCount();
    });
    $('#btnBulkDeleteTemplates').on('click', function () {
        var ids = tplBoxes().filter(':checked').map(function () { return this.value; }).get();
        var restoring = $(this).data('action') === 'bulk-restore';
        if (!ids.length) {
            return;
        }
        APP.confirm({
            title: restoring ? 'Restore templates' : 'Delete templates',
            text: restoring
                ? ids.length + ' template(s) will be restored.'
                : ids.length + ' template(s) will be deleted. You can restore them later from Deleted templates.',
            confirmText: restoring ? 'Restore' : 'Delete'
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }
            var $btn = $('#btnBulkDeleteTemplates');
            var csrf = $('meta[name="csrf-token"]').attr('content') || '';
            var batchSize = 25;
            var doneTotal = 0;
            var position = 0;
            var action = $btn.data('action');

            function finish(message, ok) {
                APP.toast(message, ok ? 'success' : 'error');
                if (doneTotal > 0) {
                    setTimeout(function () { location.reload(); }, 1200);
                } else {
                    updateBulkCount();
                }
            }

            function sendNext() {
                if (position >= ids.length) {
                    finish(doneTotal + ' template(s) done.', true);
                    return;
                }
                $.ajax({
                    url: APP.baseUrl + '/templates/' + action,
                    method: 'POST',
                    data: { ids: ids.slice(position, position + batchSize) },
                    headers: { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    dataType: 'json',
                    timeout: 120000,
                    beforeSend: function () { $btn.prop('disabled', true); },
                    success: function (res) {
                        if (!(res && res.success)) {
                            finish((res && res.message) || 'Could not finish', false);
                            return;
                        }
                        doneTotal += parseInt((res.data && res.data.count) || 0, 10);
                        position += batchSize;
                        sendNext();
                    },
                    error: function (xhr) {
                        var res = xhr.responseJSON || {};
                        finish((res.message || 'Could not finish') + ' (' + doneTotal + ' done before this)', false);
                    }
                });
            }

            sendNext();
        });
    });

    $('#btnMigrateTemplates').on('click', function () {
        var $btn = $(this);
        APP.confirm({
            title: 'Move old templates',
            text: 'Approved templates from the old account will be submitted again to the current account. Meta must approve them before you can send.',
            confirmText: 'Submit to Meta'
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }
            var csrf = $('meta[name="csrf-token"]').attr('content') || '';
            $.ajax({
                url: APP.baseUrl + '/templates/migrate-old',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                dataType: 'json',
                timeout: 300000,
                beforeSend: function () {
                    $btn.prop('disabled', true);
                },
                complete: function () {
                    $btn.prop('disabled', false);
                },
                success: function (res) {
                    APP.toast(res.message || 'Done', res.success ? 'success' : 'error');
                    if (res.success) {
                        setTimeout(function () { location.reload(); }, 2500);
                    }
                },
                error: function (xhr) {
                    var res = xhr.responseJSON || {};
                    APP.toast(res.message || 'Could not move templates', 'error');
                }
            });
        });
    });

    var templateTable = null;
    var $cardItems = $('.template-card-item');
    var $cardView = $('#templateCardView');
    var $gridView = $('#templateGridView');
    var $emptyState = $('#templateEmptyState');
    var $visibleCount = $('#templateVisibleCount');
    var $activeFilters = $('#templateActiveFilters');
    var activeView = localStorage.getItem('templatesViewMode') || 'card';

    if ($.fn.DataTable && $('#templatesTable').length) {
        templateTable = $('#templatesTable').DataTable({
            pageLength: 10,
            order: [],
            columnDefs: [{ targets: 'no-sort', orderable: false }],
            dom: 'rt<"d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mt-3"lip>'
        });
    }

    function getFilters() {
        return {
            search: ($('#templateSearch').val() || '').toString().trim().toLowerCase(),
            status: ($('#templateStatusFilter').val() || '').toString().trim().toLowerCase(),
            category: ($('#templateCategoryFilter').val() || '').toString().trim().toLowerCase(),
            language: ($('#templateLanguageFilter').val() || '').toString().trim().toLowerCase()
        };
    }

    function renderFilterChips(filters) {
        var chips = [];

        if (filters.search) {
            chips.push('<span class="template-filter-chip">Search: ' + $('<div>').text(filters.search).html() + '</span>');
        }
        if (filters.status) {
            chips.push('<span class="template-filter-chip">Status: ' + $('<div>').text(filters.status).html() + '</span>');
        }
        if (filters.category) {
            chips.push('<span class="template-filter-chip">Category: ' + $('<div>').text(filters.category).html() + '</span>');
        }
        if (filters.language) {
            chips.push('<span class="template-filter-chip">Language: ' + $('<div>').text(filters.language).html() + '</span>');
        }

        $activeFilters.html(chips.join(''));
    }

    function matchesFilters(filters, rowData) {
        if (filters.search && rowData.search.indexOf(filters.search) === -1) {
            return false;
        }
        if (filters.status && rowData.status !== filters.status) {
            return false;
        }
        if (filters.category && rowData.category !== filters.category) {
            return false;
        }
        if (filters.language && rowData.language !== filters.language) {
            return false;
        }

        return true;
    }

    function updateVisibleState(count) {
        $visibleCount.text(count);
        $emptyState.toggleClass('d-none', count > 0);
    }

    function applyCardFilters(filters) {
        var visibleCount = 0;

        $cardItems.each(function () {
            var $item = $(this);
            var isMatch = matchesFilters(filters, {
                search: ($item.data('search') || '').toString(),
                status: ($item.data('status') || '').toString(),
                category: ($item.data('category') || '').toString(),
                language: ($item.data('language') || '').toString()
            });

            $item.toggleClass('d-none', !isMatch);
            if (isMatch) {
                visibleCount++;
            }
        });

        return visibleCount;
    }

    function applyGridFilters(filters) {
        if (!templateTable) {
            return applyCardFilters(filters);
        }

        $.fn.dataTable.ext.search = $.fn.dataTable.ext.search || [];
        $.fn.dataTable.ext.search = $.grep($.fn.dataTable.ext.search, function (fn) {
            return !fn._templatesFilter;
        });

        var tableFilter = function (settings, data, dataIndex) {
            if (settings.nTable !== $('#templatesTable').get(0)) {
                return true;
            }

            var rowNode = templateTable.row(dataIndex).node();
            var $row = $(rowNode);

            return matchesFilters(filters, {
                search: ($row.data('search') || '').toString(),
                status: ($row.data('status') || '').toString(),
                category: ($row.data('category') || '').toString(),
                language: ($row.data('language') || '').toString()
            });
        };
        tableFilter._templatesFilter = true;

        $.fn.dataTable.ext.search.push(tableFilter);
        templateTable.draw();

        return templateTable.rows({ filter: 'applied' }).count();
    }

    function setView(view) {
        activeView = view === 'grid' ? 'grid' : 'card';
        localStorage.setItem('templatesViewMode', activeView);

        $('.template-view-toggle').each(function () {
            var $btn = $(this);
            var isActive = $btn.data('view') === activeView;
            $btn.toggleClass('active btn-wa', isActive);
            $btn.toggleClass('btn-outline-secondary', !isActive);
        });

        $cardView.toggleClass('d-none', activeView !== 'card');
        $gridView.toggleClass('d-none', activeView !== 'grid');
    }

    function applyFilters() {
        var filters = getFilters();
        var visibleCount = applyCardFilters(filters);

        if (templateTable) {
            applyGridFilters(filters);
            if (activeView === 'grid') {
                visibleCount = templateTable.rows({ filter: 'applied' }).count();
            }
        }

        renderFilterChips(filters);
        updateVisibleState(visibleCount);
    }

    function resetFilters() {
        $('#templateSearch').val('');
        $('#templateStatusFilter').val('');
        $('#templateCategoryFilter').val('');
        $('#templateLanguageFilter').val('');
        applyFilters();
    }

    $('.template-view-toggle').on('click', function () {
        setView($(this).data('view'));
        applyFilters();
    });

    $('#templateSearch').on('input', applyFilters);
    $('#templateStatusFilter, #templateCategoryFilter, #templateLanguageFilter').on('change', applyFilters);
    $('#templateResetFilters, #templateResetEmptyState').on('click', resetFilters);

    // Click on KPI status count cards to filter templates
    $(document).on('click', '.js-tpl-status-filter', function () {
        var status = ($(this).data('status') || '').toString().toLowerCase();
        var current = ($('#templateStatusFilter').val() || '').toString().toLowerCase();
        if (current === status && status !== '') {
            $('#templateStatusFilter').val('').trigger('change');
        } else {
            $('#templateStatusFilter').val(status).trigger('change');
        }
    });

    function syncStatusCardActive() {
        var current = ($('#templateStatusFilter').val() || '').toString().toLowerCase();
        $('.js-tpl-status-filter').each(function () {
            var st = ($(this).data('status') || '').toString().toLowerCase();
            var isActive = (current === st) || (current === '' && st === '');
            $(this).toggleClass('is-active', isActive);
        });
    }

    $('#templateStatusFilter').on('change', syncStatusCardActive);

    setView(activeView);
    applyFilters();
    syncStatusCardActive();

    // Auto-sync from Meta/External every time this screen opens.
    (function autoSyncOnOpen() {
        var $root = $('#templatesPageRoot');
        if ($root.data('auto-sync') != 1 && $root.data('auto-sync') !== '1') {
            return;
        }

        // After a reload triggered by sync, skip one pass to avoid a loop.
        var skipKey = 'templates_skip_auto_sync_once';
        if (sessionStorage.getItem(skipKey) === '1') {
            sessionStorage.removeItem(skipKey);
            return;
        }

        var $btn = $('#btnSyncTemplates');
        var originalHtml = $btn.length ? $btn.html() : '';
        if ($btn.length) {
            $btn.prop('disabled', true)
                .html('<i class="fas fa-sync fa-spin me-1"></i> Syncing…');
        }

        var csrf = $('meta[name="csrf-token"]').attr('content') || '';
        $.ajax({
            url: APP.baseUrl + '/templates/sync',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            dataType: 'json',
            timeout: 60000
        }).done(function (res) {
            if (!(res && res.success)) {
                if (window.APP && APP.toast) {
                    APP.toast((res && res.message) || 'Template sync failed', 'error');
                }
                return;
            }

            var d = res.data || {};
            var changed = (parseInt(d.inserted || 0, 10) > 0)
                || (parseInt(d.updated || 0, 10) > 0)
                || (parseInt(d.disabled || 0, 10) > 0)
                || (parseInt(d.synced || 0, 10) > 0);

            if (changed) {
                sessionStorage.setItem(skipKey, '1');
                if (window.APP && APP.toast) {
                    APP.toast(res.message || 'Templates synced', 'success');
                }
                location.reload();
                return;
            }

            if (window.APP && APP.toast) {
                APP.toast(res.message || 'Templates already up to date', 'success');
            }
        }).fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.message)
                || 'Could not auto-sync templates';
            if (window.APP && APP.toast) {
                APP.toast(msg, 'error');
            }
        }).always(function () {
            if ($btn.length && !sessionStorage.getItem(skipKey)) {
                $btn.prop('disabled', false).html(originalHtml);
            }
        });
    })();

    $('.btn-preview-tpl').on('click', function () {
        var $b = $(this);
        $('#tplPreviewTitle').text($b.data('name'));
        $('#tplPreviewHeader').html(
            APP.templateHeaderPreviewHtml($b.data('header-type'), $b.data('header'))
        );
        $('#tplPreviewBody').text($b.data('body') || '');
        $('#tplPreviewFooter').text($b.data('footer') || '');
        if (window.APP && typeof APP.showModal === 'function') {
            APP.showModal('#tplPreviewModal');
        } else if (window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('tplPreviewModal')).show();
        }
    });

    function showSendTestModal(defs, meta) {
        $('#tplSendTestId').val(meta.id);
        $('#tplSendTestName').text(meta.name + ' (' + (meta.language || '') + ')');
        $('#tplSendTestError').addClass('d-none').text('');
        var $vars = $('#tplSendTestVars').empty();
        (defs || []).forEach(function (def) {
            var key = def.key || '';
            var label = def.label || ('Variable {{' + key + '}}');
            var example = def.example || '';
            $vars.append(
                '<div class="mb-2">' +
                '<label class="form-label">' + $('<div>').text(label).html() + '</label>' +
                '<input type="text" class="form-control tpl-send-var" data-key="' + $('<div>').text(key).html() + '" placeholder="' + $('<div>').text(example || ('{{' + key + '}}')).html() + '">' +
                '</div>'
            );
        });
        if (window.APP && typeof APP.showModal === 'function') {
            APP.showModal('#tplSendTestModal');
        } else if (window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('tplSendTestModal')).show();
        }
    }

    $(document).on('click', '.btn-send-test-tpl', function () {
        var $b = $(this);
        var status = ($b.data('status') || '').toString().toUpperCase();
        if (status && status !== 'APPROVED') {
            APP.toast('Only APPROVED templates can be sent. Current status: ' + status, 'error');
            return;
        }
        var id = $b.data('id');
        $.getJSON(APP.baseUrl + '/templates/' + id + '/preview')
            .done(function (res) {
                var defs = (res && res.data && res.data.variable_definitions) ? res.data.variable_definitions : [];
                defs = defs.map(function (d) {
                    if (!d.label) {
                        d.label = 'Variable {{' + (d.key || '') + '}}';
                    }
                    return d;
                });
                showSendTestModal(defs, {
                    id: id,
                    name: $b.data('name'),
                    language: $b.data('language')
                });
            })
            .fail(function () {
                showSendTestModal([], {
                    id: id,
                    name: $b.data('name'),
                    language: $b.data('language')
                });
            });
    });

    $('#tplSendTestSubmit').on('click', function () {
        var id = $('#tplSendTestId').val();
        var to = ($('#tplSendTestTo').val() || '').toString().trim();
        var vars = {};
        $('.tpl-send-var').each(function () {
            vars[$(this).data('key')] = ($(this).val() || '').toString().trim();
        });
        var $err = $('#tplSendTestError').addClass('d-none');
        if (!to) {
            $err.removeClass('d-none').text('Recipient phone number is required.');
            return;
        }
        var csrf = $('meta[name="csrf-token"]').attr('content') || '';
        var $btn = $(this).prop('disabled', true);
        $.ajax({
            url: APP.baseUrl + '/templates/' + id + '/send-test',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify({ to: to, variables: vars })
        }).done(function (res) {
            if (res && res.success) {
                if (window.APP && APP.toast) {
                    APP.toast(res.message || 'Test sent', 'success');
                }
                if (window.bootstrap) {
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('tplSendTestModal')).hide();
                }
            } else {
                $err.removeClass('d-none').text((res && res.message) || 'Send failed');
            }
        }).fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Send failed';
            $err.removeClass('d-none').text(msg);
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });
});
</script>
<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
.js-tpl-status-filter {
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}
.js-tpl-status-filter:hover {
    transform: translateY(-2px);
}
.js-tpl-status-filter.is-active {
    box-shadow: 0 0 0 2px var(--bs-primary, #0284c7) !important;
}

/* Template cards */
.tpl-card { position: relative; height: 100%; display: flex; flex-direction: column; gap: 0.85rem; padding: 1rem 1.1rem 0.9rem; background: var(--card-bg, #fff); border: 1px solid var(--border, #e4e7ec); border-radius: 14px; overflow: hidden; transition: box-shadow 0.15s ease, transform 0.15s ease, border-color 0.15s ease; }
.tpl-card::before { content: ""; position: absolute; inset: 0 auto 0 0; width: 4px; background: #98a2b3; }
.tpl-card.is-approved::before { background: #12b76a; }
.tpl-card.is-pending::before { background: #f79009; }
.tpl-card.is-rejected::before { background: #f04438; }
.tpl-card.is-disabled::before, .tpl-card.is-paused::before { background: #667085; }
.tpl-card:hover { box-shadow: 0 10px 28px rgba(16, 24, 40, 0.1); transform: translateY(-2px); border-color: rgba(16, 24, 40, 0.16); }
.tpl-card-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 0.75rem; }
.tpl-card-title { min-width: 0; }
.tpl-card-title h3 { margin: 0 0 0.4rem; font-size: 0.98rem; font-weight: 700; line-height: 1.25; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.tpl-chips { display: flex; flex-wrap: wrap; gap: 0.35rem; }
.tpl-chip { display: inline-flex; align-items: center; gap: 0.3rem; padding: 0.12rem 0.5rem; border-radius: 999px; background: #f2f4f7; color: #475467; font-size: 0.72rem; font-weight: 600; }
.tpl-chip i { font-size: 0.68rem; color: #98a2b3; }
.tpl-preview { flex: 1 1 auto; padding: 0.8rem; border-radius: 12px; background: #e9efe9 linear-gradient(180deg, #e7efe7, #dfe9df); }
.tpl-bubble { position: relative; max-width: 100%; padding: 0.55rem 0.7rem 0.6rem; border-radius: 0 10px 10px 10px; background: #fff; box-shadow: 0 1px 1px rgba(16, 24, 40, 0.12); font-size: 0.82rem; color: #101828; }
.tpl-bubble::before { content: ""; position: absolute; top: 0; left: -6px; border: 6px solid transparent; border-top-color: #fff; border-right-color: #fff; }
.tpl-bubble-header { margin-bottom: 0.3rem; font-weight: 700; }
.tpl-media { display: flex; align-items: center; justify-content: center; gap: 0.4rem; margin-bottom: 0.4rem; padding: 0.9rem 0; border-radius: 8px; background: #eef1f4; color: #667085; font-size: 0.78rem; font-weight: 600; }
.tpl-bubble-body { margin: 0; white-space: pre-wrap; word-break: break-word; line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 5; -webkit-box-orient: vertical; overflow: hidden; }
.tpl-bubble-footer { margin-top: 0.35rem; font-size: 0.72rem; color: #667085; }
.tpl-synced { font-size: 0.74rem; color: #98a2b3; }
.tpl-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 0.4rem; padding-top: 0.75rem; border-top: 1px solid var(--border, #eaecf0); }
@media (prefers-reduced-motion: reduce) { .tpl-card { transition: none; } .tpl-card:hover { transform: none; } }
</style>
<?= $this->endSection() ?>
