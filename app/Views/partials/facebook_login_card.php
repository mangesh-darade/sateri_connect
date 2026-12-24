<?php
/**
 * Short line about the one Facebook login, with a link to Settings > Connections.
 * Expected: $fbLogin from FacebookLeadConnectService::loginSummary(); optional $adAccount (Ad settings).
 */
$fbLogin   = $fbLogin ?? ['saved' => false, 'name' => ''];
$adAccount = $adAccount ?? null;
$link      = site_url('settings/connections' . ($adAccount !== null ? '?tab=ads' : ''));
?>
<div class="page-hint<?= $fbLogin['saved'] ? '' : ' page-hint-warn' ?>">
    <i class="fab fa-facebook" aria-hidden="true"></i>
    <span>
        <?php if ($fbLogin['saved']): ?>
            Facebook login: <strong><?= esc($fbLogin['name'] !== '' ? $fbLogin['name'] : 'saved account') ?></strong>.
        <?php else: ?>
            No Facebook login is saved.
        <?php endif; ?>
        <?php if ($adAccount !== null): ?>
            Ad account: <strong><?= esc($adAccount !== '' ? $adAccount : 'not chosen') ?></strong>.
        <?php endif; ?>
        <a href="<?= esc($link, 'attr') ?>">Connect and change in Settings &gt; Connections</a>
    </span>
</div>
