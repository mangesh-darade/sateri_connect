/* Ads > Campaign builder (advanced mode): campaign, ad sets, ads. Saving is a local draft only. */
(function ($) {
    'use strict';

    var $page = $('#adsBuilderPage');
    if (!$page.length) { return; }

    var cfg = JSON.parse($('#bldConfig').text() || '{}');
    var base = (APP.baseUrl || '') + '/ads';
    var $sets = $('#bldSets');
    var ctaLabels = {
        LEARN_MORE: 'Learn more', SHOP_NOW: 'Shop now', SIGN_UP: 'Sign up', CONTACT_US: 'Contact us', GET_QUOTE: 'Get quote',
        APPLY_NOW: 'Apply now', SUBSCRIBE: 'Subscribe', BOOK_TRAVEL: 'Book now', DOWNLOAD: 'Download',
        WHATSAPP_MESSAGE: 'Send WhatsApp message', MESSAGE_PAGE: 'Send message'
    };

    /** A local beforeSend replaces the global one in app.js, so the CSRF header is set here too. */
    function csrf(xhr) {
        xhr.setRequestHeader($('meta[name="csrf-header"]').attr('content') || APP.csrfHeader || 'X-CSRF-TOKEN', $('meta[name="csrf-token"]').attr('content') || APP.csrfToken || '');
    }

    function errorMessage(xhr, fallback) {
        return (xhr && xhr.responseJSON && xhr.responseJSON.message) || fallback;
    }

    function field(label, $input, cls) {
        var id = 'bld' + Math.random().toString(36).slice(2, 10);
        $input.attr('id', id);
        return $('<div>').addClass(cls === undefined ? 'col-md-4' : cls)
            .append($('<label class="form-label">').attr('for', id).text(label))
            .append($input);
    }

    function options($select, list, value) {
        $select.empty();
        $.each(list, function (i, item) {
            $select.append($('<option>').val(item.value).text(item.label));
        });
        if (value !== undefined && $select.find('option').filter(function () { return this.value === String(value); }).length) {
            $select.val(String(value));
        }
        return $select;
    }

    // Meta removed Facebook video feeds. Show an older draft's choice as Reels, or saving it would mean "all positions".
    function withoutVideoFeeds(positions) {
        return $.map(positions || [], function (p) { return p === 'video_feeds' ? 'facebook_reels' : p; });
    }

    function checks(name, values, chosen) {
        var $wrap = $('<div class="d-flex flex-wrap gap-3">');
        $.each(values, function (i, v) {
            var id = 'bld' + Math.random().toString(36).slice(2, 10);
            $wrap.append($('<div class="form-check">')
                .append($('<input type="checkbox" class="form-check-input">').attr({ id: id, 'data-group': name }).val(v).prop('checked', (chosen || []).indexOf(v) !== -1))
                .append($('<label class="form-check-label small">').attr('for', id).text(v.replace(/_/g, ' '))));
        });
        return $wrap;
    }

    function objective() { return $('#bldObjective').val(); }

    function destinationList() {
        var o = cfg.objectives[objective()] || { destinations: [] };
        return o.destinations.map(function (d) {
            var note = d === 'instagram_direct' && !cfg.hasIg ? ' (link an Instagram account first)' : '';
            return { value: d, label: cfg.destinations[d].label + note };
        });
    }

    function ctaList(destination) {
        var d = cfg.destinations[destination] || { ctas: ['LEARN_MORE'] };
        return d.ctas.map(function (c) { return { value: c, label: ctaLabels[c] || c }; });
    }

    /* ---------- Ads ---------- */

    function addAd($set, ad) {
        ad = ad || {};
        var $list = $set.find('.bld-ads');
        if ($list.children().length >= cfg.maxAds) { APP.toast('Up to ' + cfg.maxAds + ' ads per ad set.', 'warning'); return null; }

        var $ad = $('<div class="border rounded p-3 mb-2 bld-ad">');
        var $format = options($('<select class="form-select form-select-sm bld-format">'), [{ value: 'image', label: 'New image ad' }, { value: 'post', label: 'Existing Page post' }], ad.format || 'image');
        var $file = $('<input type="hidden" class="bld-image-file">').val(ad.image_file || '');
        var $preview = $('<img class="rounded border d-none" style="max-height:90px" alt="Ad image">');
        if (ad.image_file) { $preview.attr('src', base + '/builder/image/' + encodeURIComponent(ad.image_file)).removeClass('d-none'); }
        var $upload = $('<input type="file" class="form-control form-control-sm bld-upload" accept="image/jpeg,image/png">');

        var $row = $('<div class="row g-2">')
            .append(field('Ad name', $('<input type="text" class="form-control form-control-sm bld-ad-name" maxlength="150">').val(ad.name || ''), 'col-md-4'))
            .append(field('Format', $format, 'col-md-3'))
            .append(field('Call to action', $('<select class="form-select form-select-sm bld-cta">'), 'col-md-3'))
            .append($('<div class="col-md-2 text-end align-self-end d-flex justify-content-end gap-1">')
                .append($('<button type="button" class="btn btn-outline-secondary btn-sm bld-dup-ad" title="Duplicate ad">').html('<i class="fas fa-copy"></i>'))
                .append($('<button type="button" class="btn btn-outline-danger btn-sm bld-remove-ad">').text('Remove')))
            .append($('<div class="col-md-6 bld-image-box">').append(field('Image (JPG or PNG, at least 500 x 500)', $upload, '')).append($file).append($('<div class="mt-2">').append($preview)))
            .append($('<div class="col-md-6 bld-post-box">').append(field('Post id (pageid_postid)', $('<input type="text" class="form-control form-control-sm bld-post-id" maxlength="70">').val(ad.post_id || ''), '')))
            .append(field('Headline', $('<input type="text" class="form-control form-control-sm bld-headline" maxlength="100">').val(ad.headline || ''), 'col-md-6'))
            .append(field('Description (optional)', $('<input type="text" class="form-control form-control-sm bld-description" maxlength="150">').val(ad.description || ''), 'col-md-6'))
            .append(field('Main text', $('<textarea class="form-control form-control-sm bld-primary" rows="3" maxlength="500">').val(ad.primary_text || ''), 'col-md-12'))
            .append(field('Website address', $('<input type="url" class="form-control form-control-sm bld-link" maxlength="500" placeholder="https://">').val(ad.link_url || ''), 'col-md-12 bld-link-box'));

        $ad.append($row).data('cta', ad.cta || '');
        $list.append($ad);
        refreshAd($set, $ad);
        return $ad;
    }

    function refreshAd($set, $ad) {
        var destination = $set.find('.bld-destination').val();
        var $cta = $ad.find('.bld-cta');
        options($cta, ctaList(destination), $cta.val() || $ad.data('cta'));
        var isPost = $ad.find('.bld-format').val() === 'post';
        $ad.find('.bld-image-box').toggleClass('d-none', isPost);
        $ad.find('.bld-post-box').toggleClass('d-none', !isPost);
        $ad.find('.bld-link-box').toggleClass('d-none', destination !== 'website');
    }

    /* ---------- Ad sets ---------- */

    function addSet(set) {
        set = set || {};
        if ($sets.children().length >= cfg.maxSets) { APP.toast('Up to ' + cfg.maxSets + ' ad sets.', 'warning'); return null; }

        var number = $sets.children().length + 1;
        var placements = set.placements || { mode: 'advantage' };
        var manual = placements.mode === 'manual';
        var audiences = [{ value: '', label: 'Choose a saved audience' }].concat(cfg.audiences.map(function (a) { return { value: a.id, label: a.name }; }));
        var radio = 'bldPl' + Math.random().toString(36).slice(2, 10);

        var $card = $('<div class="card mb-3 bld-set">');
        var $body = $('<div class="card-body py-3">');
        $card.append($('<div class="card-header d-flex justify-content-between align-items-center">')
            .append($('<h2 class="card-title mb-0 bld-set-title">').text('Ad set ' + number))
            .append($('<div class="d-flex gap-1">')
                .append($('<button type="button" class="btn btn-outline-secondary btn-sm bld-dup-set">').html('<i class="fas fa-copy me-1"></i> Duplicate'))
                .append($('<button type="button" class="btn btn-outline-danger btn-sm bld-remove-set">').text('Remove ad set'))));

        $body.append($('<div class="row g-3">')
            .append(field('Ad set name', $('<input type="text" class="form-control bld-set-name" maxlength="150">').val(set.name || ''), 'col-md-4'))
            .append(field('Audience', options($('<select class="form-select bld-audience">'), audiences, set.audience_id || ''), 'col-md-4'))
            .append(field('Where people go', $('<select class="form-select bld-destination">'), 'col-md-4'))
            .append(field('Budget type', options($('<select class="form-select bld-budget-type">'), [{ value: 'daily', label: 'Daily budget' }, { value: 'lifetime', label: 'Lifetime budget (needs an end date)' }], set.budget_type || 'daily'), 'col-md-4'))
            .append(field('Daily budget (' + cfg.currency + ')', $('<input type="number" class="form-control bld-budget" min="1" step="0.01">').val(set.budget_type === 'lifetime' ? '' : (set.daily_budget || '')), 'col-md-4 bld-daily-box'))
            .append(field('Lifetime budget (' + cfg.currency + ')', $('<input type="number" class="form-control bld-lifetime" min="1" step="0.01">').val(set.budget_type === 'lifetime' ? (set.lifetime_budget || '') : ''), 'col-md-4 bld-lifetime-box'))
            .append(field('Bid strategy', options($('<select class="form-select bld-bid">'), $.map(cfg.bids, function (label, value) { return { value: value, label: label }; }), set.bid_strategy || 'LOWEST_COST_WITHOUT_CAP'), 'col-md-4'))
            .append(field('Cap amount (' + cfg.currency + ')', $('<input type="number" class="form-control bld-bid-amount" min="0.01" step="0.01">').val(set.bid_amount || ''), 'col-md-4 bld-bid-box'))
            .append(field('Start date (optional)', $('<input type="date" class="form-control bld-start">').val(set.starts_on || ''), 'col-md-4'))
            .append(field('End date (optional)', $('<input type="date" class="form-control bld-end">').val(set.ends_on || ''), 'col-md-4'))
            .append($('<div class="col-md-4 bld-form-box">')
                .append(field('Instant form id', $('<input type="text" class="form-control bld-form-id" maxlength="32" placeholder="Meta lead form id">').val(set.lead_form_id || ''), ''))
                .append($('<select class="form-select form-select-sm mt-1 d-none bld-form-pick">'))
                .append($('<button type="button" class="btn btn-link btn-sm p-0 bld-load-forms">').text('Pick from the Page\'s forms')))
            .append(field('Conversion event', options($('<select class="form-select bld-event">'), cfg.events.map(function (e) { return { value: e, label: e.replace(/_/g, ' ').toLowerCase() }; }), set.conversion_event || 'PURCHASE'), 'col-md-4 bld-event-box')));

        var $placements = $('<div class="mt-3">')
            .append($('<div class="form-label">').text('Placements'))
            .append($('<div class="form-check form-check-inline">').append($('<input type="radio" class="form-check-input bld-pl-mode" value="advantage">').attr({ name: radio, id: radio + 'a' }).prop('checked', !manual)).append($('<label class="form-check-label small">').attr('for', radio + 'a').text('Advantage+ placements (Meta chooses, recommended)')))
            .append($('<div class="form-check form-check-inline">').append($('<input type="radio" class="form-check-input bld-pl-mode" value="manual">').attr({ name: radio, id: radio + 'm' }).prop('checked', manual)).append($('<label class="form-check-label small">').attr('for', radio + 'm').text('Manual placements')))
            .append($('<div class="border rounded p-2 mt-2 bld-pl-manual">').toggleClass('d-none', !manual)
                .append($('<div class="small fw-medium">').text('Platforms')).append(checks('publisher_platforms', cfg.platforms, placements.publisher_platforms || ['facebook', 'instagram']))
                .append($('<div class="small fw-medium mt-2">').text('Facebook positions (none = all)')).append(checks('facebook_positions', cfg.fbPositions, withoutVideoFeeds(placements.facebook_positions)))
                .append($('<div class="small fw-medium mt-2">').text('Instagram positions (none = all)')).append(checks('instagram_positions', cfg.igPositions, placements.instagram_positions))
                .append($('<div class="small fw-medium mt-2">').text('Devices (none = all)')).append(checks('device_platforms', cfg.devices, placements.device_platforms)));
        $body.append($placements);

        // The tree shows either the ad set's own fields or one of its ads.
        $body = $('<div class="card-body py-3">')
            .append($('<div class="bld-set-fields">').append($body.children()))
            .append($('<div class="bld-ads-wrap">')
                .append($('<div class="bld-ads">'))
                .append($('<button type="button" class="btn btn-outline-secondary btn-sm bld-add-ad">').html('<i class="fas fa-plus me-1"></i> Add ad')));

        $card.append($body);
        $card.find('.bld-destination').data('value', set.destination || '');
        $sets.append($card);
        refreshSet($card);
        $.each(set.ads && set.ads.length ? set.ads : [{}], function (i, ad) { addAd($card, ad); });
        return $card;
    }

    function refreshSet($set) {
        var $dest = $set.find('.bld-destination');
        options($dest, destinationList(), $dest.val() || $dest.data('value'));
        var d = $dest.val();
        $set.find('.bld-form-box').toggleClass('d-none', d !== 'lead_form');
        $set.find('.bld-event-box').toggleClass('d-none', objective() !== 'sales');
        var lifetime = $set.find('.bld-budget-type').val() === 'lifetime';
        $set.find('.bld-daily-box').toggleClass('d-none', lifetime);
        $set.find('.bld-lifetime-box').toggleClass('d-none', !lifetime);
        $set.find('.bld-bid-box').toggleClass('d-none', $set.find('.bld-bid').val() === 'LOWEST_COST_WITHOUT_CAP');
        $set.find('.bld-ad').each(function () { refreshAd($set, $(this)); });
    }

    function renumber() {
        $sets.find('.bld-set-title').each(function (i) { $(this).text('Ad set ' + (i + 1)); });
    }

    /* ---------- Collect and save ---------- */

    function checked($scope, group) {
        return $scope.find('input[data-group="' + group + '"]:checked').map(function () { return this.value; }).get();
    }

    function collectAd($a) {
        return {
            name: $a.find('.bld-ad-name').val(),
            format: $a.find('.bld-format').val(),
            image_file: $a.find('.bld-image-file').val(),
            post_id: $a.find('.bld-post-id').val(),
            headline: $a.find('.bld-headline').val(),
            primary_text: $a.find('.bld-primary').val(),
            description: $a.find('.bld-description').val(),
            link_url: $a.find('.bld-link').val(),
            cta: $a.find('.bld-cta').val()
        };
    }

    function collectSet($s) {
        var manual = $s.find('.bld-pl-mode:checked').val() === 'manual';
        return {
            name: $s.find('.bld-set-name').val(),
            audience_id: $s.find('.bld-audience').val(),
            destination: $s.find('.bld-destination').val(),
            budget_type: $s.find('.bld-budget-type').val(),
            daily_budget: $s.find('.bld-budget').val(),
            lifetime_budget: $s.find('.bld-lifetime').val(),
            bid_strategy: $s.find('.bld-bid').val(),
            bid_amount: $s.find('.bld-bid-amount').val(),
            starts_on: $s.find('.bld-start').val(),
            ends_on: $s.find('.bld-end').val(),
            lead_form_id: $s.find('.bld-form-id').val(),
            conversion_event: $s.find('.bld-event').val(),
            placements: manual ? {
                mode: 'manual',
                publisher_platforms: checked($s, 'publisher_platforms'),
                facebook_positions: checked($s, 'facebook_positions'),
                instagram_positions: checked($s, 'instagram_positions'),
                device_platforms: checked($s, 'device_platforms')
            } : { mode: 'advantage' },
            ads: $s.find('.bld-ad').map(function () { return collectAd($(this)); }).get()
        };
    }

    function collect() {
        return {
            id: cfg.campaign ? cfg.campaign.id : 0,
            name: $('#bldName').val(),
            objective: objective(),
            special_category: $('#bldSpecial').val(),
            ad_sets: $sets.find('.bld-set').map(function () { return collectSet($(this)); }).get()
        };
    }

    /* ---------- Layout: tree, preview, summary, checklist ---------- */

    var selected = { type: 'campaign', $set: null, $ad: null };
    var previewMode = 'fb';
    var DAY = 86400000;

    function select(type, $set, $ad) {
        selected = { type: type, $set: $set || null, $ad: $ad || null };
        refreshLayout();
        // On a narrow screen the tree sits above the form, so go to the form.
        window.scrollTo(0, window.innerWidth < 992 ? $('#bldMain').offset().top - 80 : 0);
    }

    function money(amount) {
        return cfg.currency + ' ' + Number(amount).toLocaleString(undefined, { maximumFractionDigits: 2 });
    }

    function amount(value) {
        return parseFloat(String(value || '').replace(/,/g, '')) || 0;
    }

    /** Days a budget has left, counted the way AdsBuilderService::dailyEquivalent() counts them. */
    function daysOf(set) {
        if (!set.ends_on) { return 0; }
        var now = new Date();
        var today = new Date();
        today.setHours(0, 0, 0, 0);
        var start = set.starts_on ? new Date(set.starts_on + 'T00:00:00') : now;
        var end = new Date(set.ends_on + 'T23:59:59');
        return Math.max(1, Math.ceil((end - Math.max(start, today)) / DAY));
    }

    function perDay(set) {
        if (set.budget_type !== 'lifetime') { return amount(set.daily_budget); }
        return set.ends_on ? Math.ceil(amount(set.lifetime_budget) * 100 / daysOf(set)) / 100 : 0;
    }

    function audienceOf(set) {
        return $.grep(cfg.audiences, function (a) { return String(a.id) === String(set.audience_id); })[0] || null;
    }

    function categoryOk(set, category) {
        var a = audienceOf(set);
        if (!a || a.special === category) { return true; }
        return cfg.restricted.indexOf(a.special) === -1 && cfg.restricted.indexOf(category) === -1;
    }

    /** The same rules the server applies on save, so problems show before the click. */
    function checkList(data) {
        var sets = data.ad_sets;
        var ads = [].concat.apply([], sets.map(function (s) { return s.ads; }));
        var total = sets.reduce(function (sum, s) { return sum + perDay(s); }, 0);
        function every(list, test) { return list.length > 0 && list.every(test); }
        var list = [
            ['Campaign has a name', $.trim(data.name) !== ''],
            ['Every ad set has a name and a saved audience', every(sets, function (s) { return $.trim(s.name) !== '' && !!audienceOf(s); })],
            ['Audiences match the special ad category', every(sets, function (s) { return categoryOk(s, data.special_category); })],
            ['Every ad set has a budget (lifetime needs an end date)', every(sets, function (s) { return s.budget_type === 'lifetime' ? amount(s.lifetime_budget) > 0 && !!s.ends_on : amount(s.daily_budget) > 0; })],
            ['End dates are after start dates', every(sets, function (s) { return !s.starts_on || !s.ends_on || s.ends_on > s.starts_on; })],
            ['Cost and bid caps have an amount', every(sets, function (s) { return s.bid_strategy === 'LOWEST_COST_WITHOUT_CAP' || amount(s.bid_amount) > 0; })],
            ['Every ad has a name, headline and main text', every(ads, function (a) { return $.trim(a.name) !== '' && $.trim(a.headline) !== '' && $.trim(a.primary_text) !== ''; })],
            ['Every ad has an image or a Page post', every(ads, function (a) { return a.format === 'post' ? /^\d{5,32}_\d{5,32}$/.test(a.post_id) : a.image_file !== ''; })],
            ['Website ads have a web address', every(sets, function (s) { return s.destination !== 'website' || s.ads.every(function (a) { return /^https?:\/\/\S+\.\S+/i.test(a.link_url); }); })]
        ];
        if (data.objective === 'sales') { list.push(['A pixel is set for Sales', !!cfg.hasPixel]); }
        if (cfg.cap > 0) { list.push(['Per day is within your daily limit', total <= cfg.cap]); }
        else { list.push(['A daily limit is set in Ads > Settings (needed to launch)', false]); }
        return list;
    }

    function renderChecks(data) {
        var list = checkList(data);
        var $box = $('#bldChecks').empty();
        var done = 0;
        $.each(list, function (i, item) {
            done += item[1] ? 1 : 0;
            $box.append($('<div class="d-flex gap-2 py-1">')
                .append($('<i class="fas mt-1">').addClass(item[1] ? 'fa-circle-check text-success' : 'fa-circle-exclamation text-warning').attr('aria-label', item[1] ? 'Done' : 'To do'))
                .append($('<span>').text(item[0])));
        });
        $('#bldScore').text(done + ' / ' + list.length);
    }

    function row(label, value) {
        return $('<div class="d-flex justify-content-between gap-2">').append($('<span>').text(label)).append($('<strong class="text-end">').text(value));
    }

    function renderSummary(data) {
        var total = 0, most = 0, openEnd = false;
        $.each(data.ad_sets, function (i, s) {
            total += perDay(s);
            if (s.budget_type === 'lifetime') { most += amount(s.lifetime_budget); }
            else if (s.ends_on) { most += amount(s.daily_budget) * daysOf(s); }
            else { openEnd = true; }
        });
        var $box = $('#bldSummary').empty()
            .append(row('Per day', money(total)))
            .append(row('Most you can spend', openEnd ? 'No end date' : money(most)));
        if (cfg.cap <= 0) {
            $box.append(row('Your daily limit', 'Not set'));
        } else {
            $box.append(row('Your daily limit', money(cfg.cap)))
                .append($('<div class="progress my-2" style="height:6px">').append($('<div class="progress-bar">').toggleClass('bg-danger', total > cfg.cap).css('width', Math.min(100, total * 100 / cfg.cap) + '%')));
        }
        var index = selected.$set ? $sets.find('.bld-set').index(selected.$set) : 0;
        var set = data.ad_sets[index];
        if (set) {
            var a = audienceOf(set);
            $box.append($('<div class="mt-2">').append($('<strong>').text('Who sees ' + (set.name || 'ad set ' + (index + 1)) + ': ')).append($('<span>').text(a ? a.who : 'pick a saved audience.')));
        }
    }

    function previewAd() {
        if (selected.$ad) { return selected.$ad; }
        return (selected.$set || $sets.find('.bld-set').first()).find('.bld-ad').first();
    }

    function renderPreview() {
        var $box = $('#bldPreview').empty();
        var $ad = previewAd();
        if (!$ad.length) { return; }
        var ad = collectAd($ad);
        var page = cfg.pageName || 'Your Page';
        var tall = previewMode === 'story' || previewMode === 'reel';
        var cta = ctaLabels[ad.cta] || ad.cta || '';

        var $media = $('<div class="ads-media">');
        if (ad.format === 'post') {
            $media.append($('<span class="small text-center p-3">').text('Existing Page post ' + (ad.post_id || '(no id yet)')));
        } else if (ad.image_file) {
            $media.append($('<img alt="">').attr('src', base + '/builder/image/' + encodeURIComponent(ad.image_file)));
        } else {
            $media.append($('<i class="fas fa-image fa-3x" aria-hidden="true">'));
        }
        var $head = $('<div class="p-2">').append($('<div class="fw-semibold">').text(page)).append($('<div class="small text-muted">').text('Sponsored'));
        var $phone = $('<div class="ads-phone">').toggleClass('ads-phone-tall', tall);

        if (tall) {
            $phone.append($('<div class="ads-story">').append($media).append($('<div class="ads-story-text">')
                .append($('<div class="fw-semibold">').text(page + ' · Sponsored'))
                .append($('<div class="small ads-clamp">').text(ad.primary_text))
                .append($('<span class="badge bg-light text-dark w-100 mt-2 p-2">').text(cta))));
        } else if (previewMode === 'ig') {
            $phone.append($head).append($media)
                .append($('<div class="d-flex justify-content-between p-2 border-bottom fw-semibold">').append($('<span>').text(cta)).append($('<i class="fas fa-chevron-right" aria-hidden="true">')))
                .append($('<div class="p-2 small ads-clamp">').text(ad.primary_text));
        } else {
            $phone.append($head).append($('<div class="px-2 pb-2 small ads-clamp">').text(ad.primary_text)).append($media)
                .append($('<div class="d-flex justify-content-between align-items-center gap-2 p-2 bg-light">')
                    .append($('<div class="min-w-0">').append($('<div class="small fw-semibold text-truncate">').text(ad.headline)).append($('<div class="small text-muted text-truncate">').text(ad.description)))
                    .append($('<span class="badge bg-white text-dark border p-2 flex-shrink-0">').text(cta)));
        }
        $box.append($phone);
    }

    function node(cls, icon, text) {
        return $('<button type="button" class="ads-node">').addClass(cls)
            .append($('<i aria-hidden="true">').addClass(icon)).append($('<span class="text-truncate">').text(text));
    }

    function renderTree() {
        var $tree = $('#bldTree').empty();
        $tree.append(node('', 'fas fa-bullhorn', 'Campaign').toggleClass('active', selected.type === 'campaign').on('click', function () { select('campaign'); }));
        $sets.find('.bld-set').each(function (i) {
            var $s = $(this);
            $tree.append(node('ads-node-set', 'fas fa-users', $s.find('.bld-set-name').val() || 'Ad set ' + (i + 1))
                .toggleClass('active', selected.type === 'set' && $s.is(selected.$set)).on('click', function () { select('set', $s); }));
            $s.find('.bld-ad').each(function (j) {
                var $a = $(this);
                $tree.append(node('ads-node-ad', 'fas fa-image', $a.find('.bld-ad-name').val() || 'Ad ' + (j + 1))
                    .toggleClass('active', selected.type === 'ad' && $a.is(selected.$ad)).on('click', function () { select('ad', $s, $a); }));
            });
            if (cfg.editable) {
                $tree.append(node('ads-node-ad text-muted', 'fas fa-plus', 'Add ad').on('click', function () {
                    var $new = addAd($s);
                    if ($new) { select('ad', $s, $new); }
                }));
            }
        });
    }

    /** Only the part picked in the tree is on screen; every field stays in the page and is saved. */
    function showSelected() {
        $('#bldCampaign').toggleClass('d-none', selected.type !== 'campaign');
        $sets.find('.bld-set').each(function () {
            var $s = $(this);
            var mine = $s.is(selected.$set);
            $s.toggleClass('d-none', !mine);
            if (!mine) { return; }
            var onAd = selected.type === 'ad';
            $s.find('.bld-set-fields').toggleClass('d-none', onAd);
            $s.find('.bld-ads-wrap').toggleClass('d-none', !onAd);
            $s.find('.bld-dup-set, .bld-remove-set').toggleClass('d-none', onAd);
            $s.find('.bld-ad').each(function () { $(this).toggleClass('d-none', !$(this).is(selected.$ad)); });
        });
    }

    function refreshSide() {
        var data = collect();
        renderTree();
        renderChecks(data);
        renderSummary(data);
        renderPreview();
    }

    function refreshLayout() {
        // What was selected may have been removed.
        if (selected.$set && !$.contains(document, selected.$set[0])) {
            selected = { type: 'campaign', $set: null, $ad: null };
        } else if (selected.$ad && !$.contains(document, selected.$ad[0])) {
            selected = { type: 'set', $set: selected.$set, $ad: null };
        }
        showSelected();
        refreshSide();
    }

    /* ---------- Events ---------- */

    $('#bldObjective').on('change', function () {
        $sets.find('.bld-set').each(function () { refreshSet($(this)); });
    });
    $('#bldAddSet').on('click', function () {
        var $new = addSet();
        renumber();
        if ($new) { select('set', $new); }
    });
    // Not 'change' on text boxes: it fires on blur and would rebuild the tree under the click that caused the blur.
    $page.on('input', 'input, textarea', refreshSide);
    $page.on('change', 'select, input[type="checkbox"], input[type="radio"]', refreshSide);
    $('#bldPreviewTabs').on('click', 'button', function () {
        $('#bldPreviewTabs button').removeClass('active');
        previewMode = $(this).addClass('active').data('mode');
        renderPreview();
    });
    $sets.on('click', '.bld-dup-set', function () {
        var copy = collectSet($(this).closest('.bld-set'));
        copy.name = (copy.name + ' copy').slice(0, 150);
        var $new = addSet(copy);
        renumber();
        if ($new) { select('set', $new); }
    });
    $sets.on('click', '.bld-dup-ad', function () {
        var $set = $(this).closest('.bld-set');
        var copy = collectAd($(this).closest('.bld-ad'));
        copy.name = (copy.name + ' copy').slice(0, 150);
        var $new = addAd($set, copy);
        if ($new) { select('ad', $set, $new); }
    });

    $sets.on('change', '.bld-destination, .bld-budget-type, .bld-bid', function () { refreshSet($(this).closest('.bld-set')); });

    /* Lead forms of the Page chosen in Ad settings. */
    $sets.on('click', '.bld-load-forms', function () {
        var $box = $(this).closest('.bld-form-box');
        var $btn = $(this);
        $.ajax({
            url: base + '/lead-forms', method: 'GET', dataType: 'json',
            beforeSend: function () { $btn.prop('disabled', true); },
            complete: function () { $btn.prop('disabled', false); },
            error: function (xhr) { APP.toast(errorMessage(xhr, 'Could not load the lead forms.'), 'error'); }
        }).done(function (res) {
            var forms = (res && res.data && res.data.forms) || [];
            if (!forms.length) { APP.toast((res && res.message) || 'No active lead form found.', 'warning'); return; }
            options($box.find('.bld-form-pick'), [{ value: '', label: 'Choose a form' }].concat(forms.map(function (f) { return { value: f.id, label: f.name }; })), $box.find('.bld-form-id').val()).removeClass('d-none');
        });
    });
    $sets.on('change', '.bld-form-pick', function () {
        $(this).closest('.bld-form-box').find('.bld-form-id').val($(this).val());
    });
    $sets.on('change', '.bld-format', function () { refreshAd($(this).closest('.bld-set'), $(this).closest('.bld-ad')); });
    $sets.on('change', '.bld-pl-mode', function () {
        var $s = $(this).closest('.bld-set');
        $s.find('.bld-pl-manual').toggleClass('d-none', $s.find('.bld-pl-mode:checked').val() !== 'manual');
    });
    $sets.on('click', '.bld-add-ad', function () {
        var $set = $(this).closest('.bld-set');
        var $new = addAd($set);
        if ($new) { select('ad', $set, $new); }
    });
    $sets.on('click', '.bld-remove-ad', function () {
        var $ad = $(this).closest('.bld-ad');
        APP.confirm({ title: 'Remove this ad?', text: 'It is removed from the draft when you save.', confirmText: 'Remove' }).then(function (r) {
            if (r.isConfirmed) { $ad.remove(); refreshLayout(); }
        });
    });
    $sets.on('click', '.bld-remove-set', function () {
        var $set = $(this).closest('.bld-set');
        APP.confirm({ title: 'Remove this ad set?', text: 'The ad set and its ads are removed from the draft when you save.', confirmText: 'Remove' }).then(function (r) {
            if (r.isConfirmed) { $set.remove(); renumber(); refreshLayout(); }
        });
    });

    $sets.on('change', '.bld-upload', function () {
        var input = this;
        var $ad = $(input).closest('.bld-ad');
        if (!input.files || !input.files[0]) { return; }
        var fd = new FormData();
        fd.append('image', input.files[0]);
        $.ajax({
            url: base + '/builder/upload', method: 'POST', data: fd, processData: false, contentType: false, dataType: 'json',
            beforeSend: function (xhr) {
                $(input).prop('disabled', true);
                csrf(xhr);
            },
            complete: function () { $(input).prop('disabled', false).val(''); },
            error: function (xhr) { APP.toast(errorMessage(xhr, 'The image could not be uploaded.'), 'error'); }
        }).done(function (res) {
            var file = res && res.data && res.data.file;
            if (!file) { return; }
            $ad.find('.bld-image-file').val(file);
            $ad.find('img').attr('src', base + '/builder/image/' + encodeURIComponent(file)).removeClass('d-none');
            refreshSide();
            APP.toast('Image uploaded.', 'success');
        });
    });

    /** Server messages start with "Ad set 2: ad 1:"; open that part so the field is on screen. */
    function showProblem(message) {
        var at = /^Ad set (\d+): (?:ad (\d+): )?/.exec(message);
        if (!at) { return; }
        var $set = $sets.find('.bld-set').eq(Number(at[1]) - 1);
        if (!$set.length) { return; }
        var $ad = at[2] ? $set.find('.bld-ad').eq(Number(at[2]) - 1) : null;
        select($ad && $ad.length ? 'ad' : 'set', $set, $ad);
    }

    $('#bldSave').on('click', function () {
        var $btn = $(this);
        $.ajax({
            url: base + '/builder/save', method: 'POST', dataType: 'json',
            data: { campaign: JSON.stringify(collect()) },
            beforeSend: function (xhr) { $btn.prop('disabled', true); csrf(xhr); },
            error: function (xhr) {
                $btn.prop('disabled', false);
                var message = errorMessage(xhr, 'The draft could not be saved.');
                showProblem(message);
                APP.toast(message, 'error');
            }
        }).done(function (res) {
            APP.toast((res && res.message) || 'Draft saved.', 'success');
            var id = res && res.data && res.data.id;
            // A new draft stays locked until the page moves to it, so a second click cannot make a second draft.
            if (!id || (cfg.campaign && cfg.campaign.id)) {
                $btn.prop('disabled', false);
            } else {
                window.setTimeout(function () { window.location.href = base + '/builder/' + id; }, 700);
            }
        });
    });

    /* ---------- Start ---------- */

    var c = cfg.campaign;
    if (c) {
        $('#bldName').val(c.name);
        $('#bldObjective').val(c.objective);
        $('#bldSpecial').val(c.special_category || '');
    }
    $.each(c && c.ad_sets && c.ad_sets.length ? c.ad_sets : [{}], function (i, set) { addSet(set); });
    if (!cfg.editable) {
        $page.find('input, select, textarea, .bld-add-ad, .bld-remove-ad, .bld-remove-set, .bld-dup-ad, .bld-dup-set').prop('disabled', true);
    }
    refreshLayout();
})(jQuery);
