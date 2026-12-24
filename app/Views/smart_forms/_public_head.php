<h1 class="h4 mb-3"><?= esc($title) ?></h1>
<?php if ($subtitle !== ''): ?>
    <p class="text-secondary small"><?= esc($subtitle) ?></p>
<?php endif; ?>
<?php if ($notice !== ''): ?>
    <div class="alert <?= $done ? 'alert-success' : 'alert-danger' ?>"><?= esc($notice) ?></div>
<?php endif; ?>
