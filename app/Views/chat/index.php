<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<style>
/* Legacy overrides kept as backup; primary layout in app.css (.chat-page-active) */
.chat-page{display:flex;flex-direction:column;height:100%;min-height:0}
.chat-page .chat-layout{flex:1;height:auto;min-height:0}
.chat-webhook-banner{flex-shrink:0}
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$preContact = $selectedContact ?? $contact ?? null;
$preId = $preContact['id'] ?? ($contact_id ?? null);
$canAssign = function_exists('can') && can('chat.assign');
$canClose  = function_exists('can') && can('chat.close');
$canSend   = function_exists('can') && can('chat.send');
$inboxChannel = strtolower((string) ($inboxChannel ?? 'whatsapp'));
$inboxTitle = (string) ($inboxTitle ?? (setting('business_phone', 'WhatsApp Inbox') ?? 'WhatsApp Inbox'));
$inboxSubtitle = (string) ($inboxSubtitle ?? 'WABA Number');
?>
<div class="chat-page">
    <?php if (empty($webhookReady)): ?>
    <div class="alert alert-warning border-0 rounded-0 mb-0 py-2 px-3 small chat-webhook-banner">
        <strong>Not seeing inbound messages?</strong>
        Complete Settings → Webhooks (Verify Token + public URL + <?= esc(function_exists('whatsapp_provider_short') ? whatsapp_provider_short() : (($whatsappProvider ?? 'cheerio') === 'meta' ? 'Meta' : 'External')) ?>).
        <a href="<?= site_url('settings') ?>#tabWebhooks" class="alert-link ms-1">Open webhook setup</a>
    </div>
    <?php endif; ?>
