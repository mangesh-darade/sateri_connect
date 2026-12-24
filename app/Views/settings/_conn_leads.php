<?php
/**
 * Settings > Connections > Lead Ads tab: workflows started by a Facebook lead form.
 * Expected: $leadFlows from Connections::leadFlows(), $fbLogin
 */
?>
<div class="page-hint">
    <i class="fas fa-info-circle" aria-hidden="true"></i>
    <span>Each lead workflow picks its Facebook Page and lead form in its "Facebook lead" step. <?= $fbLogin['saved'] ? 'That step uses the saved Facebook login, so no new login is needed.' : 'Save the Facebook login in the Facebook login tab first, then that step needs no new login.' ?></span>
</div>
<div class="card">
    <div class="card-header"><h2 class="card-title mb-0">Lead workflows</h2></div>
    <div class="card-body py-3">
        <?php if ($leadFlows === []): ?>
            <p class="text-muted mb-0">No workflow uses a Facebook lead form yet. Create a workflow and choose the "Facebook lead" trigger.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Workflow</th><th>Facebook Page</th><th>Lead form</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($leadFlows as $flow): ?>
                        <tr>
                            <td><?= esc($flow['name']) ?></td>
                            <td><?= $flow['page'] !== '' ? esc($flow['page']) : '<span class="text-muted">Not chosen</span>' ?></td>
                            <td class="font-monospace small"><?= $flow['form'] !== '' ? esc($flow['form']) : '<span class="text-muted">Not chosen</span>' ?></td>
                            <td><span class="badge <?= $flow['active'] ? 'bg-success' : 'bg-secondary' ?>"><?= $flow['active'] ? 'On' : 'Off' ?></span></td>
                            <td class="text-end">
                                <?php if (function_exists('can') && can('automations.edit')): ?>
                                    <a class="btn btn-outline-secondary btn-sm" href="<?= site_url('automations/' . $flow['id'] . '/builder') ?>">Change Page or form</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
