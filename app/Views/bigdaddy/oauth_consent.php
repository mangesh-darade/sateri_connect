<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Connect <?= esc($client) ?> to BigDaddy</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?= asset_url('assets/css/app.css') ?>">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width: 520px;">
    <div class="card">
        <div class="card-body">
            <h1 class="h5 mb-3">Connect <?= esc($client) ?> to BigDaddy?</h1>
            <p class="small text-muted">This lets <?= esc($client) ?> read your BigDaddy reports and numbers, and add clients and websites. It cannot delete anything and cannot see or save your tokens and passwords. Pausing ads still needs a confirm code. You can switch it off any time on the Connect AI page.</p>
            <form method="post" action="<?= site_url('platform/bigdaddy/oauth/authorize') ?>" class="d-flex gap-2">
                <?= csrf_field() ?>
                <input type="hidden" name="req" value="<?= esc($req, 'attr') ?>">
                <button type="submit" name="decision" value="allow" class="btn btn-wa">Allow</button>
                <button type="submit" name="decision" value="deny" class="btn btn-outline-secondary">Deny</button>
            </form>
        </div>
    </div>
</div>
</body>
</html>
