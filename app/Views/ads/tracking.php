<?= $this->extend('layouts/main') ?>

<?php
$events = ['Lead' => 'Lead', 'Purchase' => 'Purchase'];
foreach (array_keys($diag['by_event']) as $name) {
    $events[$name] = $name;
}
?>

<?= $this->section('header_actions') ?>
<a href="<?= site_url('ads/settings') ?>" class="btn btn-outline-secondary btn-sm">Ad settings</a>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="page-list" id="adsTrackingPage">
<div class="card mb-3">
    <div class="card-header"><h2 class="card-title mb-0">Setup check</h2></div>
    <div class="card-body py-3">
        <ul class="list-unstyled mb-0 small">
            <li class="mb-1"><?= $capi['enabled'] ? '<span class="text-success">&#10003;</span>' : '<span class="text-danger">&#10007;</span>' ?> Conversions API <?= $capi['enabled'] ? 'is on' : 'is off (turn it on in Ad settings)' ?></li>
            <li class="mb-1"><?= $capi['dataset'] !== '' ? '<span class="text-success">&#10003;</span>' : '<span class="text-danger">&#10007;</span>' ?> Dataset id <?= $capi['dataset'] !== '' ? esc($capi['dataset']) : 'is missing' ?></li>
            <li class="mb-1"><?= $capi['token_saved'] ? '<span class="text-success">&#10003;</span>' : '<span class="text-danger">&#10007;</span>' ?> Access token <?= $capi['token_saved'] ? 'is saved' : 'is missing' ?></li>
            <li class="mb-1"><?= $pixel !== '' ? '<span class="text-success">&#10003;</span>' : '<span class="text-muted">-</span>' ?> Pixel of the ad account <?= $pixel !== '' ? esc($pixel) : 'not chosen (Connect with Facebook in Ad settings)' ?></li>
            <li class="mb-1"><span class="text-muted">&#9679;</span> Last event accepted by Meta: <?= $diag['last_sent'] !== null ? esc(format_app_datetime($diag['last_sent'])) : 'none yet' ?></li>
            <?php if ($diag['oldest_pending'] !== null): ?>
                <li class="mb-1"><span class="text-warning">&#9679;</span> Oldest event waiting since <?= esc(format_app_datetime($diag['oldest_pending'])) ?> (the capi:send cron sends them every 5 minutes)</li>
            <?php endif; ?>
        </ul>
        <p class="small text-muted mt-2 mb-0">This app sends Lead and Purchase events for chats that started from a Click-to-WhatsApp ad. It never sends the phone number or name, and never for a contact who sent STOP. Website pixel events are set up on the website itself, not here.</p>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header"><h2 class="card-title mb-0">Events in the last 30 days</h2></div>
    <div class="card-body py-3">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Event</th><th class="text-end">Sent</th><th class="text-end">Waiting</th><th class="text-end">Failed</th></tr></thead>
            <tbody>
            <?php foreach ($events as $name): ?>
                <?php $row = $diag['by_event'][$name] ?? []; ?>
                <tr>
                    <td><?= esc($name) ?></td>
                    <td class="text-end"><?= (int) ($row['sent'] ?? 0) ?></td>
                    <td class="text-end"><?= (int) ($row['pending'] ?? 0) ?></td>
                    <td class="text-end<?= ! empty($row['failed']) ? ' text-danger fw-semibold' : '' ?>"><?= (int) ($row['failed'] ?? 0) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title mb-0">Latest failed events</h2></div>
    <div class="card-body py-3">
        <?php if ($diag['failures'] === []): ?>
            <p class="text-muted small mb-0">No failed events.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Event</th><th>Contact</th><th>Event time</th><th class="text-end">Tries</th><th>Reason</th></tr></thead>
                    <tbody>
                    <?php foreach ($diag['failures'] as $f): ?>
                        <tr>
                            <td><?= esc((string) $f['event_name']) ?></td>
                            <td class="small"><?= ! empty($f['contact_id']) ? esc('#' . (int) $f['contact_id']) : '-' ?></td>
                            <td class="small text-nowrap"><?= esc(format_app_datetime((string) $f['event_time'])) ?></td>
                            <td class="text-end"><?= (int) $f['attempts'] ?></td>
                            <td class="small"><?= esc((string) ($f['last_error'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
</div>
<?= $this->endSection() ?>
