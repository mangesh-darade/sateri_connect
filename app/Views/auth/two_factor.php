<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<div class="auth-card-head">
    <h2>Two-Factor Code</h2>
    <p class="auth-desc">Type the 6 digit code from your authenticator app, or one of your recovery codes.</p>
</div>
<form action="<?= site_url('login/2fa') ?>" method="post" class="auth-form" autocomplete="off">
    <?= csrf_field() ?>
    <div class="mb-3">
        <label class="form-label" for="code">Code</label>
        <div class="auth-field">
            <i class="fas fa-shield-halved" aria-hidden="true"></i>
            <input type="text" id="code" name="code" class="form-control" placeholder="123456" maxlength="20" autocomplete="one-time-code" required autofocus>
        </div>
    </div>
    <button type="submit" class="btn btn-wa auth-submit">Verify</button>
</form>
<div class="auth-links">
    <a href="<?= site_url('login') ?>"><i class="fas fa-arrow-left me-1"></i> Back to login</a>
</div>
<?= $this->endSection() ?>
