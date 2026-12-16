<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Connect <?= esc($client) ?> to Sateri Connect</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?= asset_url('assets/css/app.css') ?>">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width: 520px;">
    <div class="card">
        <div class="card-body">
            <h1 class="h5 mb-3">Connect <?= esc($client) ?> to your clients?</h1>
            <p class="small">After you allow, you are sent to <strong><?= esc($host) ?></strong>.</p>
            <p class="small text-muted">This lets <?= esc($client) ?> work on all the clients you manage, as the super admin of each client. Choose what it may do. It can never delete anything. You can switch it off any time on Platform &gt; AI connect (MCP).</p>
            <form method="post" action="<?= site_url('platform/mcp/oauth/authorize') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="req" value="<?= esc($req, 'attr') ?>">
                <label class="form-label small" for="oauthMode">Access</label>
                <select class="form-select mb-3" id="oauthMode" name="mode">
                    <option value="read">Read only</option>
                    <option value="write">Read, add and update (no delete)</option>
                </select>
                <div class="d-flex gap-2">
                    <button type="submit" name="decision" value="allow" class="btn btn-wa">Allow</button>
                    <button type="submit" name="decision" value="deny" class="btn btn-outline-secondary">Deny</button>
                </div>
            </form>
        </div>
    </div>
</div>
</body>
</html>
