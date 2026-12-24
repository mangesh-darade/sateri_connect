/* Ads > Rules: add, edit, pause and delete alert rules. Rules only notify; the server checks every value again. */
(function ($) {
    'use strict';

    var $page = $('#adsRulesPage');
    if (!$page.length) { return; }

    var base = $page.data('base');
    var $editor = $('#ruleEditor');
    var $form = $('#ruleForm');

    function errorMessage(xhr, fallback) {
        return (xhr && xhr.responseJSON && xhr.responseJSON.message) || fallback;
    }

    function showUnit() {
        var unit = $('#ruleMetric option:selected').data('unit');
        $('#ruleUnit').text(unit === 'money' ? '(' + $('#ruleUnit').data('currency') + ')' : (unit === 'percent' ? '(%)' : '(number)'));
    }

    function clearErrors() {
        $form.find('.is-invalid').removeClass('is-invalid');
        $form.find('.invalid-feedback').text('');
    }

    function openEditor(rule) {
        clearErrors();
        $form[0].reset();
        $form.find('[name="id"]').val(rule ? rule.id : 0);
        if (rule) {
            $('#ruleName').val(rule.name);
            // The rule's campaign may be too old to be in the list; without it, saving would mean "every campaign".
            var campaignId = String(rule.meta_campaign_id || '');
            var $campaign = $('#ruleCampaign');
            if (campaignId && !$campaign.find('option').filter(function () { return this.value === campaignId; }).length) {
                $campaign.append($('<option>').val(campaignId).text(campaignId));
            }
            $campaign.val(campaignId);
            $('#rulePeriod').val(String(rule.period_days));
            $('#ruleMetric').val(rule.metric);
            $('#ruleOperator').val(rule.operator);
            $('#ruleThreshold').val(rule.threshold);
        }
        $('#ruleEditorTitle').text(rule ? 'Edit rule' : 'New rule');
        showUnit();
        $editor.removeClass('d-none');
        $('#ruleName').trigger('focus');
    }

    function closeEditor() {
        $editor.addClass('d-none');
    }

    function postAndReload(url, $btn) {
        // Stays off until the reload, so a second click does not repeat the action.
        $btn.prop('disabled', true);
        APP.post(url, {})
            .done(function (res) {
                APP.toast((res && res.message) || 'Done', 'success');
                window.setTimeout(function () { window.location.reload(); }, 600);
            })
            .fail(function (xhr) {
                $btn.prop('disabled', false);
                APP.toast(errorMessage(xhr, 'Could not do that'), 'error');
            });
    }

    $('#ruleNew').on('click', function () { openEditor(null); });
    $('#ruleClose, #ruleCancel').on('click', closeEditor);
    $('#ruleMetric').on('change', showUnit);

    $page.on('click', '.js-rule-edit', function () {
        openEditor($(this).data('rule'));
    });

    $page.on('click', '.js-rule-toggle', function () {
        postAndReload(base + '/' + $(this).data('id') + '/toggle', $(this));
    });

    $page.on('click', '.js-rule-delete', function () {
        var $btn = $(this);
        var id = $btn.data('id');
        APP.confirm({ title: 'Delete this rule?', text: 'Its alert history is deleted too. Your ads are not changed.', confirmText: 'Delete' })
            .then(function (r) { if (r.isConfirmed) { postAndReload(base + '/' + id + '/delete', $btn); } });
    });

    $form.on('submit', function (e) {
        e.preventDefault();
        var $btn = $('#ruleSave');
        clearErrors();
        if ($.trim($('#ruleName').val()) === '') {
            $('#ruleName').addClass('is-invalid').siblings('.invalid-feedback').text('Give the rule a name.');
            return;
        }

        $btn.prop('disabled', true);
        APP.post(base + '/save', $form.serialize())
            .done(function (res) {
                APP.toast((res && res.message) || 'Saved', 'success');
                window.setTimeout(function () { window.location.reload(); }, 600);
            })
            .fail(function (xhr) {
                $btn.prop('disabled', false);
                var errors = (xhr && xhr.responseJSON && xhr.responseJSON.errors) || {};
                $.each(errors, function (field, msg) {
                    $form.find('[name="' + field + '"]').addClass('is-invalid').siblings('.invalid-feedback').text(msg);
                });
                APP.toast(errorMessage(xhr, 'Could not save the rule'), 'error');
            });
    });
})(jQuery);
