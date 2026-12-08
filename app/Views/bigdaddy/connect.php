<?= $this->extend('layouts/bigdaddy') ?>

<?= $this->section('content') ?>
<?php
$mcpUrl   = (string) ($mcpUrl ?? '');
$tokens   = (array) ($tokens ?? []);
$newToken = (string) ($newToken ?? '');
$shownToken = $newToken !== '' ? $newToken : '<your BigDaddy token>';
$geminiJson = json_encode(['mcpServers' => ['bigdaddy' => ['httpUrl' => $mcpUrl, 'headers' => ['Authorization' => 'Bearer ' . $shownToken]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
?>
<div class="page-list">
<div class="bd-tool-head">
    <h2 class="bd-tool-title">Connect AI</h2>
</div>
    <div class="card mb-3">
        <div class="card-header"><strong>Connect AI to BigDaddy</strong></div>
        <div class="card-body">
            <p class="text-muted small mb-3">BigDaddy has its own MCP server. Connect it once in ChatGPT, Gemini or Antigravity, then ask the AI for numbers from every connected tool. The AI can only use BigDaddy tools that exist here, and only with your token.</p>

            <div class="mb-3">
                <label class="form-label small mb-1" for="bdMcpUrl">MCP server URL</label>
                <input type="text" class="form-control form-control-sm" id="bdMcpUrl" value="<?= esc($mcpUrl, 'attr') ?>" readonly>
                <div class="form-text">ChatGPT and other cloud AIs need a public https address. A localhost address works only for tools running on this computer.</div>
            </div>

            <?php if ($newToken !== ''): ?>
                <div class="alert alert-warning">
                    <div class="small mb-1">Your new token. Copy it now, it is not shown again:</div>
                    <input type="text" class="form-control form-control-sm" value="<?= esc($newToken, 'attr') ?>" readonly>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= site_url('platform/bigdaddy/mcp-token') ?>" class="row g-2 align-items-end mb-3">
                <?= csrf_field() ?>
                <div class="col-md-6">
                    <label class="form-label small mb-1" for="bd-token-name">Token name (one token for each AI tool)</label>
                    <input type="text" class="form-control form-control-sm" id="bd-token-name" name="name" maxlength="60" placeholder="ChatGPT" required>
                </div>
                <div class="col-md-6">
                    <button type="submit" class="btn btn-sm btn-wa">Make token</button>
                </div>
            </form>

            <?php if ($tokens !== []): ?>
                <div class="table-responsive mb-3">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Name</th><th>Made</th><th>Last used</th><th>Calls</th><th>Valid until</th><th class="text-end">Action</th></tr></thead>
                        <tbody>
                        <?php foreach ($tokens as $row): ?>
                            <tr>
                                <td><?= esc($row['name']) ?></td>
                                <td><?= esc((string) $row['created']) ?></td>
                                <td><?= $row['last_used'] === '' ? 'never' : esc((string) $row['last_used']) ?></td>
                                <td><?= (int) $row['calls'] ?></td>
                                <td><?= (int) $row['expires'] > 0 ? esc(date('Y-m-d', (int) $row['expires'])) : 'until revoked' ?></td>
                                <td class="text-end">
                                    <form method="post" action="<?= site_url('platform/bigdaddy/mcp-token') ?>" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="revoke">
                                        <input type="hidden" name="id" value="<?= esc($row['id'], 'attr') ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Revoke</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <div class="form-text mb-3">Each AI tool has its own token. Revoking one does not stop the others. The token is shown once when it is made; make a new one if it is lost. The activity log shows which token made each change.</div>

            <h6>Gemini CLI and Antigravity</h6>
            <p class="text-muted small mb-1">Add this to the MCP settings file of the tool. The key for the address can differ by version (httpUrl or serverUrl).</p>
            <pre class="border rounded p-2 small bg-light"><?= esc((string) $geminiJson) ?></pre>

            <h6>ChatGPT</h6>
            <p class="text-muted small mb-0">Settings, Connectors, add a custom MCP connector. Use the URL above. Choose sign in (OAuth) if it is offered: ChatGPT opens a BigDaddy page where you are signed in as the main super admin and press Allow, and no token is pasted. The connection then appears in the token list above as ChatGPT (sign in), valid for 90 days, and can be revoked there. Or choose the bearer token option and paste a token. OAuth needs a public https address.</p>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><strong>Tools the AI gets</strong></div>
        <div class="card-body">
            <ul class="mb-0 small">
                <li><code>bigdaddy_clients</code>: the agency clients. Every other tool takes an optional <code>client</code> id; ad pause, resume and the tools that add data need it.</li>
                <li><code>bigdaddy_client_report</code>: numbers, alerts and advice for one client. <code>bigdaddy_report</code>: one detailed table of a tool. <code>bigdaddy_connection_test</code>: check a connection.</li>
                <li><code>bigdaddy_websites_list</code>, <code>bigdaddy_website_check_code</code>: websites of a client and tracking code check.</li>
                <li><code>bigdaddy_client_add</code>, <code>bigdaddy_client_limits</code>, <code>bigdaddy_client_share_link</code>, <code>bigdaddy_website_add</code>, <code>bigdaddy_website_create_gtm</code>, <code>bigdaddy_website_add_search_console</code>, <code>bigdaddy_auto_setup</code>: add or set things. They never delete.
                <li><code>bigdaddy_status</code>: every connection and whether it is set up.</li>
                <li><code>bigdaddy_summary</code>: live numbers for one tool for 7, 14, 30 or 90 days.</li>
                <li><code>bigdaddy_ads_list</code>: campaigns of the Meta Ads or Google Ads account.</li>
                <li><code>bigdaddy_ads_pause</code>: pause one campaign. The AI must show the campaign first and get your yes before it pauses.</li>
                <li><code>bigdaddy_ads_resume</code>: start a paused campaign again (ad spend starts). Same rule: show first, your yes, then resume.</li>
            </ul>
            <div class="form-text mt-2">The AI cannot delete anything and cannot save tokens or passwords; those are done on these pages. Pausing and resuming ads needs write rights (Meta token with ads_management, Google service account with Standard or Admin access on the ad account) and a confirm code from the first reply. Every change the AI makes is written to the activity log.</div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
