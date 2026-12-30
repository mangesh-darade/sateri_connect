/**
 * Team Inbox > Email: mail-style list, reading pane and reply box.
 * Uses the same endpoints as the chat inbox (chat/conversations, chat/messages, chat/send, chat/note,
 * chat/status, chat/assign).
 */
(function ($) {
  'use strict';

  if (!$ || !window.APP) return;

  var APP = window.APP;
  var $root = $('#emInbox');
  if (!$root.length) return;

  var base = (APP.baseUrl || '').replace(/\/$/, '');
  var esc = APP.escapeHtml;
  var PAGE = 50;
  var userId = String($root.data('user-id') || '');
  var canSend = String($root.data('can-send')) === '1';
  var agents = {};
  ($root.data('agents') || []).forEach(function (a) { agents[String(a.id)] = a.name; });

  var state = {
    status: 'open',
    q: '',
    unread: false,
    assigned: '',
    offset: 0,
    rows: [],
    contactId: 0,
    contact: null,
    lastSeen: '',
    mode: 'reply',
    sending: false,
    files: []
  };
  var MAX_FILES = 5;
  var MAX_BYTES = 10 * 1024 * 1024;

  function url(path) {
    return base + '/' + path.replace(/^\//, '');
  }

  function errorText(xhr, fallback) {
    var res = xhr && xhr.responseJSON;
    return (res && res.message) || fallback || 'Something went wrong.';
  }

  function initials(name) {
    var parts = String(name || '?').replace(/@.*/, '').split(/[\s._-]+/).filter(Boolean);
    var text = parts.length > 1 ? parts[0].charAt(0) + parts[1].charAt(0) : String(parts[0] || '?').substr(0, 2);
    return text.toUpperCase();
  }

  function listDate(ts) {
    if (!ts) return '';
    var d = APP.parseUtcDate ? APP.parseUtcDate(ts) : new Date(ts);
    if (!d) return '';
    var today = new Date();
    if (d.toDateString() === today.toDateString()) return APP.formatDateTime(ts, 'time');
    return APP.formatDateTime(ts, { day: '2-digit', month: 'short' });
  }

  function payloadOf(msg) {
    var p = msg && msg.payload;
    if (typeof p === 'string') {
      try { p = JSON.parse(p); } catch (e) { p = {}; }
    }
    return p && typeof p === 'object' ? p : {};
  }

  function isOwnMedia(link) {
    link = String(link || '');
    return link.indexOf(window.location.origin + '/') === 0 && link.indexOf('/media/serve/') > 0;
  }

  function statusBadge(status) {
    var map = {
      open: ['Open', 'bg-success-subtle text-success border-success-subtle'],
      pending: ['Pending', 'bg-warning-subtle text-warning-emphasis border-warning-subtle'],
      resolved: ['Resolved', 'bg-secondary-subtle text-secondary border-secondary-subtle']
    };
    return map[status] || [status || 'Open', 'bg-light text-muted'];
  }

  // ---------- List ----------

  function listParams() {
    var params = { channel: 'email', status: state.status, limit: PAGE, offset: state.offset };
    if (state.q) params.q = state.q;
    if (state.unread) params.unread_only = 1;
    if (state.assigned === 'me' && userId) params.assigned_to = userId;
    if (state.assigned === 'unassigned') params.assigned_to = 'unassigned';
    return params;
  }

  function loadList(reset, quiet) {
    if (reset) state.offset = 0;
    var params = listParams();
    if (quiet) params.limit = Math.max(PAGE, state.rows.length);
    if (quiet) params.offset = 0;
    if (!quiet && reset) $('#emList').html('<div class="em-list-msg"><i class="fas fa-spinner fa-spin me-1"></i>Loading…</div>');

    APP.get(url('chat/conversations'), params, { global: false }).done(function (res) {
      var rows = (res && res.data) || [];
      if (reset || quiet) {
        state.rows = rows;
      } else {
        state.rows = state.rows.concat(rows);
      }
      $('#emMoreWrap').toggleClass('d-none', rows.length < params.limit);
      renderList();
      checkOpenThread();
    }).fail(function (xhr) {
      if (!quiet) $('#emList').html('<div class="em-list-msg text-danger">' + esc(errorText(xhr, 'Could not load emails.')) + '</div>');
    });
  }

  function renderList() {
    var $list = $('#emList');
    if (!state.rows.length) {
      $list.html('<div class="em-list-msg"><i class="fas fa-inbox d-block mb-2 fs-3 text-muted"></i>No emails here.' +
        (state.status === 'open' ? '<div class="small text-muted mt-1">Replies to your campaigns appear here once email receiving is set up in Email Settings.</div>' : '') +
        '</div>');
      return;
    }
    var html = '';
    state.rows.forEach(function (row) {
      var name = row.name || row.external_id || row.mobile || 'Unknown sender';
      var unread = (row.unread_count || 0) > 0;
      var preview = String(row.last_message || '').replace(/\s+/g, ' ').trim();
      if (row.last_message_direction === 'outbound' && preview) preview = 'You: ' + preview;
      var agent = row.assigned_to ? agents[String(row.assigned_to)] : '';
      var badge = row.status !== 'open' ? statusBadge(row.status) : null;
      html += '<button type="button" class="em-row' + (unread ? ' is-unread' : '') + (row.contact_id === state.contactId ? ' is-active' : '') +
        '" role="listitem" data-contact-id="' + row.contact_id + '">' +
        '<span class="em-avatar">' + esc(initials(name)) + '</span>' +
        '<span class="em-row-main">' +
          '<span class="em-row-top"><span class="em-row-name">' + esc(name) + '</span><span class="em-row-date">' + esc(listDate(row.last_message_at)) + '</span></span>' +
          '<span class="em-row-subject">' + esc(row.subject || '(no subject)') + '</span>' +
          '<span class="em-row-preview">' + esc(preview) + '</span>' +
          ((agent || badge) ? '<span class="em-row-tags">' +
            (badge ? '<span class="badge border ' + badge[1] + '">' + esc(badge[0]) + '</span>' : '') +
            (agent ? '<span class="badge bg-light text-muted border"><i class="fas fa-user me-1"></i>' + esc(agent) + '</span>' : '') +
          '</span>' : '') +
        '</span>' +
        (unread ? '<span class="em-dot" title="Unread"></span>' : '') +
        '</button>';
    });
    $list.html(html);
  }

  // ---------- Thread ----------

  function openThread(contactId) {
    if (contactId !== state.contactId) clearFile();
    state.contactId = contactId;
    $('#emList .em-row').removeClass('is-active').filter('[data-contact-id="' + contactId + '"]').addClass('is-active').removeClass('is-unread').find('.em-dot').remove();
    $root.addClass('is-reading');
    $('#emEmpty').addClass('d-none');
    $('#emThreadWrap').removeClass('d-none');
    $('#emThread').html('<div class="em-list-msg"><i class="fas fa-spinner fa-spin me-1"></i>Loading…</div>');
    loadThread();
    if (window.history && window.history.replaceState) {
      window.history.replaceState(null, '', url('chat?channel=email&contact_id=' + contactId));
    }
  }

  function loadThread() {
    var contactId = state.contactId;
    APP.get(url('chat/messages/' + contactId), { limit: 100 }, { global: false }).done(function (res) {
      if (contactId !== state.contactId) return;
      var d = (res && res.data) || {};
      state.contact = d.contact || {};
      renderThread(d.messages || [], d.notes || [], d.conversation || {});
      var row = findRow(contactId);
      if (row) {
        row.unread_count = 0;
        state.lastSeen = String(row.last_message_at || '');
      }
    }).fail(function (xhr) {
      $('#emThread').html('<div class="em-list-msg text-danger">' + esc(errorText(xhr, 'Could not open this email.')) + '</div>');
    });
  }

  function findRow(contactId) {
    for (var i = 0; i < state.rows.length; i++) {
      if (state.rows[i].contact_id === contactId) return state.rows[i];
    }
    return null;
  }

  function lastSubject(messages) {
    for (var i = messages.length - 1; i >= 0; i--) {
      var s = String(payloadOf(messages[i]).subject || '').trim();
      if (s) return s;
    }
    return '';
  }

  function renderThread(messages, notes, conversation) {
    var c = state.contact || {};
    var email = c.email || c.external_id || '';
    var name = c.name || email;
    var subject = lastSubject(messages) || '(no subject)';
    var badge = statusBadge(conversation.status === 'closed' ? 'resolved' : (conversation.status || 'open'));

    $('#emSubject').text(subject);
    $('#emWith').text(name && name !== email ? name + ' <' + email + '>' : email);
    $('#emStatusBadge').attr('class', 'badge border ' + badge[1]).text(badge[0]);
    showStatusButtons(conversation.status === 'closed' ? 'resolved' : (conversation.status || 'open'));
    $('#emAssign').val(conversation.assigned_to ? String(conversation.assigned_to) : '');
    $('#emTo').text(email);
    $('#emReSubject').text(/^re:/i.test(subject) ? subject : 'Re: ' + subject);

    var items = [];
    messages.forEach(function (m) { items.push({ kind: 'msg', at: m.created_at || '', id: m.id, data: m }); });
    notes.forEach(function (n) { items.push({ kind: 'note', at: n.created_at || '', id: 0, data: n }); });
    items.sort(function (a, b) {
      if (a.at === b.at) return (a.id || 0) - (b.id || 0);
      return a.at < b.at ? -1 : 1;
    });

    if (!items.length) {
      $('#emThread').html('<div class="em-list-msg">No messages yet.</div>');
      return;
    }

    var html = '';
    var lastMsgIndex = -1;
    items.forEach(function (item, i) { if (item.kind === 'msg') lastMsgIndex = i; });
    items.forEach(function (item, i) {
      if (item.kind === 'note') {
        html += noteHtml(item.data);
      } else {
        // Older emails start folded, like a mail client; the latest stays open.
        html += messageHtml(item.data, name, email, i < lastMsgIndex - 1);
      }
    });
    $('#emThread').html(html);
    var el = document.getElementById('emThread');
    el.scrollTop = el.scrollHeight;
  }

  function messageHtml(m, name, email, folded) {
    var p = payloadOf(m);
    var outbound = m.direction === 'outbound';
    var who = outbound ? 'You' : (name || email);
    var whoMail = outbound ? '' : (p.from || email);
    var to = outbound ? (p.to || email) : (p.to || '');
    var cc = outbound ? '' : String(p.cc || '');
    var body = String(m.content || '');
    var full = String(p.full_text || '');

    var files = '';
    var list = Array.isArray(p.attachments) ? p.attachments : [];
    list.forEach(function (f) {
      files += fileChip(f);
    });
    if (!list.length && outbound && m.media_url) {
      files += fileChip({ url: m.media_url, name: 'Attachment', mime: '' });
    }

    var failed = m.status === 'failed';
    return '<article class="em-msg' + (outbound ? ' is-out' : '') + (folded ? ' is-folded' : '') + '">' +
      '<div class="em-msg-head" role="button" tabindex="0">' +
        '<span class="em-avatar' + (outbound ? ' is-out' : '') + '">' + esc(initials(outbound ? 'You' : who)) + '</span>' +
        '<span class="em-msg-from min-w-0">' +
          '<span class="fw-semibold">' + esc(who) + '</span>' +
          (whoMail ? ' <span class="text-muted small">&lt;' + esc(whoMail) + '&gt;</span>' : '') +
          '<span class="em-msg-to small text-muted">' + (to ? 'to ' + esc(to) : '') + (cc ? ' · cc ' + esc(cc) : '') + '</span>' +
          '<span class="em-msg-snip small text-muted">' + esc(body.replace(/\s+/g, ' ').substr(0, 140)) + '</span>' +
        '</span>' +
        '<span class="em-msg-date small text-muted">' + esc(APP.formatDateTime(m.created_at)) +
          (list.length ? ' <i class="fas fa-paperclip ms-1" title="' + list.length + ' attachment(s)"></i>' : '') +
          (failed ? ' <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Failed</span>' : '') +
        '</span>' +
      '</div>' +
      '<div class="em-msg-body">' +
        '<div class="em-msg-text">' + esc(body) + '</div>' +
        (full ? '<button type="button" class="btn btn-link btn-sm p-0 em-show-full">Show quoted text</button><div class="em-msg-text em-msg-full d-none">' + esc(full) + '</div>' : '') +
        (files ? '<div class="em-msg-files">' + files + '</div>' : '') +
      '</div>' +
    '</article>';
  }

  function fileIcon(mime, name) {
    mime = String(mime || '').toLowerCase();
    var ext = String(name || '').split('.').pop().toLowerCase();
    if (mime.indexOf('image/') === 0) return 'fa-file-image text-info';
    if (mime === 'application/pdf' || ext === 'pdf') return 'fa-file-pdf text-danger';
    if (/word|opendocument\.text|rtf/.test(mime) || /^(doc|docx|odt|rtf)$/.test(ext)) return 'fa-file-word text-primary';
    if (/excel|spreadsheet|csv/.test(mime) || /^(xls|xlsx|ods|csv)$/.test(ext)) return 'fa-file-excel text-success';
    if (/powerpoint|presentation/.test(mime) || /^(ppt|pptx)$/.test(ext)) return 'fa-file-powerpoint text-warning';
    if (mime.indexOf('audio/') === 0) return 'fa-file-audio';
    if (mime.indexOf('video/') === 0) return 'fa-file-video';
    if (mime === 'application/zip' || ext === 'zip') return 'fa-file-archive';
    if (mime.indexOf('text/') === 0) return 'fa-file-alt';
    return 'fa-file';
  }

  function sizeText(bytes) {
    bytes = parseInt(bytes, 10) || 0;
    if (!bytes) return '';
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1048576) return Math.round(bytes / 1024) + ' KB';
    return (bytes / 1048576).toFixed(1) + ' MB';
  }

  function fileChip(f) {
    var link = String(f.url || '');
    var name = f.name || 'Attachment';
    var size = sizeText(f.size);
    var label = '<i class="fas ' + fileIcon(f.mime, name) + ' me-1"></i><span class="em-file-name">' + esc(name) + '</span>' +
      (size ? '<span class="em-file-size">' + esc(size) + '</span>' : '');
    // Only links to our own media route; anything else is shown as a name.
    if (!isOwnMedia(link)) {
      return '<span class="em-file text-muted" title="Not saved: file type not allowed">' + label + '</span>';
    }
    var isImage = String(f.mime || '').toLowerCase().indexOf('image/') === 0 && String(f.mime).toLowerCase() !== 'image/heic';
    var href = link + (link.indexOf('?') >= 0 ? '&' : '?') + 'name=' + encodeURIComponent(name);
    return '<a class="em-file' + (isImage ? ' has-thumb' : '') + '" href="' + esc(href) + '" target="_blank" rel="noopener" title="Open ' + esc(name) + '">' +
      (isImage ? '<img src="' + esc(link) + '" alt="" loading="lazy" class="em-file-thumb">' : '') + label + '</a>';
  }

  function noteHtml(n) {
    return '<div class="em-note"><div class="small fw-semibold"><i class="fas fa-sticky-note me-1"></i>Internal note' +
      (n.user_name ? ' by ' + esc(n.user_name) : '') + ' <span class="text-muted fw-normal">· ' + esc(APP.formatDateTime(n.created_at)) + '</span></div>' +
      '<div class="em-msg-text">' + esc(n.note || '') + '</div></div>';
  }

  // New mail on the open thread: reload it when the list shows a newer message.
  function checkOpenThread() {
    if (!state.contactId) return;
    var row = findRow(state.contactId);
    if (row && state.lastSeen && String(row.last_message_at || '') !== state.lastSeen) {
      loadThread();
    }
  }

  function closeThread() {
    state.contactId = 0;
    $root.removeClass('is-reading');
    $('#emThreadWrap').addClass('d-none');
    $('#emEmpty').removeClass('d-none');
    $('#emList .em-row').removeClass('is-active');
    if (window.history && window.history.replaceState) {
      window.history.replaceState(null, '', url('chat?channel=email'));
    }
  }

  // ---------- Actions ----------

  function setMode(mode) {
    state.mode = mode;
    $('#emCompose .em-compose-tabs .em-tab').removeClass('is-active').filter('[data-mode="' + mode + '"]').addClass('is-active');
    $('#emCompose').toggleClass('is-note', mode === 'note');
    $('#emBody').attr('placeholder', mode === 'note' ? 'Note for your team (the customer does not see it)…' : 'Write your reply…');
    $('#emSend').html(mode === 'note' ? '<i class="fas fa-save me-1"></i>Save note' : '<i class="fas fa-paper-plane me-1"></i>Send');
  }

  function renderPicked() {
    var html = '';
    state.files.forEach(function (f, i) {
      html += '<span class="em-file"><i class="fas ' + fileIcon(f.type, f.name) + ' me-1"></i><span class="em-file-name">' + esc(f.name) + '</span>' +
        '<span class="em-file-size">' + esc(sizeText(f.size)) + '</span>' +
        '<button type="button" class="btn btn-link btn-sm p-0 ms-2 text-danger em-unpick" data-index="' + i + '" title="Remove file"><i class="fas fa-times"></i></button></span>';
    });
    $('#emPicked').html(html);
  }

  function addFiles(list) {
    var total = 0;
    state.files.forEach(function (f) { total += f.size; });
    for (var i = 0; i < list.length; i++) {
      if (state.files.length >= MAX_FILES) {
        APP.toast('Attach at most ' + MAX_FILES + ' files.', 'warning');
        break;
      }
      if (total + list[i].size > MAX_BYTES) {
        APP.toast(list[i].name + ': attachments together must stay under 10 MB.', 'warning');
        continue;
      }
      total += list[i].size;
      state.files.push(list[i]);
    }
    renderPicked();
  }

  function clearFile() {
    state.files = [];
    $('#emFile').val('');
    renderPicked();
  }

  function send() {
    if (state.sending || !state.contactId) return;
    var text = $.trim($('#emBody').val() || '');
    if (!text) {
      APP.toast(state.mode === 'note' ? 'Type a note.' : 'Type a message.', 'warning');
      return;
    }

    var $btn = $('#emSend');
    var mode = state.mode;
    var request;
    if (state.mode === 'note') {
      request = APP.post(url('chat/note'), { contact_id: state.contactId, note: text });
    } else {
      var fd = new FormData();
      fd.append('contact_id', String(state.contactId));
      fd.append('type', 'text');
      fd.append('content', text);
      state.files.forEach(function (f) { fd.append('files[]', f); });
      fd.append(APP.csrfName || 'csrf_test_name', $('meta[name="csrf-token"]').attr('content'));
      request = $.ajax({ url: url('chat/send'), method: 'POST', data: fd, processData: false, contentType: false, dataType: 'json' });
    }

    state.sending = true;
    $btn.prop('disabled', true);
    request.done(function () {
      APP.toast(mode === 'note' ? 'Note saved' : 'Email sent');
      $('#emBody').val('');
      if (mode !== 'note') clearFile();
      loadThread();
      loadList(false, true);
    }).fail(function (xhr) {
      APP.toast(errorText(xhr, 'Could not send.'), 'error');
    }).always(function () {
      state.sending = false;
      $btn.prop('disabled', false);
    });
  }

  // Hide the button of the status the email already has.
  function showStatusButtons(status) {
    $('[data-em-status]').each(function () {
      $(this).toggleClass('d-none', this.getAttribute('data-em-status') === status);
    });
  }

  function setStatus(status) {
    if (!state.contactId) return;
    APP.post(url('chat/status'), { contact_id: state.contactId, status: status, channel: 'email' }).done(function (res) {
      APP.toast((res && res.message) || 'Updated');
      var badge = statusBadge(status);
      $('#emStatusBadge').attr('class', 'badge border ' + badge[1]).text(badge[0]);
      showStatusButtons(status);
      loadList(false, true);
    }).fail(function (xhr) {
      APP.toast(errorText(xhr, 'Could not update.'), 'error');
    });
  }

  // ---------- Events ----------

  $(document).on('click', '#emList .em-row', function () {
    openThread(parseInt(this.getAttribute('data-contact-id'), 10) || 0);
  });

  $(document).on('click keydown', '#emThread .em-msg-head', function (e) {
    if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
    e.preventDefault();
    $(this).closest('.em-msg').toggleClass('is-folded');
  });

  $(document).on('click', '#emThread .em-show-full', function () {
    var $full = $(this).next('.em-msg-full');
    $full.toggleClass('d-none');
    $(this).text($full.hasClass('d-none') ? 'Show quoted text' : 'Hide quoted text');
  });

  $('.em-list-head .em-tab').on('click', function () {
    $('.em-list-head .em-tab').removeClass('is-active');
    $(this).addClass('is-active');
    state.status = this.getAttribute('data-status');
    loadList(true);
  });

  var searchTimer = null;
  $('#emSearch').on('input', function () {
    clearTimeout(searchTimer);
    var value = $.trim(this.value);
    searchTimer = setTimeout(function () {
      state.q = value;
      loadList(true);
    }, 350);
  });

  $('#emUnread').on('change', function () {
    state.unread = this.checked;
    loadList(true);
  });

  $('#emAssigned').on('change', function () {
    state.assigned = this.value;
    loadList(true);
  });

  $('#emRefresh').on('click', function () { loadList(true); });

  $('#emMore').on('click', function () {
    state.offset += PAGE;
    loadList(false);
  });

  $('#emBack').on('click', closeThread);

  $('#emCompose .em-compose-tabs .em-tab').on('click', function () {
    setMode(this.getAttribute('data-mode'));
  });

  $('#emFile').on('change', function () {
    addFiles(this.files || []);
    this.value = '';
  });
  $(document).on('click', '#emPicked .em-unpick', function () {
    state.files.splice(parseInt(this.getAttribute('data-index'), 10) || 0, 1);
    renderPicked();
  });

  // Drop files on the reply box.
  $('#emCompose').on('dragover', function (e) {
    if (state.mode !== 'reply') return;
    e.preventDefault();
    $(this).addClass('is-drop');
  }).on('dragleave drop', function (e) {
    $(this).removeClass('is-drop');
    if (e.type === 'drop' && state.mode === 'reply') {
      e.preventDefault();
      var dt = e.originalEvent && e.originalEvent.dataTransfer;
      if (dt && dt.files) addFiles(dt.files);
    }
  });

  $('#emMarkUnread').on('click', function () {
    if (!state.contactId) return;
    var contactId = state.contactId;
    APP.post(url('chat/mark-unread'), { contact_id: contactId }).done(function () {
      APP.toast('Marked as unread');
      closeThread();
      loadList(false, true);
    }).fail(function (xhr) {
      APP.toast(errorText(xhr, 'Could not update.'), 'error');
    });
  });

  $('#emCompose').on('submit', function (e) {
    e.preventDefault();
    send();
  });

  $('#emBody').on('keydown', function (e) {
    if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
      e.preventDefault();
      send();
    }
  });

  $(document).on('click', '[data-em-status]', function () {
    setStatus(this.getAttribute('data-em-status'));
  });

  $('#emAssign').on('change', function () {
    if (!state.contactId) return;
    APP.post(url('chat/assign'), { contact_id: state.contactId, assigned_to: this.value }).done(function () {
      APP.toast('Assigned');
      loadList(false, true);
    }).fail(function (xhr) {
      APP.toast(errorText(xhr, 'Could not assign.'), 'error');
    });
  });

  // ---------- Start ----------

  if (!canSend) $('#emCompose').remove();
  loadList(true);
  var startId = parseInt($root.data('contact-id'), 10) || 0;
  if (startId > 0) openThread(startId);

  // New mail check every 30 seconds while the tab is visible.
  setInterval(function () {
    if (!document.hidden) loadList(false, true);
  }, 30000);
})(window.jQuery);
