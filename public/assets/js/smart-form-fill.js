/* Smart form builder: fill the form from pasted JSON or HTML. Nothing is saved until Save is clicked. */
$(function () {
    var $fields = $('#sfFields');
    if (!$fields.length) return;
    var TYPES = ['name', 'mobile', 'email', 'text', 'select', 'textarea', 'number', 'url', 'slot'];

    function clean(text) {
        return String(text || '').replace(/\*/g, '').replace(/\s+/g, ' ').trim();
    }

    function labelOf(el, doc) {
        var label = el.id ? doc.querySelector('label[for="' + window.CSS.escape(el.id) + '"]') : null;
        var box = el.parentElement;
        label = label || el.closest('label');
        // Walk up only while the box holds this one control, so a neighbour's label is never taken.
        while (!label && box && box.querySelectorAll('input:not([type=hidden]), select, textarea').length === 1) {
            label = box.querySelector('label');
            box = box.parentElement;
        }
        if (label) {
            var copy = label.cloneNode(true);
            $(copy).find('input, select, textarea').remove();
            return clean(copy.textContent);
        }
        return clean(el.getAttribute('placeholder') || el.getAttribute('name'));
    }

    function fieldType(el, label) {
        var type = el.tagName === 'INPUT' ? (el.getAttribute('type') || 'text').toLowerCase() : el.tagName.toLowerCase();
        var hint = (label + ' ' + (el.getAttribute('name') || '')).toLowerCase();
        if (type === 'select' || type === 'textarea' || type === 'email' || type === 'url') return type;
        if (type === 'tel' || /mobile|whatsapp|phone/.test(hint)) return 'mobile';
        if (type === 'number') return 'number';
        if (/^(full |your )?name\b/.test(hint)) return 'name';
        return 'text';
    }

    function fromHtml(text) {
        // DOMParser never runs scripts or loads images from the pasted text.
        var doc = new DOMParser().parseFromString(text, 'text/html');
        var data = {fields: [], settings: {}};
        doc.querySelectorAll('input, select, textarea').forEach(function (el) {
            var type = (el.getAttribute('type') || '').toLowerCase();
            if (['hidden', 'submit', 'button', 'reset', 'checkbox', 'radio', 'password', 'file', 'image'].indexOf(type) !== -1) return;
            var label = labelOf(el, doc);
            var field = {
                label: label,
                type: fieldType(el, label),
                key: el.getAttribute('name') || '',
                required: el.hasAttribute('required') || /\*/.test((el.closest('div') || el).textContent),
                placeholder: el.getAttribute('placeholder') || ''
            };
            if (field.type === 'select') {
                field.options = [];
                el.querySelectorAll('option').forEach(function (option) {
                    var value = option.hasAttribute('value') ? option.getAttribute('value') : clean(option.textContent);
                    if (value !== '') field.options.push({key: value, value: clean(option.textContent)});
                });
            }
            data.fields.push(field);
        });
        var title = doc.querySelector('h1, h2, h3');
        if (title) data.name = clean(title.textContent);
        var button = doc.querySelector('button[type=submit], input[type=submit]');
        if (button) data.settings.button_text = clean(button.value || button.textContent);
        var css = Array.prototype.map.call(doc.querySelectorAll('style'), function (s) { return s.textContent; }).join('\n').trim();
        if (css) data.settings.css = css;
        return data;
    }

    function setRow($row, field) {
        var type = TYPES.indexOf(field.type) !== -1 ? field.type : 'text';
        $row.find('[name^="field_label"]').val(field.label || field.key || 'Field');
        $row.find('.sf-type').val(type);
        $row.find('[name^="field_key"]').val(field.key || '');
        $row.find('input[type=checkbox][name^="field_required"]').prop('checked', type === 'mobile' || !!field.required);
        $row.find('[name^="field_placeholder"]').val(field.placeholder || '');
        $row.find('[name^="field_width"]').val(field.width === 'half' ? 'half' : 'full');
        $row.find('.sf-type').trigger('change');
        $row.find('.sf-option-list').empty();
        if (type === 'slot' && field.days) {
            $row.find('.sf-days input').each(function () {
                $(this).prop('checked', field.days.map(Number).indexOf(Number(this.value)) !== -1);
            });
        }
        if (type !== 'select' && type !== 'slot') return;
        (field.options || []).forEach(function (option) {
            if (typeof option !== 'object' || option === null) option = {key: option, value: option};
            $row.find('.sf-add-option').trigger('click');
            var $option = $row.find('.sf-option').last();
            $option.find('.sf-option-key').val(option.key);
            $option.find('.sf-option-value').val(option.value);
        });
    }

    function fillFields(list) {
        var $mobile = $fields.find('.sf-type').filter(function () { return this.value === 'mobile'; }).closest('.sf-field').first().detach();
        var mobileUsed = false;
        $fields.empty();
        list.forEach(function (field) {
            if (!field || typeof field !== 'object') return;
            if (field.type === 'mobile' && !mobileUsed) {
                mobileUsed = true;
                $fields.append($mobile);
                setRow($mobile, field);
                return;
            }
            $('#sfAddField').trigger('click');
            setRow($fields.find('.sf-field').last(), field.type === 'mobile' ? $.extend({}, field, {type: 'text'}) : field);
        });
        if (!mobileUsed) $fields.prepend($mobile);
    }

    function fill(data) {
        var settings = data.settings || {};
        if (data.name) $('#sfName').val(String(data.name).slice(0, 120));
        if (data.success_message) $('#sfThanks').val(data.success_message);
        if (data.design && $('#sfDesign option[value="' + window.CSS.escape(data.design) + '"]').length) $('#sfDesign').val(data.design);
        if (settings.subtitle) $('#sfSubtitle').val(settings.subtitle);
        if (settings.button_text) $('#sfButton').val(settings.button_text);
        if (/^#[0-9a-f]{6}$/i.test(settings.color || '')) {
            $('#sfColor').val(settings.color);
            $('#sfUseColor').prop('checked', true);
        }
        if (settings.css) $('#sfCss').val(settings.css);
        if (data.fields && data.fields.length) fillFields(data.fields);
    }

    $('#sfFill').on('click', function () {
        var text = $.trim($('#sfSource').val());
        var data = null;
        if (text.charAt(0) === '{') {
            try {
                data = JSON.parse(text);
            } catch (e) {
                APP.toast('This JSON is not valid.', 'error');
                return;
            }
        } else if (text.charAt(0) === '<') {
            data = fromHtml(text);
        }
        if (!data || !(Array.isArray(data.fields) && data.fields.length) && !data.settings && !data.design) {
            APP.toast('Paste form JSON, or HTML that has input fields.', 'error');
            return;
        }
        APP.confirm({title: 'Fill the form?', text: 'The fields on this screen will be replaced. Nothing is saved until you click Save.', confirmText: 'Fill'}).then(function (result) {
            if (!result.isConfirmed) return;
            fill(data);
            var count = $fields.find('.sf-field').length;
            APP.toast(count > 20 ? 'Filled. Only the first 20 fields are saved.' : 'Filled. Check the fields and click Save.', count > 20 ? 'warning' : 'success');
        });
    });
});
