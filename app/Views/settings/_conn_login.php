<?php /* Settings > Connections > Facebook login tab. */ ?>
<?php
$uses = [
    ['Ads', 'fas fa-bullhorn', isset($tabs['ads']) ? site_url('settings/connections?tab=ads') : '', $fbLogin['ads'], 'Ad account not chosen'],
    ['Social Scheduler', 'fas fa-calendar-alt', isset($tabs['social']) ? site_url('settings/connections?tab=social') : '', $fbLogin['social'] > 0 ? $fbLogin['social'] . ' account' . ($fbLogin['social'] === 1 ? '' : 's') : '', 'No account yet'],
    ['Lead Ads', 'fab fa-wpforms', isset($tabs['leads']) ? site_url('settings/connections?tab=leads') : '', $fbLogin['lead_flows'] > 0 ? $fbLogin['lead_flows'] . ' lead workflow' . ($fbLogin['lead_flows'] === 1 ? '' : 's') : '', 'No lead workflow yet'],
];
$anyUse = $fbLogin['ads'] !== '' || $fbLogin['social'] > 0 || $fbLogin['lead_flows'] > 0;
if ($fbLogin['saved']) {
    $badgeClass = 'bg-success';
    $badgeText  = 'Connected';
} elseif ($anyUse) {
    $badgeClass = 'bg-warning text-dark';
    $badgeText  = 'Login not saved';
} else {
    $badgeClass = 'bg-secondary';
    $badgeText  = 'Not connected';
}
$expiresText = '';
$expiresSoon = false;
if ($fbLogin['saved']) {
    $expiresText = $fbLogin['expires_at'] > 0 ? 'Valid until ' . date('d M Y', $fbLogin['expires_at']) : 'Does not expire';
    $expiresSoon = $fbLogin['expires_at'] > 0 && $fbLogin['expires_at'] < time() + 7 * 86400;
}
?>
<div id="fbLoginPage" data-app-id="<?= esc($appId, 'attr') ?>" data-version="<?= esc($version, 'attr') ?>" data-scopes="<?= esc($scopes, 'attr') ?>">
    <div class="fb-login-wrap">
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center gap-2">
                <h2 class="card-title mb-0"><i class="fab fa-facebook me-1" aria-hidden="true"></i> Facebook login</h2>
                <span class="badge ms-auto <?= $badgeClass ?>"><?= $badgeText ?></span>
            </div>
            <div class="card-body py-3">
                <?php if ($fbLogin['saved']): ?>
                    <p class="mb-1">Logged in as <strong><?= esc($fbLogin['name'] !== '' ? $fbLogin['name'] : 'a saved account') ?></strong></p>
                    <p class="small mb-3 <?= $expiresSoon ? 'text-danger' : 'text-muted' ?>"><?= esc($expiresText) ?><?= $expiresSoon ? '. Log in again before then.' : '' ?></p>
                <?php elseif ($anyUse): ?>
                    <p class="small text-muted mb-3">The accounts below were connected with separate logins. Log in with Facebook once here to save one login for all three.</p>
                <?php else: ?>
                    <p class="small text-muted mb-3">Log in with Facebook once here. The Ad account, Social accounts and Lead Ads tabs then use this login without a new Facebook login.</p>
                <?php endif; ?>
                <div class="row g-2">
                    <?php foreach ($uses as [$label, $icon, $url, $value, $empty]): ?>
                        <div class="col-md-4">
                            <<?= $url !== '' ? 'a href="' . esc($url, 'attr') . '"' : 'div' ?> class="fb-login-use">
                                <i class="<?= esc($icon, 'attr') ?>" aria-hidden="true"></i>
                                <span>
                                    <span class="fb-login-use-title"><?= esc($label) ?></span>
                                    <span class="fb-login-use-value<?= $value !== '' ? ' is-set' : '' ?>"><?= esc($value !== '' ? $value : $empty) ?></span>
                                </span>
                            </<?= $url !== '' ? 'a' : 'div' ?>>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="small text-muted mt-3 mb-0" id="fbLoginStatus" role="status" aria-live="polite"></p>
            </div>
        </div>

        <?php if ($groups !== []): ?>
        <div class="card mb-3">
            <div class="card-header"><h2 class="card-title mb-0">What this login can do</h2></div>
            <div class="card-body py-2">
                <ul class="list-unstyled mb-0">
                    <?php foreach ($groups as $group): ?>
                        <li class="fb-login-perm">
                            <i class="fas <?= $group['ok'] ? 'fa-check-circle text-success' : 'fa-exclamation-circle text-warning' ?>" aria-hidden="true"></i>
                            <span>
                                <strong><?= esc($group['label']) ?></strong>
                                <span class="d-block small text-muted"><?= $group['ok'] ? 'Ready' : 'Missing permission: ' . esc(implode(', ', $group['missing'])) . '. Log in again and allow it.' ?></span>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <?php endif; ?>

        <div class="page-hint">
            <i class="fas fa-info-circle" aria-hidden="true"></i>
            <span>Facebook asks once for the permissions of all three. You still choose the ad account in the Ad account tab and the lead Page and form in the workflow. Removing the login here does not stop Pages, ad accounts or lead workflows that are already connected.</span>
        </div>
    </div>
</div>
