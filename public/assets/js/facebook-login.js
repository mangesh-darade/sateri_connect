/* Settings > Connections > Facebook login tab: one login for Ads, Social Scheduler and Lead Ads. */
(function ($) {
    'use strict';

    var $page = $('#fbLoginPage');
    if (!$page.length) { return; }

    var base = (APP.baseUrl || '') + '/settings/connections/facebook';
    var appId = String($page.data('app-id') || '');
    var version = String($page.data('version') || 'v26.0');
    var scopes = String($page.data('scopes') || '');
    var $status = $('#fbLoginStatus');

    function errorMessage(xhr, fallback) {
        return (xhr && xhr.responseJSON && xhr.responseJSON.message) || fallback;
    }

    function sendCsrf(xhr) {
        xhr.setRequestHeader($('meta[name="csrf-header"]').attr('content') || APP.csrfHeader || 'X-CSRF-TOKEN', $('meta[name="csrf-token"]').attr('content') || APP.csrfToken || '');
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

    $('#fbLoginStart').on('click', function () {
        var $btn = $(this);
        if (!appId) {
            $status.text('The Meta App ID and App Secret are not set. Ask the platform admin to set them.');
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
            var payload = auth.accessToken
                ? { access_token: auth.accessToken }
                : { code: auth.code };
            $.ajax({
                url: base + '/save',
                method: 'POST',
                data: payload,
                dataType: 'json',
                beforeSend: function (xhr) {
                    sendCsrf(xhr);
                    $btn.prop('disabled', true);
                    $status.text('Saving the login...');
                },
                complete: function () { $btn.prop('disabled', false); },
                error: function (xhr) { $status.text(errorMessage(xhr, 'Facebook login could not be saved.')); }
            }).done(function (res) {
                APP.toast((res && res.message) || 'Facebook login saved.', 'success');
                window.location.reload();
            });
        }, { scope: scopes, auth_type: 'rerequest', return_scopes: true });
    });

    $('#fbLoginRemove').on('click', function () {
        var $btn = $(this);
        APP.confirm({
            title: 'Remove the Facebook login?',
            text: 'Ads, Social Scheduler and Lead Ads will ask for a Facebook login again. Pages, ad accounts and lead workflows already connected keep working.',
            confirmText: 'Remove'
        }).then(function (r) {
            if (!r.isConfirmed) { return; }
            $.ajax({
                url: base + '/logout',
                method: 'POST',
                dataType: 'json',
                beforeSend: function (xhr) {
                    sendCsrf(xhr);
                    $btn.prop('disabled', true);
                },
                complete: function () { $btn.prop('disabled', false); },
                error: function (xhr) { APP.toast(errorMessage(xhr, 'Could not remove the login.'), 'error'); }
            }).done(function (res) {
                APP.toast((res && res.message) || 'Facebook login removed.', 'success');
                window.location.reload();
            });
        });
    });
})(jQuery);
