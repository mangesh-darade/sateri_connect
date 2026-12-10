<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="page-list">
<div class="card" style="max-width: 640px;">
    <div class="card-header"><h2 class="card-title mb-0">Two-Factor Login</h2></div>
    <div class="card-body py-3">
        <?php if (session()->getFlashdata('error')): ?>
            <div class="alert alert-danger py-2"><?= esc((string) session()->getFlashdata('error')) ?></div>
        <?php endif; ?>
        <?php if (session()->getFlashdata('success')): ?>
            <div class="alert alert-success py-2"><?= esc((string) session()->getFlashdata('success')) ?></div>
        <?php endif; ?>

        <?php if (! empty($justEnabled) && ! empty($recoveryCodes)): ?>
            <div class="alert alert-success py-2">Two-factor login is on.</div>
            <h3 class="h6">Recovery Codes</h3>
            <p class="small text-muted">Keep these somewhere safe. Each code works once if you lose your phone. They are shown only now.</p>
            <ul class="list-unstyled font-monospace mb-0">
                <?php foreach ($recoveryCodes as $code): ?>
                    <li><?= esc($code) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php elseif ($enabled): ?>
            <p><span class="badge bg-success">On</span> You sign in with your password and a 6 digit code from your authenticator app.</p>
            <p class="small text-muted">Recovery codes left: <?= (int) $recoveryLeft ?>.</p>
            <h3 class="h6 mt-4">Turn Off</h3>
            <form method="post" action="<?= site_url('account/2fa/disable') ?>" autocomplete="off">
                <?= csrf_field() ?>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="tfPassword">Password <span class="text-danger">*</span></label>
                        <input type="password" class="form-control" id="tfPassword" name="password" required autocomplete="current-password">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="tfCode">Code or Recovery Code <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="tfCode" name="code" required maxlength="20" autocomplete="one-time-code">
                    </div>
                </div>
                <button type="submit" class="btn btn-outline-danger">Turn Off</button>
            </form>
        <?php elseif ($setupSecret !== ''): ?>
            <p class="small text-muted">1. In your authenticator app (Google Authenticator, Microsoft Authenticator, Authy) add an account and enter this key. 2. Type the 6 digit code the app shows.</p>
            <div class="mb-3">
                <label class="form-label" for="tfSecret">Key</label>
                <input type="text" class="form-control font-monospace" id="tfSecret" value="<?= esc($setupSecret, 'attr') ?>" readonly>
                <div class="form-text">Account: <?= esc((string) session('user_email')) ?>. Type: time based.</div>
            </div>
            <form method="post" action="<?= site_url('account/2fa/enable') ?>" autocomplete="off">
                <?= csrf_field() ?>
                <div class="mb-3" style="max-width: 220px;">
                    <label class="form-label" for="tfEnableCode">6 Digit Code <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="tfEnableCode" name="code" required inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code">
                </div>
                <button type="submit" class="btn btn-wa">Turn On</button>
            </form>
        <?php else: ?>
            <p>Add a second step to your sign in: a 6 digit code from an authenticator app on your phone. Even if someone learns your password, they cannot sign in without it.</p>
            <form method="post" action="<?= site_url('account/2fa/start') ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-wa">Set Up</button>
            </form>
        <?php endif; ?>
    </div>
</div>
</div>
<?= $this->endSection() ?>
