<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($title) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?= base_url('assets/css/smart-form.css') ?>?v=<?= @filemtime(FCPATH . 'assets/css/smart-form.css') ?>">
</head>
<?php
$design   = is_array($form) ? (string) ($form['design'] ?? 'classic') : 'classic';
$settings = \App\Libraries\SmartFormService::normalizeSettings($form['settings'] ?? []);
$hasHalf  = in_array('half', array_column($fields, 'width'), true);
$slot     = null;
foreach ($fields as $field) {
    if (($field['type'] ?? '') === 'slot') {
        $slot = $field;
    }
}
$showForm = is_array($form) && ! $done && (string) ($form['status'] ?? '') === 'active';
$twoSides = $showForm && $slot !== null;
$icons    = $design === 'booking';
?>
<?php if ($icons): ?>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.5.2/css/all.min.css">
<?php endif; ?>
<?php if (isset($settings['css'])): ?>
    <style><?= $settings['css'] /* "<" already removed by normalizeSettings */ ?></style>
<?php endif; ?>
<body class="sf-page sf-design-<?= esc($design, 'attr') ?>"<?= $design === 'dark' ? ' data-bs-theme="dark"' : '' ?>>
<main class="container py-5" style="max-width: <?= $twoSides ? '1040px' : ($hasHalf ? '720px' : '520px') ?><?= isset($settings['color']) ? '; --sf-color: ' . esc($settings['color']) : '' ?>">
    <div class="card shadow-sm">
        <div class="card-body p-4">
            <?php $headData = ['title' => $title, 'subtitle' => $done ? '' : (string) ($settings['subtitle'] ?? ''), 'notice' => $notice, 'done' => $done]; ?>
            <?php if (! $twoSides): ?>
                <?= view('smart_forms/_public_head', $headData, ['saveData' => false]) ?>
            <?php endif; ?>
            <?php if ($showForm): ?>
                <form method="post" action="<?= esc(site_url('f/' . $form['slug']) . ($tenant !== '' ? '?t=' . rawurlencode($tenant) : '')) ?>">
                    <?php if ($tenant !== ''): ?>
                        <input type="hidden" name="t" value="<?= esc($tenant) ?>">
                    <?php endif; ?>
                    <?php if ($twoSides): ?>
                    <div class="row g-4">
                        <div class="col-lg-6">
                            <?= view('smart_forms/_slot', ['field' => $slot, 'taken' => $taken ?? []], ['saveData' => false]) ?>
                        </div>
                        <div class="col-lg-6">
                            <?= view('smart_forms/_public_head', $headData, ['saveData' => false]) ?>
                            <div class="sf-slot-picked d-none" id="sfSlotPicked"></div>
                    <?php endif; ?>
                    <div class="row gx-3">
                    <?php foreach ($fields as $field): ?>
                        <?php if (($field['type'] ?? '') === 'slot') { continue; } ?>
                        <?php $key = (string) ($field['key'] ?? ''); ?>
                        <?php $hint = (string) ($field['placeholder'] ?? ''); ?>
                        <div class="mb-3 <?= ($field['width'] ?? '') === 'half' ? 'col-md-6' : 'col-12' ?>">
                            <label class="form-label" for="f-<?= esc($key) ?>"><?= esc((string) ($field['label'] ?? $key)) ?><?= ! empty($field['required']) ? ' *' : '' ?></label>
                            <?php $icon = $icons ? \App\Libraries\SmartFormService::fieldIcon($field) : ''; ?>
                            <?php if ($icon !== ''): ?>
                                <div class="sf-icon-box"><i class="fas <?= $icon ?>" aria-hidden="true"></i>
                            <?php endif; ?>
                            <?php if (($field['type'] ?? '') === 'mobile'): ?>
                                <div class="input-group">
                                    <select class="form-select" id="countryCodeSelect" name="country_code" style="max-width: 7.5rem" required>
                                        <?php foreach ($countries as $country): ?>
                                            <option value="<?= esc((string) $country['dial_code']) ?>"
                                                    data-min="<?= (int) ($country['min_digits'] ?? 10) ?>"
                                                    data-max="<?= (int) ($country['max_digits'] ?? 10) ?>"
                                                    data-name="<?= esc((string) ($country['name'] ?? '')) ?>"
                                                    <?= (string) $country['dial_code'] === '91' ? 'selected' : '' ?>>
                                                +<?= esc((string) $country['dial_code']) ?> <?= esc((string) ($country['iso2'] ?? '')) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input class="form-control" id="f-<?= esc($key) ?>" name="f[<?= esc($key) ?>]" type="text" inputmode="tel"
                                           placeholder="10 digits" <?= ! empty($field['required']) ? 'required' : '' ?>
                                           value="<?= esc(old('f.' . $key, '')) ?>">
                                </div>
                                <div class="form-text" id="mobileDigitHint"></div>
                            <?php elseif (($field['type'] ?? '') === 'select'): ?>
                                <select class="form-select" id="f-<?= esc($key) ?>" name="f[<?= esc($key) ?>]" <?= ! empty($field['required']) ? 'required' : '' ?>>
                                    <option value="">Select</option>
                                    <?php foreach (\App\Libraries\SmartFormService::normalizeOptions($field['options'] ?? []) as $option): ?>
                                        <option value="<?= esc($option['key']) ?>" <?= old('f.' . $key, '', false) === $option['key'] ? 'selected' : '' ?>><?= esc($option['value']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php elseif (($field['type'] ?? '') === 'textarea'): ?>
                                <textarea class="form-control" rows="3" maxlength="2000" id="f-<?= esc($key) ?>" name="f[<?= esc($key) ?>]" placeholder="<?= esc($hint) ?>" <?= ! empty($field['required']) ? 'required' : '' ?>><?= esc(old('f.' . $key, '', false)) ?></textarea>
                            <?php else: ?>
                            <input class="form-control" id="f-<?= esc($key) ?>" name="f[<?= esc($key) ?>]"
                                   type="<?= in_array($field['type'] ?? '', ['email', 'number', 'url'], true) ? esc($field['type']) : 'text' ?>"
                                   placeholder="<?= esc($hint) ?>"
                                   <?= ! empty($field['required']) ? 'required' : '' ?>
                                   value="<?= esc(old('f.' . $key, '')) ?>">
                            <?php endif; ?>
                            <?php if ($icon !== ''): ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    </div>
                    <?php if (empty($captchaReady)): ?>
                        <div class="alert alert-warning">This form cannot be submitted until Google reCAPTCHA is saved in Smart Forms.</div>
                    <?php else: ?>
                        <div class="mb-3">
                            <div class="g-recaptcha" data-sitekey="<?= esc($captchaKey) ?>"></div>
                        </div>
                        <button class="btn sf-submit w-100" type="submit"><?= esc($settings['button_text'] ?? 'Submit') ?></button>
                    <?php endif; ?>
                    <?php if ($twoSides): ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </form>
                <?php if ($twoSides): ?>
                    <script src="<?= base_url('assets/js/smart-form-slot.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/smart-form-slot.js') ?>"></script>
                <?php endif; ?>
                <?php if (! empty($captchaReady)): ?>
                <script src="https://www.google.com/recaptcha/api.js" async defer></script>
                <script>
                (function () {
                    var select = document.getElementById('countryCodeSelect');
                    var mobile = document.getElementById('f-mobile');
                    var hint = document.getElementById('mobileDigitHint');
                    if (!select || !mobile || !hint) return;

                    function rule() {
                        var opt = select.options[select.selectedIndex];
                        var min = parseInt(opt.getAttribute('data-min'), 10) || 10;
                        var max = parseInt(opt.getAttribute('data-max'), 10) || 10;
                        var label = min === max ? (min + ' digits') : (min + '–' + max + ' digits');
                        mobile.placeholder = label;
                        if (!String(mobile.value || '').replace(/\D/g, '')) {
                            hint.textContent = '';
                            hint.className = 'form-text';
                        }
                        return { min: min, max: max, dial: String(select.value || ''), label: label };
                    }

                    function localDigits() {
                        var r = rule();
                        var val = String(mobile.value || '').replace(/\D/g, '');
                        if (r.dial && val.indexOf(r.dial) === 0 && (val.length - r.dial.length) >= r.min && (val.length - r.dial.length) <= r.max) {
                            val = val.substring(r.dial.length);
                            mobile.value = val;
                        }
                        return { digits: val, rule: r };
                    }

                    function show(ok, text) {
                        hint.className = 'form-text ' + (ok ? 'text-success' : 'text-danger');
                        hint.textContent = text;
                        mobile.classList.toggle('is-invalid', !ok);
                        mobile.classList.toggle('is-valid', ok);
                    }

                    function check() {
                        var got = localDigits();
                        if (!got.digits) {
                            rule();
                            mobile.classList.remove('is-invalid', 'is-valid');
                            return true;
                        }
                        var len = got.digits.length;
                        var r = got.rule;
                        if (len < r.min || len > r.max) {
                            var exp = r.min === r.max ? r.min + ' digits' : r.min + ' to ' + r.max + ' digits';
                            show(false, '+' + r.dial + ' needs ' + exp + '. You entered ' + len + '.');
                            return false;
                        }
                        show(true, 'Valid: +' + r.dial + ' ' + got.digits);
                        return true;
                    }

                    select.addEventListener('change', check);
                    mobile.addEventListener('input', check);
                    mobile.form.addEventListener('submit', function (e) {
                        if (!check()) {
                            e.preventDefault();
                            return;
                        }
                        if (window.grecaptcha && !grecaptcha.getResponse()) {
                            e.preventDefault();
                            hint.className = 'form-text text-danger';
                            hint.textContent = 'Please confirm you are not a robot.';
                        }
                    });
                    rule();
                })();
                </script>
                <?php endif; ?>
            <?php elseif (! is_array($form)): ?>
                <p class="text-muted mb-0">This link is not valid.</p>
            <?php elseif (! $done): ?>
                <p class="text-muted mb-0">This form is paused.</p>
            <?php endif; ?>
        </div>
    </div>
</main>
<script src="<?= base_url('assets/js/smart-form-public.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/smart-form-public.js') ?>"></script>
</body>
</html>
