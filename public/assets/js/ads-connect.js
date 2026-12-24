/* Ads > Ad settings > Meta connection: Facebook login, asset pickers, diagnostics. */
(function ($) {
    'use strict';

    var $card = $('#adsConnectCard');
    if (!$card.length) { return; }

    var base = (APP.baseUrl || '') + '/ads/connect';
    var appId = String($card.data('app-id') || '');
    var version = String($card.data('version') || 'v26.0');
    var scopes = String($card.data('scopes') || 'ads_management,ads_read,business_management,pages_show_list,pages_read_engagement');
    var savedLogin = String($card.data('saved-login') || '') === '1';
    var $status = $('#adsConnStatus');
    var accounts = [];
    var pages = [];

    function errorMessage(xhr, fallback) {
        return (xhr && xhr.responseJSON && xhr.responseJSON.message) || fallback;
    }

    function fill($sel, rows, placeholder, label) {
        $sel.empty().append($('<option value="">').text(placeholder));
        $.each(rows || [], function (i, row) {
            $sel.append($('<option>').val(row.id).text(label ? label(row) : row.name));
        });
        $sel.prop('disabled', !(rows && rows.length));
    }

    function loadSdk() {
        if (window.FB || !appId) { return; }
        window.fbAsyncInit = function () {
            FB.init({ appId: appId, cookie: true, xfbml: false, version: version });
        };
        var script = document.createElement('script');
        script.async = true;
        script.src = 'https://connect.facebook.net/en_US/sdk.js';
        document.head.appendChild(script);
    }
    loadSdk();

    /* ---------- Step 1: login ---------- */

    function showPortfolios(res) {
        var data = (res && res.data) || {};
        $status.text((data.user_name ? 'Logged in as ' + data.user_name + '. ' : '') + 'Choose the portfolio and ad account.');
        $('#adsConnMissing').toggleClass('d-none', !(data.missing_permissions || []).length)
            .text('Not allowed in the login: ' + (data.missing_permissions || []).join(', ') + '. Without ads_management campaigns cannot be created. Click Use another Facebook account and allow them.');
        fill($('#adsConnBusiness'), data.businesses || [], 'Choose a portfolio');
        fill($('#adsConnAccount'), [], 'Choose a portfolio first');
        fill($('#adsConnPage'), [], 'Choose an ad account first');
        fill($('#adsConnPixel'), [], 'Choose an ad account first');
        fill($('#adsConnCatalog'), [], 'Choose an ad account first');
        $('#adsConnSave').prop('disabled', true);
        $('#adsConnPicker').removeClass('d-none');
    }

    $('#adsConnLogin').on('click', function () {
        if (!savedLogin) {
            facebookLogin();
            return;
        }
        // The Facebook login saved from Social Scheduler or Lead Ads: no new login popup.
        $status.text('Loading your portfolios...');
        APP.post(base + '/login', { reuse: 1 })
            .done(showPortfolios)
            .fail(function (xhr) {
                savedLogin = false;
                $('#adsConnLogin').html('<i class="fab fa-facebook me-1"></i> Connect with Facebook');
                $('#adsConnNewLogin').remove();
                $status.text(errorMessage(xhr, 'The saved Facebook login could not be used. Click Connect with Facebook to log in.'));
            });
    });

    $('#adsConnNewLogin').on('click', function () {
        facebookLogin();
    });

    function facebookLogin() {
        if (!appId) {
            $status.text('The Meta App ID and App Secret are not set. Ask the platform admin to set them in Settings.');
            return;
        }
        if (!window.FB) {
            $status.text('Facebook login is still loading. Click again in a second.');
            loadSdk();
            return;
        }
        FB.login(function (response) {
            var auth = response && response.authResponse;
            if (!auth || (!auth.code && !auth.accessToken)) {
                $status.text('Facebook login was cancelled.');
                return;
            }
            $status.text('Loading your portfolios...');
            var payload = auth.accessToken
                ? { access_token: auth.accessToken }
                : { code: auth.code, redirect_uri: window.location.href.split('#')[0] };
            APP.post(base + '/login', payload)
                .done(showPortfolios)
                .fail(function (xhr) { $status.text(errorMessage(xhr, 'Facebook login failed.')); });
        }, { scope: scopes, auth_type: 'rerequest', return_scopes: true });
    }

    /* ---------- Step 2: ad accounts ---------- */

    $('#adsConnBusiness').on('change', function () {
        var business = $(this).val();
        fill($('#adsConnAccount'), [], business ? 'Loading...' : 'Choose a portfolio first');
        if (!business) { return; }
        APP.post(base + '/accounts', { business: business })
            .done(function (res) {
                accounts = (res && res.data && res.data.accounts) || [];
                fill($('#adsConnAccount'), accounts, accounts.length ? 'Choose an ad account' : 'No ad account in this portfolio', function (a) {
                    return a.name + ' (' + a.currency + ', ' + a.status + ')';
                });
            })
            .fail(function (xhr) { APP.toast(errorMessage(xhr, 'Could not load ad accounts'), 'error'); });
    });

    /* ---------- Step 3: page, pixel, catalogue ---------- */

    $('#adsConnAccount').on('change', function () {
        var id = $(this).val();
        var account = accounts.filter(function (a) { return a.id === id; })[0];
        $('#adsConnAccountNote').text(account ? account.timezone + (account.active ? '' : ' - this account is not active, ads cannot run until it is fixed in Meta.') : '');
        if (!id) { return; }
        fill($('#adsConnPage'), [], 'Loading...');
        APP.post(base + '/assets', { business: $('#adsConnBusiness').val(), account: id })
            .done(function (res) {
                var data = (res && res.data) || {};
                pages = data.pages || [];
                fill($('#adsConnPage'), pages, pages.length ? 'Choose a Page' : 'No Page found', function (p) {
                    return p.name + (p.ig_username ? ' (Instagram @' + p.ig_username + ')' : '');
                });
                fill($('#adsConnPixel'), data.pixels || [], (data.pixels || []).length ? 'No pixel' : 'No pixel on this ad account');
                $('#adsConnPixel').prop('disabled', !(data.pixels || []).length);
                fill($('#adsConnCatalog'), data.catalogs || [], (data.catalogs || []).length ? 'No catalogue' : 'No catalogue found');
                $('#adsConnSave').prop('disabled', true);
                // The Page already connected in Social Scheduler is picked for the user
                var known = String($('#adsConnectCard').data('page') || '');
                if (known && pages.some(function (p) { return p.id === known; })) {
                    $('#adsConnPage').val(known).trigger('change');
                }
            })
            .fail(function (xhr) { APP.toast(errorMessage(xhr, 'Could not load Pages'), 'error'); });
    });

    $('#adsConnPage').on('change', function () {
        var id = $(this).val();
        var page = pages.filter(function (p) { return p.id === id; })[0];
        $('#adsConnIgNote').text(page ? (page.ig_id ? 'Instagram account linked: @' + (page.ig_username || page.ig_id) : 'No Instagram business account linked to this Page.') : '');
        $('#adsConnSave').prop('disabled', !id);
    });

    /* ---------- Step 4: save ---------- */

    $('#adsConnSave').on('click', function () {
        var $btn = $(this).prop('disabled', true);
        APP.post(base + '/save', {
            business: $('#adsConnBusiness').val(),
            account: $('#adsConnAccount').val(),
            page: $('#adsConnPage').val(),
            pixel: $('#adsConnPixel').val() || '',
            catalog: $('#adsConnCatalog').val() || ''
        })
            .done(function (res) {
                APP.toast((res && res.message) || 'Saved', 'success');
                window.setTimeout(function () { window.location.reload(); }, 700);
            })
            .fail(function (xhr) {
                APP.toast(errorMessage(xhr, 'Could not save the connection'), 'error');
                $btn.prop('disabled', false);
            });
    });

    /* ---------- Diagnostics and disconnect ---------- */

    function money(minor, currency) {
        return (currency || '') + ' ' + (Number(minor || 0) / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    $('#adsConnTest').on('click', function () {
        var $btn = $(this).prop('disabled', true);
        $status.text('Checking with Meta...');
        APP.post(base + '/test', {})
            .done(function (res) {
                var data = (res && res.data) || {};
                var $list = $('#adsConnCheckList').empty();
                var css = { ok: 'success', warn: 'warning', fail: 'danger' };
                $.each(data.checks || [], function (i, c) {
                    $list.append($('<li class="list-group-item d-flex gap-2 align-items-start">')
                        .append($('<span class="badge">').addClass('bg-' + (css[c.state] || 'secondary')).text(c.state === 'ok' ? 'OK' : (c.state === 'warn' ? 'Check' : 'Problem')))
                        .append($('<div>').append($('<strong>').text(c.name + ': ')).append($('<span>').text(c.message))));
                });
                var s = data.spend;
                var $spend = $('#adsConnSpend').empty();
                if (s) {
                    $spend.append($('<div>').text('App limit (per campaign, per day): ' + (s.app_daily_cap > 0 ? (s.currency || 'INR') + ' ' + Number(s.app_daily_cap).toLocaleString('en-IN') : 'not set')))
                        .append($('<div>').text('Meta account spending limit: ' + (s.spend_cap_minor > 0 ? money(s.spend_cap_minor, s.currency) : 'none set on Meta')))
                        .append($('<div>').text('Meta-reported spend against that limit: ' + money(s.amount_spent_minor, s.currency)))
                        .append($('<div class="text-muted">').text('The app limit and the Meta account limit are separate. Meta stops all ads when its account limit is reached.'));
                }
                $('#adsConnChecks').removeClass('d-none');
                $status.text('');
            })
            .fail(function (xhr) { $status.text(errorMessage(xhr, 'The check failed.')); })
            .always(function () { $btn.prop('disabled', false); });
    });

    $('#adsConnRemove').on('click', function () {
        APP.confirm({ title: 'Disconnect Meta?', text: 'The saved access token is removed. Running ads keep running on Meta, but they cannot be launched, paused or synced from here until you connect again.', confirmText: 'Disconnect' })
            .then(function (r) {
                if (!r.isConfirmed) { return; }
                APP.post(base + '/remove', {})
                    .done(function (res) {
                        APP.toast((res && res.message) || 'Disconnected', 'success');
                        window.setTimeout(function () { window.location.reload(); }, 700);
                    })
                    .fail(function (xhr) { APP.toast(errorMessage(xhr, 'Could not disconnect'), 'error'); });
            });
    });
})(jQuery);
