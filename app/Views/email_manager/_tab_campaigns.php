<?php
/** @var list<array<string,mixed>> $campaigns */
/** @var list<array<string,mixed>> $builders */
/** @var list<array<string,mixed>> $customerGroups */
/** @var bool $canSend */
/** @var bool $isCheerio */
$campaigns = $campaigns ?? [];
$builders = $builders ?? [];
$customerGroups = $customerGroups ?? [];
$canSend = ! empty($canSend);
$isCheerio = ! empty($isCheerio);
?>
<?php // Open on every page load; the close button and New Campaign button toggle it. ?>
<div class="collapse show" id="campFormWrap">
    <div class="card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between gap-2">
            <div>
                <h6 class="mb-0 fw-bold text-dark" id="campFormTitle">New Campaign</h6>
                <small class="text-muted">Fill the three steps below and save it as a draft.</small>
            </div>
            <button type="button" class="btn-close ms-auto flex-shrink-0" data-bs-toggle="collapse" data-bs-target="#campFormWrap" aria-label="Close"></button>
        </div>
        <div class="card-body p-3">
            <?php if (! $canSend): ?>
                <div class="alert alert-warning py-2 small mb-0">Permission <code>emails.send</code> is required to create campaigns.</div>
            <?php else: ?>
            <form id="campaignForm" class="em-form">
                <input type="hidden" name="id" id="camp_id" value="">

                <?php // Top to bottom, the order a user thinks in: what it is, who gets it, what it says. ?>
                <div class="em-section">
                    <h6 class="em-step"><span>1</span> Campaign details</h6>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1" for="camp_name">Campaign Name</label>
                            <input type="text" name="name" id="camp_name" class="form-control form-control-sm" placeholder="e.g. Diwali Offer 2026" required>
                            <div class="form-text em-help">Only you see this name.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1" for="camp_subject">Email Subject</label>
                            <input type="text" name="subject" id="camp_subject" class="form-control form-control-sm" placeholder="e.g. Special 30% Off on All Services" required>
                            <div class="form-text em-help">The subject line your customers see.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1" for="camp_builder">Start from a template (optional)</label>
                            <select name="builder_id" id="camp_builder" class="form-select form-select-sm">
                                <option value="">— Write Custom HTML —</option>
                                <?php foreach ($builders as $b): ?>
                                    <option value="<?= (int) $b['id'] ?>"
                                        data-cheerio="<?= esc($b['cheerio_builder_id'] ?? '', 'attr') ?>">
                                        <?= esc($b['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($isCheerio): ?>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1" for="camp_cheerio_id">External Builder ID</label>
                            <input type="text" name="cheerio_builder_id" id="camp_cheerio_id" class="form-control form-control-sm">
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="em-section">
                    <h6 class="em-step"><span>2</span> Who should get it</h6>
                    <div class="row g-3">
                        <div class="col-md-5<?= $isCheerio ? '' : ' d-none' ?>">
                            <label class="form-label small fw-semibold mb-1" for="camp_mode">Send Mode</label>
                            <select name="mode" id="camp_mode" class="form-select form-select-sm">
                                <option value="recipients">Direct Email Recipients List</option>
                                <?php if ($isCheerio): ?>
                                <option value="label">External Target Label</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-md-7" id="campAudienceGroupWrap">
                            <label class="form-label small fw-semibold mb-1" for="campGroupSelect">Add a customer group</label>
                            <div class="input-group input-group-sm">
                                <select id="campGroupSelect" class="form-select form-select-sm">
                                    <option value="">— Select Customer Group / Tag —</option>
                                    <?php foreach ($customerGroups as $cg): ?>
                                        <option value="<?= (int) $cg['id'] ?>">
                                            <?= esc($cg['name']) ?> (<?= (int) ($cg['contact_count'] ?? 0) ?> contacts)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" class="btn btn-wa btn-sm px-3" id="btnLoadGroupEmails">
                                    <i class="fas fa-user-plus me-1"></i> Add
                                </button>
                            </div>
                            <div class="text-muted em-help mt-1" id="groupSelectStatus">Pick a group and press Add. Unsubscribed people are left out.</div>
                        </div>
                        <div class="col-12" id="campRecipientsWrap">
                            <label class="form-label small fw-semibold mb-1" for="camp_recipients">Email addresses</label>
                            <textarea name="recipients" id="camp_recipients" class="form-control form-control-sm" rows="3" placeholder="alex@example.com, john@example.com"></textarea>
                            <div class="form-text em-help">Type or paste addresses, separated by a comma or a new line.</div>
                        </div>
                        <div class="col-12 d-none" id="campLabelWrap">
                            <label class="form-label small fw-semibold mb-1" for="camp_label">External Label Name</label>
                            <input type="text" name="label_name" id="camp_label" class="form-control form-control-sm">
                        </div>
                    </div>
                </div>

                <div class="em-section">
                    <h6 class="em-step"><span>3</span> Email message</h6>
                    <div class="row g-3">
                        <div class="col-12">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-1 mb-1">
                                <label class="form-label small fw-semibold mb-0" for="camp_html">Email Content</label>
                                <span class="text-muted em-help">Tags: <code>{{name}}</code> <code>{{unsubscribe_url}}</code></span>
                            </div>
                            <textarea name="html_content" id="camp_html" class="form-control form-control-sm font-monospace" rows="6" placeholder="<p>Hello {{name}}, welcome to our newsletter!</p>" data-email-editor data-email-subject="#camp_subject" data-editor-height="220"></textarea>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold mb-1" for="camp_attachment">
                                <i class="fas fa-paperclip text-muted me-1"></i> Attachment (optional)
                            </label>
                            <input type="file" name="attachment" id="camp_attachment" class="form-control form-control-sm"
                                   accept=".pdf,.jpg,.jpeg,.png,.webp,.xlsx,.csv,.docx">
                            <div id="camp_current_attachment" class="d-none">
                                <div class="mt-1 p-2 rounded-2 bg-light border small d-flex align-items-center justify-content-between">
                                    <span class="text-truncate me-2"><i class="fas fa-file-pdf text-danger me-1"></i> <strong id="camp_att_name"></strong></span>
                                    <button type="button" class="btn btn-xs btn-outline-danger" id="camp_remove_att_btn" title="Remove attachment">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                            </div>
                            <input type="hidden" name="remove_attachment" id="camp_remove_attachment" value="0">
                            <div class="form-text em-help">PDF, image, Excel, CSV or Word, up to 5MB. Without a file, the template's attachment is sent.</div>
                        </div>
                    </div>
                </div>

                <div class="d-flex gap-2 justify-content-end align-items-center flex-wrap">
                    <span class="text-muted em-help me-auto">Save the draft, then press Send in the list below.</span>
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3" id="campReset"><i class="fas fa-undo me-1"></i> Reset</button>
                    <button type="submit" class="btn btn-wa btn-sm px-3"><i class="fas fa-save me-1"></i> Save Draft</button>
                </div>
                <div class="em-msg mt-2 small" id="campMsg"></div>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Campaigns List -->
<div class="card border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between gap-2">
        <div>
            <h6 class="mb-0 fw-bold text-dark">Your Campaigns</h6>
            <small class="text-muted">Press View to see who received, opened or bounced.</small>
        </div>
        <div class="d-flex align-items-center gap-2 ms-auto flex-shrink-0">
            <span class="badge bg-secondary-subtle text-secondary" id="emCampaignsCount"></span>
            <a href="<?= site_url('campaigns?channel=email') ?>" class="btn btn-outline-secondary btn-xs">
                <i class="fas fa-external-link-alt me-1"></i> Broadcast Hub
            </a>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 em-table w-100" id="emCampaignsTable"
                   data-url="<?= site_url('email-manager/campaigns-data') ?>"
                   data-empty-text="No campaigns yet. Write your first one above and save it as a draft.">
                <thead class="table-light">
                    <tr>
                        <th>Campaign</th>
                        <th>Created</th>
                        <th class="text-center">Contact</th>
                        <th>Status</th>
                        <th class="text-center ec-sent">Sent</th>
                        <th class="text-center ec-delivered">Delivered</th>
                        <th class="text-center ec-skipped" title="Chosen but not mailed: bounced earlier, unsubscribed or invalid address">Skipped</th>
                        <th class="text-center ec-bounced">Bounced</th>
                        <th class="text-center ec-failed">Failed</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>
