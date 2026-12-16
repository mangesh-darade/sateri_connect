<?= $this->extend('layouts/platform') ?>

<?= $this->section('content') ?>
<?php
$mcpUrl   = (string) ($mcpUrl ?? '');
$tokens   = (array) ($tokens ?? []);
$clients  = (array) ($clients ?? []);
$log      = (array) ($log ?? []);
$days     = (array) ($days ?? []);
$newToken = (string) ($newToken ?? '');
$shown    = $newToken !== '' ? $newToken : '<your platform token>';
$oldScope = (string) old('scope') === 'some' ? 'some' : 'all';
$oldPicked = (array) old('clients');
$oldDays  = old('days') !== null ? (int) old('days') : 90;

$clientNames = [];
foreach ($clients as $client) {
    $clientNames[strtolower((string) $client['key'])] = (string) ($client['name'] ?? $client['key']);
}

$httpJson   = json_encode(['mcpServers' => ['sateri-platform' => ['type' => 'http', 'url' => $mcpUrl, 'headers' => ['Authorization' => 'Bearer ' . $shown]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
$remoteJson = json_encode(['mcpServers' => ['sateri-platform' => ['command' => 'npx', 'args' => ['-y', 'mcp-remote', $mcpUrl, '--header', 'Authorization:Bearer ' . $shown]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
?>

<section class="platform-card">
    <div class="platform-card-head">
        <div>
            <h2>Connect AI to all your clients</h2>
            <p>One MCP connection for every client you manage. The AI first lists your clients, then works on contacts, templates, campaigns, reports, inbox, workflows, wallet balance and social posts of the client you name. A read token only looks. An update token can also create and change things (send messages, start campaigns, save workflows, schedule posts) but never delete.</p>
        </div>
    </div>

    <div class="platform-form-grid">
        <div class="full">
            <label class="platform-label" for="pmUrl">MCP server URL</label>
            <input class="platform-input" type="text" id="pmUrl" value="<?= esc($mcpUrl, 'attr') ?>" readonly>
        </div>
    </div>

    <?php if ($newToken !== ''): ?>
        <div class="platform-alert platform-alert-ok" style="margin-top:1rem">
            <div>Your new token. Copy it now, it is not shown again:</div>
            <input class="platform-input" type="text" value="<?= esc($newToken, 'attr') ?>" readonly style="margin-top:0.4rem">
        </div>
    <?php endif; ?>
</section>

<section class="platform-card">
    <div class="platform-card-head">
        <div>
            <h2>Make a token</h2>
            <p>One token for each AI tool, so each can be revoked alone. Only a hash is kept.</p>
        </div>
    </div>
    <form method="post" action="<?= site_url('platform/mcp/token') ?>" class="platform-form-grid">
        <?= csrf_field() ?>
        <div>
            <label class="platform-label" for="pmName">Token name<span class="req">*</span></label>
            <input class="platform-input" type="text" id="pmName" name="name" maxlength="60" placeholder="Claude Desktop" value="<?= esc((string) old('name'), 'attr') ?>" required>
        </div>
        <div>
            <label class="platform-label" for="pmDays">Valid for</label>
            <select class="platform-input" id="pmDays" name="days">
                <?php foreach ($days as $d): ?>
                    <option value="<?= (int) $d ?>"<?= (int) $d === $oldDays ? ' selected' : '' ?>><?= (int) $d === 0 ? 'Until revoked' : (int) $d . ' days' ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="platform-label" for="pmMode">Access</label>
            <select class="platform-input" id="pmMode" name="mode">
                <option value="read">Read only</option>
                <option value="write"<?= (string) old('mode') === 'write' ? ' selected' : '' ?>>Read, add and update (no delete)</option>
            </select>
        </div>
        <div class="full">
            <label class="platform-label">Clients</label>
            <label style="margin-right:1.25rem"><input type="radio" name="scope" value="all"<?= $oldScope === 'all' ? ' checked' : '' ?>> All my clients (also clients added later)</label>
            <label><input type="radio" name="scope" value="some"<?= $oldScope === 'some' ? ' checked' : '' ?>> Only these clients</label>
            <div id="pmClientList" style="display:<?= $oldScope === 'some' ? 'block' : 'none' ?>;margin-top:0.5rem;max-height:14rem;overflow:auto">
                <?php if ($clients === []): ?>
                    <div class="platform-empty">No active clients yet.</div>
                <?php endif; ?>
                <?php foreach ($clients as $client): ?>
                    <label style="display:block"><input type="checkbox" name="clients[]" value="<?= esc((string) $client['key'], 'attr') ?>"<?= in_array((string) $client['key'], $oldPicked, true) ? ' checked' : '' ?>> <?= esc((string) ($client['name'] ?? $client['key'])) ?> <span class="platform-client-meta" style="display:inline"><?= esc((string) $client['key']) ?></span></label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="full platform-actions">
            <button type="submit" class="btn-pf btn-pf-accent">Make token</button>
        </div>
    </form>
</section>

<section class="platform-card">
    <div class="platform-card-head">
        <div>
            <h2>Your tokens</h2>
            <p>Tokens of other super admins are not shown here.</p>
        </div>
    </div>
    <?php if ($tokens === []): ?>
        <div class="platform-empty">No tokens yet.</div>
    <?php else: ?>
        <div class="platform-table-wrap">
            <table class="platform-table" style="width:100%">
                <thead><tr><th>Name</th><th>Access</th><th>Clients</th><th>Made</th><th>Last used</th><th>Calls</th><th>Valid until</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($tokens as $row): ?>
                    <?php
                    $keys    = (array) $row['client_keys'];
                    $names   = [];
                    foreach ($keys as $key) {
                        $names[] = $clientNames[$key] ?? $key;
                    }
                    $expired = $row['expires_at'] !== null && strtotime((string) $row['expires_at']) < time();
                    $revoked = $row['revoked_at'] !== null;
                    ?>
                    <tr>
                        <td><?= esc((string) $row['name']) ?></td>
                        <td><?= (string) $row['mode'] === 'write' ? 'Read and update' : 'Read only' ?></td>
                        <td><?= $keys === [] ? 'All my clients' : esc(implode(', ', $names)) ?></td>
                        <td><?= esc((string) $row['created_at']) ?></td>
                        <td><?= $row['last_used_at'] === null ? 'never' : esc((string) $row['last_used_at']) ?></td>
                        <td><?= (int) $row['calls'] ?></td>
                        <td><?= $row['expires_at'] === null ? 'Until revoked' : esc(substr((string) $row['expires_at'], 0, 10)) ?></td>
                        <td>
                            <?php if ($revoked): ?>
                                <span class="platform-badge platform-badge-down">Revoked</span>
                            <?php elseif ($expired): ?>
                                <span class="platform-badge platform-badge-warn">Expired</span>
                            <?php else: ?>
                                <span class="platform-badge platform-badge-ok">Active</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:right">
                            <?php if (! $revoked): ?>
                                <form method="post" action="<?= site_url('platform/mcp/token/revoke') ?>" class="js-pm-revoke" style="display:inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                    <button type="submit" class="btn-pf">Revoke</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="platform-card">
    <div class="platform-card-head">
        <div>
            <h2>Set up the AI tool</h2>
            <p>Cloud AIs (ChatGPT, claude.ai) need a public https address; a localhost address works only for tools on this computer.</p>
        </div>
    </div>
    <h3 style="font-size:0.95rem">Claude Code, Cursor, Antigravity (HTTP MCP)</h3>
    <pre style="white-space:pre-wrap;font-size:0.8rem"><?= esc((string) $httpJson) ?></pre>
    <h3 style="font-size:0.95rem">Claude Desktop (through mcp-remote, needs Node.js)</h3>
    <pre style="white-space:pre-wrap;font-size:0.8rem"><?= esc((string) $remoteJson) ?></pre>
    <h3 style="font-size:0.95rem">ChatGPT</h3>
    <p>Settings, Connectors, add a custom MCP connector with the URL above and the bearer token option. Sign in (OAuth) comes in a later version.</p>
    <h3 style="font-size:0.95rem">Tools the AI gets</h3>
    <p><code>clients_list</code> first, then the tools of the client MCP: read tokens get the read ones, update tokens get all except delete (for example <code>wallet_balance</code>, <code>contacts_upsert</code>, <code>campaign_create</code>, <code>automation_update</code>, <code>social_schedule_media_post</code>; read ones such as <code>contacts_search</code>, <code>templates_list</code>, <code>campaigns_list</code>, <code>reports_summary</code>, <code>inbox_list</code>, <code>automations_list</code>, <code>social_list_posts</code>), each with a <code>client</code> key. Each call runs as the first active super admin user of that client.</p>
    <p>The BigDaddy tools (<code>bigdaddy_*</code>: Analytics, Ads, websites, client reports) are offered too, with an optional BigDaddy <code>client</code> id. Read tokens get the read ones; update tokens get all of them. None deletes.</p>
</section>

<section class="platform-card">
    <div class="platform-card-head">
        <div>
            <h2>Recent calls</h2>
            <p>Last 50 calls made with your tokens. Kept <?= (int) \App\Libraries\PlatformMcpTokenService::LOG_DAYS ?> days.</p>
        </div>
    </div>
    <?php if ($log === []): ?>
        <div class="platform-empty">No calls yet.</div>
    <?php else: ?>
        <div class="platform-table-wrap">
            <table class="platform-table" style="width:100%">
                <thead><tr><th>Time</th><th>Token</th><th>Client</th><th>Tool</th><th>Result</th></tr></thead>
                <tbody>
                <?php foreach ($log as $row): ?>
                    <?php $code = (int) $row['status_code']; ?>
                    <tr>
                        <td><?= esc((string) $row['created_at']) ?></td>
                        <td><?= esc((string) ($row['token_name'] ?? '')) ?></td>
                        <td><?= esc((string) $row['tenant_key']) ?></td>
                        <td><?= esc((string) $row['tool']) ?></td>
                        <td><span class="platform-badge <?= $code < 400 ? 'platform-badge-ok' : 'platform-badge-warn' ?>"><?= $code ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
    var list = document.getElementById('pmClientList');
    document.querySelectorAll('input[name=scope]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            list.style.display = radio.value === 'some' && radio.checked ? 'block' : 'none';
        });
    });
    document.querySelectorAll('form.js-pm-revoke').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (!window.confirm('Revoke this token? The AI tool that uses it can no longer connect.')) {
                e.preventDefault();
            }
        });
    });
})();
</script>
<?= $this->endSection() ?>
