<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$canSend   = function_exists('can') && can('chat.send');
$canAssign = function_exists('can') && can('chat.assign');
$canClose  = function_exists('can') && can('chat.close');
$agentList = [];
foreach ($agents ?? [] as $agent) {
    $agentList[] = ['id' => (int) $agent['id'], 'name' => (string) $agent['name']];
}
?>
<div class="em-inbox" id="emInbox"
     data-contact-id="<?= esc((string) ((int) ($contactId ?? 0) ?: ''), 'attr') ?>"
     data-user-id="<?= esc((string) (session('user_id') ?? ''), 'attr') ?>"
     data-can-send="<?= $canSend ? '1' : '0' ?>"
     data-can-assign="<?= $canAssign ? '1' : '0' ?>"
     data-can-close="<?= $canClose ? '1' : '0' ?>"
     data-agents="<?= esc(json_encode($agentList), 'attr') ?>">

    <aside class="em-list-pane">
        <div class="em-list-head">
            <div class="d-flex align-items-center justify-content-between gap-2">
                <div class="min-w-0">
                    <div class="em-title"><i class="fas fa-envelope me-2"></i>Email Inbox</div>
                    <div class="small text-muted">Replies to your email campaigns</div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="emRefresh" title="Refresh"><i class="fas fa-sync-alt"></i></button>
            </div>
            <div class="input-group input-group-sm mt-2">
                <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                <input type="search" class="form-control" id="emSearch" placeholder="Search name or email" maxlength="100" aria-label="Search emails">
            </div>
            <div class="em-tabs mt-2" role="tablist">
                <button type="button" class="em-tab is-active" data-status="open">Open</button>
                <button type="button" class="em-tab" data-status="pending">Pending</button>
                <button type="button" class="em-tab" data-status="resolved">Resolved</button>
                <button type="button" class="em-tab" data-status="all">All</button>
            </div>
            <div class="d-flex align-items-center justify-content-between gap-2 mt-2">
                <div class="form-check form-switch small mb-0">
                    <input class="form-check-input" type="checkbox" id="emUnread">
                    <label class="form-check-label" for="emUnread">Unread only</label>
                </div>
                <select class="form-select form-select-sm w-auto" id="emAssigned" aria-label="Filter by agent">
                    <option value="">Everyone</option>
                    <option value="me">Assigned to me</option>
                    <option value="unassigned">Unassigned</option>
                </select>
            </div>
        </div>
        <div class="em-list" id="emList" role="list"></div>
        <div class="em-list-foot d-none" id="emMoreWrap">
            <button type="button" class="btn btn-sm btn-outline-secondary w-100" id="emMore">Load more</button>
        </div>
    </aside>

    <section class="em-read-pane" id="emRead">
        <div class="em-empty" id="emEmpty">
            <div class="em-empty-icon"><i class="fas fa-envelope-open-text"></i></div>
            <div class="fw-semibold">Select an email to read</div>
            <div class="small text-muted">Customers' replies to your campaigns show here. Answer them by email from this screen.</div>
        </div>

        <div class="em-thread-wrap d-none" id="emThreadWrap">
            <header class="em-read-head">
                <div class="d-flex align-items-start gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary em-back" id="emBack" title="Back to list"><i class="fas fa-arrow-left"></i></button>
                    <div class="min-w-0 flex-grow-1">
                        <h2 class="em-subject" id="emSubject"></h2>
                        <div class="small text-muted text-truncate" id="emWith"></div>
                    </div>
                    <span class="badge border" id="emStatusBadge"></span>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                    <?php if ($canAssign): ?>
                    <select class="form-select form-select-sm w-auto" id="emAssign" aria-label="Assign to agent">
                        <option value="">Unassigned</option>
                        <?php foreach ($agentList as $agent): ?>
                        <option value="<?= (int) $agent['id'] ?>"><?= esc($agent['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php endif; ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="emMarkUnread"><i class="fas fa-envelope me-1"></i>Mark as unread</button>
                    <?php if ($canClose): ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-em-status="pending"><i class="fas fa-clock me-1"></i>Pending</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-em-status="open"><i class="fas fa-envelope-open me-1"></i>Reopen</button>
                    <button type="button" class="btn btn-sm btn-wa" data-em-status="resolved"><i class="fas fa-check me-1"></i>Resolve</button>
                    <?php endif; ?>
                </div>
            </header>

            <div class="em-thread" id="emThread" aria-live="polite"></div>

            <?php if ($canSend): ?>
            <form class="em-compose" id="emCompose" novalidate>
                <div class="em-compose-tabs">
                    <button type="button" class="em-tab is-active" data-mode="reply"><i class="fas fa-reply me-1"></i>Reply</button>
                    <button type="button" class="em-tab" data-mode="note"><i class="fas fa-sticky-note me-1"></i>Internal note</button>
                </div>
                <div class="em-compose-meta small" id="emComposeMeta">
                    <div><span class="text-muted">To:</span> <span id="emTo"></span></div>
                    <div class="text-truncate"><span class="text-muted">Subject:</span> <span id="emReSubject"></span></div>
                </div>
                <label class="visually-hidden" for="emBody">Message</label>
                <div class="em-pick-files" id="emPicked"></div>
                <textarea class="form-control" id="emBody" rows="4" maxlength="20000" placeholder="Write your reply…"></textarea>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2">
                    <div class="d-flex align-items-center gap-2 min-w-0" id="emAttachWrap">
                        <label class="btn btn-sm btn-outline-secondary mb-0" for="emFile" title="Up to 5 files, 10 MB in total"><i class="fas fa-paperclip me-1"></i>Attach</label>
                        <input type="file" id="emFile" class="d-none" multiple
                               accept=".jpg,.jpeg,.png,.webp,.gif,.heic,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.rtf,.txt,.csv,.zip,.mp3,.ogg,.aac,.m4a,.mp4,.3gp">
                        <span class="small text-muted">Up to 5 files, 10 MB</span>
                    </div>
                    <button type="submit" class="btn btn-sm btn-wa ms-auto" id="emSend"><i class="fas fa-paper-plane me-1"></i>Send</button>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </section>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= asset_url('assets/js/email-inbox.js') ?>"></script>
<?= $this->endSection() ?>
