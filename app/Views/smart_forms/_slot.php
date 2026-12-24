<?php
// Calendar of the "Date & time" field. Times are slots of the business timezone.
$zone   = \App\Libraries\AppDateTime::timezone();
$tz     = new DateTimeZone($zone);
$day    = new DateTimeImmutable('today', $tz);
$dates  = [];
$open   = \App\Libraries\SmartFormService::slotDays($field['days'] ?? []);
for ($i = 1; $i <= 90; $i++) {
    $date = $day->modify('+' . $i . ' days');
    if (in_array((int) $date->format('N'), $open, true)) {
        // Offset in minutes on that date, so the browser can show the slot in another timezone.
        $dates[$date->format('Y-m-d')] = intdiv($date->setTime(12, 0)->getOffset(), 60);
    }
}
$zones = array_unique([$zone, 'Asia/Kolkata', 'Asia/Dubai', 'Asia/Riyadh', 'Asia/Singapore', 'Europe/London', 'America/New_York']);
$key   = (string) ($field['key'] ?? '');
?>
<div class="sf-slot" id="sfSlot" data-zone="<?= esc($zone, 'attr') ?>" data-abbr="<?= esc($day->format('T'), 'attr') ?>"
     data-dates="<?= esc((string) json_encode($dates), 'attr') ?>"
     data-times="<?= esc((string) json_encode($field['options'] ?? []), 'attr') ?>"
     data-taken="<?= esc((string) json_encode($taken), 'attr') ?>">
    <h2 class="h4 mb-3"><?= esc((string) ($field['label'] ?? '')) ?></h2>
    <label class="form-label" for="sfSlotZone">Timezone</label>
    <select class="form-select mb-3" id="sfSlotZone" name="slot_tz">
        <?php foreach ($zones as $name): ?>
            <?php $at = new DateTimeImmutable('now', new DateTimeZone($name)); ?>
            <option value="<?= esc($name) ?>" <?= $name === $zone ? 'selected' : '' ?>><?= esc(str_replace('_', ' ', $name)) ?> (GMT<?= esc($at->format('P')) ?>)</option>
        <?php endforeach; ?>
    </select>
    <div class="sf-calendar mb-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="sfPrevMonth" aria-label="Previous month">&lsaquo;</button>
            <strong id="sfMonth"></strong>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="sfNextMonth" aria-label="Next month">&rsaquo;</button>
        </div>
        <div class="sf-grid" id="sfDays"></div>
    </div>
    <div class="fw-semibold small mb-2" id="sfSlotTitle"></div>
    <div class="sf-times" id="sfTimes"></div>
    <input type="hidden" name="f[<?= esc($key) ?>]" id="sfSlotValue" value="<?= esc(old('f.' . $key, '')) ?>">
</div>
