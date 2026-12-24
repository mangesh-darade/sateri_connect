<style>
    /* Social setup: uses the app's own colour tokens so it matches the rest of the product. */
    .soc-setup-side { position: sticky; top: 80px; }
    .soc-setup-nav { display: flex; flex-direction: column; gap: .15rem; }
    .soc-setup-nav a { display: flex; align-items: center; gap: .6rem; padding: .5rem .65rem; border-radius: var(--radius-sm, .5rem); color: var(--wa-ink); text-decoration: none; font-size: .8125rem; font-weight: 500; transition: background .15s ease; }
    .soc-setup-nav a:hover { background: var(--brand-50); color: var(--brand-600); }
    .soc-dot { width: .6rem; height: .6rem; border-radius: 50%; flex: 0 0 auto; background: #ced4da; box-shadow: 0 0 0 3px rgba(0, 0, 0, .04); }
    .soc-dot.is-ready { background: #198754; box-shadow: 0 0 0 3px rgba(25, 135, 84, .15); }
    .soc-dot.is-check { background: #f0ad00; box-shadow: 0 0 0 3px rgba(240, 173, 0, .18); }
    .soc-setup-card { scroll-margin-top: 90px; }
    .soc-setup-card .card-header { gap: .65rem; }
    .soc-setup-card .card-header .card-title { margin-right: auto; }
    .soc-brand { width: 2rem; height: 2rem; border-radius: .6rem; display: inline-flex; align-items: center; justify-content: center; background: var(--brand-50); color: var(--brand-500); flex: 0 0 auto; }
    .soc-setup-card .form-label { font-weight: 600; color: var(--wa-ink); }
    .soc-setup-card .form-text { margin-top: .35rem; }
    .soc-steps { padding-left: 1.1rem; margin-bottom: 0; }
    .soc-steps li { margin-bottom: .3rem; }
    .soc-help { display: inline-flex; align-items: center; gap: .35rem; margin-top: 1rem; font-size: .8125rem; font-weight: 500; text-decoration: none; }
    .soc-help-body { margin-top: .6rem; padding: .75rem .9rem; background: var(--surface-2, #fafafa); border: 1px solid var(--border); border-radius: var(--radius-sm, .5rem); }
    .soc-status-row { display: flex; align-items: flex-start; gap: .75rem; padding: .75rem 0; }
    .soc-status-row + .soc-status-row { border-top: 1px dashed var(--border); }
    .soc-status-row .badge { min-width: 4.5rem; }
    .soc-savebar { position: sticky; bottom: .75rem; z-index: 5; display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; padding: .65rem .85rem; background: var(--surface, #fff); border: 1px solid var(--border); border-radius: var(--radius); box-shadow: var(--shadow); }
    .soc-secret-saved { color: #198754; font-weight: 500; }
    .soc-summary-icon { width: 2.75rem; height: 2.75rem; border-radius: .85rem; display: inline-flex; align-items: center; justify-content: center; background: var(--brand-50); color: var(--brand-500); font-size: 1.1rem; flex: 0 0 auto; }
    /* Compact density: tighter headers, padding and type so more fits on screen. */
    [data-social-setup] { font-size: .8125rem; }
    [data-social-setup] .card-header { padding: .5rem .85rem; min-height: 0; }
    [data-social-setup] .card-header .card-title { font-size: .875rem; font-weight: 600; }
    [data-social-setup] .card-body { padding: .75rem .85rem; }
    [data-social-setup] .card.mb-3 { margin-bottom: .75rem !important; }
    [data-social-setup] .form-label { font-size: .75rem; margin-bottom: .2rem; }
    [data-social-setup] .form-control, [data-social-setup] .form-select { font-size: .8125rem; }
    [data-social-setup] .form-text { font-size: .7rem; margin-top: .2rem; }
    [data-social-setup] .badge { font-size: .65rem; font-weight: 600; padding: .3em .55em; }
    [data-social-setup] .btn-sm { font-size: .75rem; padding: .25rem .6rem; }
    [data-social-setup] .row.g-3 { --bs-gutter-y: .6rem; --bs-gutter-x: .75rem; }
    .soc-brand { width: 1.6rem; height: 1.6rem; border-radius: .45rem; font-size: .8rem; }
    .soc-summary-icon { width: 2.1rem; height: 2.1rem; border-radius: .6rem; font-size: .9rem; }
    .soc-setup-nav a { padding: .35rem .55rem; font-size: .75rem; }
    .soc-help { margin-top: .6rem; font-size: .75rem; }
    .soc-help-body { padding: .5rem .7rem; }
    .soc-status-row { padding: .5rem 0; }
    .soc-savebar { padding: .45rem .7rem; }
    .soc-tile { display: flex; align-items: center; gap: .5rem; padding: .5rem .65rem; border: 1px solid var(--border); border-radius: var(--radius-sm, .5rem); color: var(--wa-ink); text-decoration: none; font-weight: 500; }
    .soc-tile:hover { background: var(--brand-50); border-color: var(--brand-500); }
    [data-soc-panel][hidden] { display: none !important; }
    @media (max-width: 991.98px) {
        .soc-setup-side { position: static; }
        .soc-setup-nav { flex-direction: row; flex-wrap: wrap; }
        .soc-setup-nav a { border: 1px solid var(--border); }
    }
</style>
