/**
 * Settings -> Meta: "Login with Facebook" to connect the lead Page (no workflow needed).
 * Uses the same endpoints as the workflow builder wizard.
 */
(function ($) {
    'use strict';

    var $card = $('#fbLeadConnect');
    if (!$card.length) {
        return;
    }

    var appId = String($card.data('app-id') || '');
    var configId = String($card.data('config-id') || '');
    var version = String($card.data('version') || 'v21.0');
    var $status = $card.find('.js-fb-status');

    // Same base as the other settings calls (tenant settings, or platform/clients/<key>/settings).
    function url(path) {
        return String(window.SETTINGS_API || '') + path;
    }

    function fail(xhr, fallback) {
        var msg = (xhr && xhr.responseJSON && xhr.responseJSON.message) || fallback;
        $status.text(msg);
        APP.toast(msg, 'error');
    }

    function fill($sel, rows, placeholder) {
        var html = '<option value="">' + $('<div>').text(placeholder).html() + '</option>';
        $.each(rows || [], function (i, row) {
            if (!row || row.id === undefined || row.id === null || String(row.id) === '') {
                return;
            }
            html += '<option value="' + $('<div>').text(row.id).html() + '">' + $('<div>').text(row.name || row.id).html() + '</option>';
        });
        $sel.prop('disabled', false).html(html);
    }

    function loadSdk() {
        if (window.FB || !appId) {
            return;
        }
        window.fbAsyncInit = function () {
            FB.init({ appId: appId, cookie: true, xfbml: false, version: version });
        };
        var script = document.createElement('script');
        script.async = true;
        script.src = 'https://connect.facebook.net/en_US/sdk.js';
        document.head.appendChild(script);
    }

    loadSdk();

    // ---- connected Pages (several per client) ----
    var $pages = $card.find('.js-fb-pages');

    function renderPages(pages, checks) {
        $pages.empty();
        if (!pages.length) {
            $pages.text('No Page connected yet.');
            return;
        }
        var $ul = $('<ul class="list-unstyled mb-0"></ul>');
        $.each(pages, function (i, page) {
            var $li = $('<li class="d-flex align-items-center justify-content-between border-bottom py-1"></li>');
            var $name = $('<span></span>').text((page.name || 'Page') + ' (' + page.page_id + ')');
            if (page.is_default) {
                $name.append($('<span class="badge text-bg-secondary ms-2"></span>').text('Default'));
            }
            var check = checks && checks[page.page_id];
            if (check) {
                $name.append($('<span class="badge ms-2"></span>')
                    .addClass(check.leads ? 'text-bg-success' : 'text-bg-danger')
                    .text(check.leads ? 'Lead forms connected' : (check.error || 'Lead forms NOT connected')));
            }
            var $remove = $('<button type="button" class="btn btn-outline-danger btn-sm js-fb-remove"></button>').text('Remove').attr('data-page', page.page_id);
            $li.append($name, $remove);
            $ul.append($li);
        });
        $pages.append($ul);
    }

    function loadPages(checks) {
        APP.post(url('/fb-pages-list'), {}).done(function (res) {
            renderPages((res.data && res.data.pages) || [], checks);
        }).fail(function () {
            $pages.text('Could not load the Pages.');
        });
    }

    loadPages(null);

    $card.on('click', '.js-fb-check', function () {
        var $btn = $(this);
        $btn.prop('disabled', true);
        APP.post(url('/fb-pages-check'), {}).done(function (res) {
            var map = {};
            $.each((res.data && res.data.pages) || [], function (i, row) {
                map[row.page_id] = row;
            });
            APP.post(url('/fb-pages-list'), {}).done(function (list) {
                renderPages((list.data && list.data.pages) || [], map);
            });
        }).fail(function (xhr) {
            fail(xhr, 'Could not check the Pages.');
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    $card.on('click', '.js-fb-remove', function () {
        var pageId = String($(this).attr('data-page') || '');
        APP.confirm({
            title: 'Remove this Page?',
            text: 'Leads and messages from it stop arriving here.',
            confirmText: 'Remove'
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }
            APP.post(url('/fb-remove-page'), { page_id: pageId }).done(function (res) {
                APP.toast((res && res.message) || 'Page removed.', 'success');
                loadPages(null);
            }).fail(function (xhr) {
                fail(xhr, 'Could not remove the Page.');
            });
        });
    });

    $card.on('click', '.js-fb-login', function () {
        if (!appId) {
            $status.text('Save the Meta App ID and App Secret first.');
            return;
        }
        if (!window.FB) {
            $status.text('Facebook login is still loading. Click again in a second.');
            loadSdk();
            return;
        }
        var options = { return_scopes: true };
        if (configId) {
            options.config_id = configId;
        } else {
            options.auth_type = 'rerequest';
            options.scope = 'pages_show_list,pages_read_engagement,pages_manage_metadata,pages_manage_ads,leads_retrieval,business_management,ads_read';
            if (String($card.data('ads-management')) === '1') {
                options.scope += ',ads_management';
            }
        }
        FB.login(function (response) {
            var auth = response && response.authResponse;
            if (!auth || (!auth.code && !auth.accessToken)) {
                $status.text('Facebook login was cancelled.');
                return;
            }
            $status.text('Loading portfolios...');
            var payload = auth.accessToken
                ? { access_token: auth.accessToken }
                : { code: auth.code, redirect_uri: window.location.href.split('#')[0] };
            APP.post(url('/fb-login'), payload).done(function (res) {
                var data = (res && res.data) || {};
                var businesses = data.businesses || [];
                if (data.profile_pages > 0) {
                    var hasProfile = false;
                    $.each(businesses, function (i, b) {
                        if (b.id === 'profile') {
                            hasProfile = true;
                        }
                    });
                    if (!hasProfile) {
                        businesses.push({ id: 'profile', name: 'Pages on this Facebook profile' });
                    }
                }
                fill($card.find('.js-fb-portfolio'), businesses, businesses.length ? 'Choose a portfolio' : 'No portfolio on this profile');
                fill($card.find('.js-fb-account'), [], 'Choose a portfolio first');
                $card.find('.js-fb-account').prop('disabled', true);
                fill($card.find('.js-fb-page'), [], 'Choose an ad account first');
                $card.find('.js-fb-page').prop('disabled', true);
                $status.text((res && res.message) || 'Choose a portfolio.');
            }).fail(function (xhr) {
                fail(xhr, 'Facebook login failed.');
            });
        }, options);
    });

    $card.on('change', '.js-fb-portfolio', function () {
        var businessId = String($(this).val() || '');
        fill($card.find('.js-fb-page'), [], 'Choose an ad account first');
        $card.find('.js-fb-page').prop('disabled', true);
        if (!businessId) {
            return;
        }
        $status.text('Loading ad accounts...');
        APP.post(url('/fb-accounts'), { business_id: businessId }).done(function (res) {
            var rows = (res.data && res.data.accounts) || [];
            if (!rows.length) {
                rows = [{ id: 'none', name: 'No ad account (Pages only)' }];
            }
            fill($card.find('.js-fb-account'), rows, 'Choose an ad account');
            if (rows.length === 1 && rows[0].id === 'none') {
                $card.find('.js-fb-account').val('none').trigger('change');
            } else {
                $status.text('Choose an ad account.');
            }
        }).fail(function (xhr) {
            fail(xhr, 'Could not load ad accounts.');
        });
    });

    $card.on('change', '.js-fb-account', function () {
        var accountId = String($(this).val() || '');
        var businessId = String($card.find('.js-fb-portfolio').val() || '');
        if (!businessId || !accountId) {
            return;
        }
        $status.text('Loading lead pages...');
        APP.post(url('/fb-pages'), {
            business_id: businessId,
            ad_account_id: accountId === 'none' ? '' : accountId
        }).done(function (res) {
            var rows = (res.data && res.data.pages) || [];
            fill($card.find('.js-fb-page'), rows, rows.length ? 'Choose a lead page' : 'No Page on this account');
            $status.text(rows.length ? 'Choose the Page that collects leads.' : 'No lead Page found.');
        }).fail(function (xhr) {
            fail(xhr, 'Could not load lead pages.');
        });
    });

    $card.on('change', '.js-fb-page', function () {
        var pageId = String($(this).val() || '');
        var accountId = String($card.find('.js-fb-account').val() || '');
        if (!pageId) {
            return;
        }
        $status.text('Connecting the Page...');
        APP.post(url('/fb-connect'), {
            page_id: pageId,
            business_id: String($card.find('.js-fb-portfolio').val() || ''),
            ad_account_id: accountId === 'none' ? '' : accountId
        }).done(function (res) {
            var data = (res && res.data) || {};
            $status.text((res && res.message) || ('Connected: ' + (data.page_name || pageId)));
            APP.toast('Page connected. Every lead form on this Page will now create contacts.', 'success');
            loadPages(null);
            $card.find('.js-fb-forms-link').attr('href', 'https://business.facebook.com/latest/instant_forms/forms?asset_id=' + encodeURIComponent(pageId));
        }).fail(function (xhr) {
            fail(xhr, 'Could not connect the Page.');
        });
    });
}(jQuery));