<div id="chatLayout" class="chat-layout<?= $preId ? ' chat-thread-open' : '' ?>"
     data-contact-id="<?= esc((string) ($preId ?? ''), 'attr') ?>"
     data-contact-name="<?= esc($preContact['name'] ?? '', 'attr') ?>"
     data-contact-mobile="<?= esc($preContact['mobile'] ?? '', 'attr') ?>"
     data-current-user-id="<?= esc((string) (session('user_id') ?? ''), 'attr') ?>"
     data-channel="<?= esc($inboxChannel, 'attr') ?>">
    <aside class="chat-sidebar">
        <div class="chat-sidebar-header">
            <h2 class="chat-title">Live Chat</h2>
            <div class="chat-inbox-shell">
                <div class="chat-inbox-topline">
                    <div class="chat-inbox-identity">
                        <div class="chat-inbox-number"><?= esc($inboxTitle) ?></div>
                        <div class="chat-inbox-label"><?= esc($inboxSubtitle) ?></div>
                    </div>
                    <div class="chat-inbox-actions">
                        <a href="<?= site_url('contacts/create') ?>" class="chat-icon-btn" title="Add contact" aria-label="Add contact"><i class="fas fa-plus"></i></a>
                        <button type="button" class="chat-icon-btn" id="btnInboxFilters" title="Filters" aria-label="Filters"><i class="fas fa-filter"></i></button>
                        <button type="button" class="chat-icon-btn" id="btnOldChatsToggle" title="Show old chats first" aria-label="Show old chats first"><i class="fas fa-arrow-down-wide-short"></i></button>
                        <div class="dropdown">
                            <button type="button" class="chat-icon-btn" data-bs-toggle="dropdown" aria-expanded="false" title="Menu" aria-label="Menu"><i class="fas fa-ellipsis-v"></i></button>
                            <div class="dropdown-menu dropdown-menu-end chat-menu-dropdown">
                                <button type="button" class="dropdown-item" id="btnExportReport">Export Report</button>
                                <button type="button" class="dropdown-item" id="btnExportFormMessages">Export Form Messages</button>
                                <?php if (can('contacts.export') || can('contacts.import')): ?><div class="dropdown-divider"></div><?php endif; ?>
                                <?php if (can('contacts.export')): ?>
                                    <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#chatExportModal"><i class="fas fa-file-export me-2 text-muted"></i>Export / backup chats…</button>
                                <?php endif; ?>
                                <?php if (can('contacts.import')): ?>
                                    <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#chatImportModal"><i class="fas fa-file-import me-2 text-muted"></i>Import / restore chats…</button>
                                <?php endif; ?>
                                <a class="dropdown-item" href="<?= site_url('guide/local') ?>">Read help article</a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="chat-search chat-search-combo">
                    <div class="chat-search-type">Name/Phone <i class="fas fa-chevron-down ms-1"></i></div>
                    <div class="chat-search-input-wrap">
                        <i class="fas fa-search"></i>
                        <input type="search" id="chatSearch" class="form-control form-control-sm" placeholder="Search by name or phone">
                    </div>
                </div>
                <div class="chat-sidebar-meta chat-sidebar-meta-compact">
                    <div class="dropdown">
                        <button type="button" class="chat-scope-btn" id="chatScopeButton" data-bs-toggle="dropdown" aria-expanded="false">
                            <span id="chatSidebarAllCount">All Chats (0)</span>
                            <i class="fas fa-chevron-down"></i>
                        </button>
                        <div class="dropdown-menu chat-scope-dropdown">
                            <button type="button" class="dropdown-item active" data-scope="all">All Chats</button>
                            <button type="button" class="dropdown-item" data-scope="open">Open</button>
                            <button type="button" class="dropdown-item" data-scope="pending">Pending</button>
                            <button type="button" class="dropdown-item" data-scope="chatbot">Chatbot</button>
                            <button type="button" class="dropdown-item" data-scope="intervened">Intervened</button>
                            <button type="button" class="dropdown-item" data-scope="resolved">Resolved</button>
                            <button type="button" class="dropdown-item" data-scope="active">Active (24h)</button>
                            <button type="button" class="dropdown-item" data-scope="expired">Expired</button>
                            <button type="button" class="dropdown-item" data-scope="unassigned">Unassigned</button>
                            <button type="button" class="dropdown-item" data-scope="assigned">Assigned to Agents</button>
                            <button type="button" class="dropdown-item" data-scope="frt_exceeded">FRT Exceeded</button>
                            <button type="button" class="dropdown-item" data-scope="ctwa">CTWA</button>
                            <button type="button" class="dropdown-item" data-scope="unread">Unread</button>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <select id="chatLimitSelect" class="form-select form-select-sm chat-limit-select" title="Chats to show" aria-label="Chats limit">
                            <option value="50">50</option>
                            <option value="100">100</option>
                            <option value="500">500</option>
                            <option value="1000">1000</option>
                            <option value="all">All</option>
                        </select>
                        <label class="chat-unread-toggle">
                            <span id="chatSidebarUnreadCount">Unread 0</span>
                            <input type="checkbox" id="chatUnreadToggle">
                            <span class="chat-unread-toggle-ui"></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>
        <div class="chat-inbox-filters">
            <button type="button" class="btn btn-sm btn-outline-secondary chat-status-filter" data-status="open">Open</button>
            <button type="button" class="btn btn-sm btn-outline-secondary chat-status-filter" data-status="pending">Pending</button>
            <button type="button" class="btn btn-sm btn-outline-secondary chat-status-filter" data-status="chatbot">Bot</button>
            <button type="button" class="btn btn-sm btn-outline-secondary chat-status-filter" data-status="resolved">Resolved</button>
            <button type="button" class="btn btn-sm btn-wa chat-status-filter active" data-status="all">All</button>
        </div>
        <div class="chat-conv-list" id="chatConvList">
            <div class="p-3 text-muted text-center">Loading…</div>
        </div>
    </aside>
    <section class="chat-main">
        <div id="chatMainEmpty" class="chat-empty <?= $preId ? 'd-none' : '' ?>">
            <div class="empty-orb"><i class="fab fa-whatsapp"></i></div>
            <p>Pick a conversation</p>
            <span>Select someone from the left to view messages and reply in the 24-hour window.</span>
        </div>
        <div id="chatMainActive" class="chat-main-active <?= $preId ? '' : 'd-none' ?>" style="<?= $preId ? 'display:flex' : 'display:none' ?>">
            <div class="chat-main-header">
                <button type="button" class="btn-chat-back" id="btnChatBack" aria-label="Back to conversations"><i class="fas fa-arrow-left"></i></button>
                <div class="chat-avatar" id="chatHeaderAvatar">?</div>
                <div class="flex-grow-1 min-w-0">
                    <div class="fw-semibold text-truncate" id="chatHeaderName">Contact</div>
                    <div class="small text-muted text-truncate" id="chatHeaderMobile"></div>
                </div>
                <div class="d-flex align-items-center gap-1 flex-shrink-0">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnChatContact" title="Contact details, groups and attributes">
                        <i class="fas fa-id-card"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnChatNotes" title="Internal notes">
                        <i class="fas fa-sticky-note"></i>
                    </button>
                    <?php if ($canAssign): ?>
                    <select id="chatAssignSelect" class="form-select form-select-sm" style="width:auto;max-width:130px" title="Assign agent">
                        <option value="">Unassigned</option>
                        <?php foreach (($agents ?? []) as $agent): ?>
                            <option value="<?= (int) $agent['id'] ?>"><?= esc($agent['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php endif; ?>
                    <?php if ($canClose): ?>
                    <select id="chatStatusSelect" class="form-select form-select-sm" style="width:auto;max-width:128px" title="Conversation status">
                        <option value="open">Open</option>
                        <option value="pending">Pending</option>
                        <option value="intervened">Intervened</option>
                        <option value="chatbot">Chatbot</option>
                        <option value="resolved">Resolved</option>
                    </select>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnChatClose" title="Resolve conversation">
                        <i class="fas fa-check"></i><span class="d-none d-md-inline ms-1">Resolve</span>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="btnChatReopen" title="Reopen">
                        <i class="fas fa-folder-open"></i>
                    </button>
                    <?php endif; ?>
                    <?php if ($canSend): ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnChatAiSummary" title="AI Summary of Conversation">
                        <i class="fas fa-magic me-1"></i><span class="d-none d-sm-inline">AI Summary</span>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnTemplateReply" title="Template reply">
                        <i class="fas fa-file-alt"></i><span class="d-none d-sm-inline ms-1">Template</span>
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            <div id="chatWindowBanner" class="alert alert-warning py-2 px-3 mb-0 rounded-0 border-0 border-bottom d-none">
                Outside the 24-hour window — send an approved <strong>template</strong> first.
            </div>
            <div id="chatChannelLockBanner" class="alert alert-warning py-2 px-3 mb-0 rounded-0 border-0 border-bottom d-none">
                Outside the 24-hour messaging window for this channel. Wait for the customer to message again.
            </div>
            <div class="chat-notes-panel" id="chatNotesPanel">
                <div id="chatNotesList" class="pb-1"></div>
                <?php if ($canSend || (function_exists('can') && can('chat.view'))): ?>
                <div class="p-2 border-top d-flex gap-2">
                    <input type="text" id="chatNoteInput" class="form-control form-control-sm" placeholder="Add internal note…">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnAddChatNote">Add</button>
                </div>
                <?php endif; ?>
            </div>
            <div class="chat-messages" id="chatMessages"></div>
            <div class="position-relative">
                <div class="emoji-picker" id="emojiPicker">
                    <?php foreach (['😀','😁','😂','😊','😍','👍','🙏','🎉','🔥','✅','❌','👋','💯','🤝','❤️','😎'] as $e): ?>
                        <button type="button"><?= $e ?></button>
                    <?php endforeach; ?>
                </div>
                <div class="quick-reply-menu d-none" id="quickReplyMenu" role="listbox" aria-label="Quick replies"></div>
                <div class="chat-ai-suggestions d-none px-3 py-2 border-top bg-light" id="aiSuggestionsShelf">
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <span class="small fw-bold text-success"><i class="fas fa-magic me-1"></i> AI Suggestions:</span>
                        <button type="button" class="btn-close" id="btnCloseAiSuggestions" style="font-size:0.65rem;" aria-label="Close"></button>
                    </div>
                    <div class="d-flex flex-wrap gap-2" id="aiSuggestionsList"></div>
                </div>
                <?php if ($canSend): ?>
                <div class="chat-composer" id="chatComposer">
                    <div class="chat-edit-bar d-none" id="chatEditBar">
                        <i class="fas fa-pen" aria-hidden="true"></i>
                        <div>
                            <strong id="chatEditTitle">Edit message</strong>
                            <span id="chatEditHint">WhatsApp updates this same message.</span>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCancelEdit">Cancel</button>
                    </div>
                    <div class="chat-composer-free" id="chatComposerFree">
                        <button type="button" class="btn btn-light rounded-circle" id="btnEmoji" title="Emoji"><i class="far fa-smile"></i></button>
                        <button type="button" class="btn btn-light rounded-circle" id="btnAttach" title="Attach"><i class="fas fa-paperclip"></i></button>
                        <button type="button" class="btn btn-light rounded-circle" id="btnQuickReply" title="Quick replies (type /)"><i class="fas fa-bolt"></i></button>
                        <?php if (function_exists('customer_payments_enabled') && customer_payments_enabled()): ?>
                        <button type="button" class="btn btn-light rounded-circle" id="btnPayLink" title="Send a payment link" data-bs-toggle="modal" data-bs-target="#payLinkModal"><i class="fas fa-rupee-sign"></i></button>
                        <?php endif; ?>
                        <?php if (function_exists('is_ai_enabled') && is_ai_enabled()): ?>
                        <button type="button" class="btn btn-light rounded-circle text-primary" id="btnAiSuggest" title="AI Suggest Reply (Gemini Copilot)"><i class="fas fa-magic"></i></button>
                        <?php endif; ?>
                        <input type="file" id="chatFile" class="d-none" accept="image/*,application/pdf,video/*,audio/*">
                        <textarea id="chatInput" class="form-control" rows="1" placeholder="Type a message"></textarea>
                        <button type="button" class="btn btn-wa rounded-circle" id="btnChatSend" title="Send"><i class="fas fa-paper-plane"></i></button>
                    </div>
                    <div class="chat-composer-cta d-none" id="chatComposerTemplateCta">
                        <div class="chat-composer-cta-copy">
                            <strong>24h session closed</strong>
                            <span id="chatComposerLockCopy">Free-form WhatsApp messages need a recent customer reply. Send an approved template instead.</span>
                        </div>
                        <button type="button" class="btn btn-wa btn-sm" id="btnComposerTemplate">
                            <i class="fas fa-file-alt me-1"></i> Send template
                        </button>
                    </div>
                </div>
                <?php else: ?>
                <div class="chat-composer"><span class="text-muted">You do not have permission to send messages.</span></div>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>
</div>

<div class="offcanvas offcanvas-start chat-filter-canvas" tabindex="-1" id="chatFilterCanvas">
    <div class="offcanvas-header">
        <h5 class="offcanvas-title">Filters</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body">
        <div class="chat-filter-group">
            <label class="form-label small fw-semibold">General</label>
            <select class="form-select form-select-sm" id="chatFilterStatusSelect">
                <option value="open">Open</option>
                <option value="pending">Pending</option>
                <option value="chatbot">Chatbot</option>
                <option value="intervened">Intervened</option>
                <option value="resolved">Resolved</option>
                <option value="active">Active (24h window)</option>
                <option value="expired">Expired window</option>
                <option value="frt_exceeded">FRT exceeded</option>
                <option value="ctwa">CTWA ads</option>
                <option value="all">All chats</option>
            </select>
        </div>
        <div class="chat-filter-group">
            <label class="form-label small fw-semibold">Filter by status</label>
            <select class="form-select form-select-sm" id="chatFilterUnreadSelect">
                <option value="">All chats</option>
                <option value="unread">Unread only</option>
            </select>
        </div>
        <div class="chat-filter-group">
            <label class="form-label small fw-semibold">Last message date</label>
            <div class="d-flex gap-2">
                <input type="date" class="form-control form-control-sm" id="chatFilterDateFrom" aria-label="From date">
                <input type="date" class="form-control form-control-sm" id="chatFilterDateTo" aria-label="To date">
            </div>
        </div>
        <div class="chat-filter-group">
            <label class="form-label small fw-semibold">Filter by assignee</label>
            <select class="form-select form-select-sm" id="chatFilterAssigneeSelect">
                <option value="all">All assignees</option>
                <option value="mine">My chats</option>
                <option value="unassigned">Unassigned</option>
            </select>
        </div>
        <div class="chat-filter-group">
            <label class="form-label small fw-semibold">Filter by group</label>
            <select class="form-select form-select-sm" id="chatFilterTagSelect">
                <option value="">All groups</option>
                <?php foreach (($tags ?? []) as $tag): ?>
                    <option value="<?= (int) $tag['id'] ?>"><?= esc($tag['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="chat-filter-group">
            <label class="form-label small fw-semibold">Filter by attribute</label>
            <select class="form-select form-select-sm mb-1" id="chatFilterAttrKey">
                <option value="">Any attribute</option>
                <?php foreach (($attributeKeys ?? []) as $key): ?>
                    <option value="<?= esc($key) ?>"><?= esc(isset($attributeDefs[$key]) ? $attributeDefs[$key]['label'] : $key) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="d-flex gap-1">
                <select class="form-select form-select-sm" id="chatFilterAttrOp" style="max-width:48%">
                    <?php foreach (($attributeOps ?? []) as $op => $label): ?>
                        <option value="<?= esc($op) ?>"><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" class="form-control form-control-sm" id="chatFilterAttrValue" placeholder="Value">
            </div>
        </div>
        <div class="form-check mt-3">
            <input class="form-check-input" type="checkbox" value="1" id="chatOldChatsFirst">
            <label class="form-check-label" for="chatOldChatsFirst">Show old chats first</label>
        </div>
    </div>
    <div class="offcanvas-footer p-3 pt-0">
        <button type="button" class="btn btn-wa w-100" id="btnApplyChatFilters">Apply filters</button>
    </div>
</div>

<div class="modal fade" id="templateReplyModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Send Template</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label">Template</label>
                <select id="templateSelect" class="form-select">
                    <option value="">Select…</option>
                    <?php foreach (($templates ?? []) as $tpl): ?>
                        <?php
                        $ht = strtolower((string) ($tpl['header_type'] ?? ''));
                        ?>
                        <option
                            value="<?= (int) $tpl['id'] ?>"
                            data-header-type="<?= esc($ht) ?>"
                            data-name="<?= esc((string) ($tpl['name'] ?? '')) ?>"
                        ><?= esc($tpl['name']) ?> (<?= esc($tpl['language'] ?? '') ?>)</option>
                    <?php endforeach; ?>
                </select>
                <div id="templateHeaderMediaWrap" class="mt-3 d-none">
                    <label class="form-label mb-1" id="templateHeaderMediaLabel">Header image</label>
                    <input type="file" id="templateHeaderMediaFile" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/3gpp,application/pdf">
                    <div class="form-text" id="templateHeaderMediaHint">
                        This template needs media in the header. Meta’s approval sample cannot be reused — upload a file to send.
                    </div>
                    <div id="templateHeaderMediaStatus" class="small text-muted mt-1 d-none"></div>
                </div>
                <div id="templateVarsWrap" class="mt-3 d-none">
                    <label class="form-label mb-1">Variables</label>
                    <div id="templateVarsFields"></div>
                </div>
                <div class="form-text mt-2">Use templates when the 24-hour customer care window is closed. Create new ones under Templates.</div>
                <?php if (empty($templates)): ?>
                    <div class="alert alert-light border mt-3 mb-0 small">
                        No approved templates synced yet.
                        <a href="<?= site_url('templates') ?>">Sync</a> or
                        <a href="<?= site_url('templates/create') ?>">create</a> one.
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-wa" id="btnSendTemplate">Send</button>
            </div>
        </div>
    </div>
</div>

<div class="offcanvas offcanvas-end chat-contact-canvas" tabindex="-1" id="chatContactCanvas" aria-labelledby="chatContactCanvasTitle"
     data-bs-backdrop="false" data-bs-scroll="true"
     data-can-edit="<?= $canSend ? '1' : '0' ?>">
    <div class="offcanvas-header border-bottom">
        <div class="min-w-0">
            <h5 class="offcanvas-title text-truncate" id="chatContactCanvasTitle">Contact</h5>
            <div class="small text-muted" id="chatContactMobile"></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body" id="chatContactBody">
        <div class="text-muted small">Loading…</div>
    </div>
</div>
<?= view('chat/transfer_modals', ['tags' => $tags ?? []]) ?>

<div class="modal fade" id="aiSummaryModal" tabindex="-1" aria-labelledby="aiSummaryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="aiSummaryModalLabel"><i class="fas fa-magic text-primary me-2"></i> AI Conversation Summary</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="aiSummaryBody">
                <div class="text-center py-4 text-muted">
                    <i class="fas fa-spinner fa-spin fa-2x mb-2 text-primary"></i>
                    <div>Generating AI summary with Gemini…</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnCopyAiSummary"><i class="fas fa-copy me-1"></i> Copy</button>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<?php if (function_exists('customer_payments_enabled') && customer_payments_enabled()): ?>
<div class="modal fade" id="payLinkModal" tabindex="-1" aria-labelledby="payLinkModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="payLinkModalLabel"><i class="fas fa-rupee-sign me-2"></i> Payment link</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label class="form-label small mb-1" for="payLinkAmount">Amount (INR)</label>
                <input type="number" class="form-control mb-3" id="payLinkAmount" min="1" max="500000" step="0.01" inputmode="decimal">
                <label class="form-label small mb-1" for="payLinkDesc">For</label>
                <input type="text" class="form-control" id="payLinkDesc" maxlength="200" placeholder="e.g. Order #1042">
                <div class="form-text">The link is added to the message box. Review it, then press Send. It expires in 7 days.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-wa btn-sm" id="btnPayLinkCreate">Create link</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= asset_url('assets/js/chat.js') ?>"></script>
<script src="<?= asset_url('assets/js/chat-extras.js') ?>"></script>
<script src="<?= asset_url('assets/js/chat-transfer.js') ?>"></script>
<?= $this->endSection() ?>
