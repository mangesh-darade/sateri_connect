<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<?php if ($tab === 'setup'): ?>
<?= view('social/_setup_styles') ?>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('header_actions') ?>
<?php if ($tab === 'login'): ?>
    <?php if ($fbLogin['saved']): ?>
        <button type="button" class="btn btn-outline-danger btn-sm" id="fbLoginRemove"><i class="fas fa-sign-out-alt me-1"></i> Remove</button>
    <?php endif; ?>
    <button type="button" class="btn btn-wa btn-sm" id="fbLoginStart"><i class="fab fa-facebook me-1"></i> <?= $fbLogin['saved'] ? 'Change account' : 'Log in with Facebook' ?></button>
<?php elseif ($tab === 'social'): ?>
    <?php foreach ([['facebook', 'fab fa-facebook', 'Facebook &amp; Instagram', $configured], ['youtube', 'fab fa-youtube', 'YouTube', $oauth['youtube']], ['linkedin', 'fab fa-linkedin', 'LinkedIn', $oauth['linkedin']]] as [$key, $icon, $label, $ready]): ?>
        <?php if ($ready): ?>
            <a href="<?= site_url('social/accounts/connect/' . $key) ?>" class="btn btn-wa btn-sm"><i class="<?= $icon ?> me-1"></i> Connect <?= $label ?></a>
        <?php else: ?>
            <a href="<?= site_url('settings/connections?tab=setup') ?>" class="btn btn-outline-secondary btn-sm" title="Add the app credentials first"><i class="<?= $icon ?> me-1"></i> Set up <?= $label ?></a>
        <?php endif; ?>
    <?php endforeach; ?>
<?php elseif ($tab === 'setup'): ?>
    <a href="<?= site_url('guide/social') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-book me-1"></i> Guide</a>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="page-list" id="connectionsPage">
    <nav class="conn-tabs mb-3" aria-label="Connections">
        <?php foreach ($tabs as $key => $label): ?>
            <a href="<?= site_url('settings/connections?tab=' . $key) ?>" class="btn btn-sm <?= $tab === $key ? 'btn-wa' : 'btn-outline-secondary' ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= esc($label) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($tab === 'login'): ?>
        <?= view('settings/_conn_login', ['fbLogin' => $fbLogin, 'groups' => $groups, 'appId' => $appId, 'version' => $version, 'scopes' => $scopes, 'tabs' => $tabs]) ?>
    <?php elseif ($tab === 'ads'): ?>
        <div class="fb-login-wrap"><?= $this->include('ads/_connect_card') ?></div>
    <?php elseif ($tab === 'social'): ?>
        <?= $this->include('social/_accounts') ?>
    <?php elseif ($tab === 'leads'): ?>
        <?= view('settings/_conn_leads', ['leadFlows' => $leadFlows, 'fbLogin' => $fbLogin]) ?>
    <?php else: ?>
        <?= $this->include('social/_setup') ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?php if ($tab === 'login'): ?>
<script src="<?= asset_url('assets/js/facebook-login.js') ?>"></script>
<?php elseif ($tab === 'ads'): ?>
<script src="<?= asset_url('assets/js/ads-connect.js') ?>"></script>
<?php elseif ($tab === 'social' || $tab === 'setup'): ?>
<script src="<?= asset_url('assets/js/social.js') ?>"></script>
<?php endif; ?>
<?= $this->endSection() ?>
