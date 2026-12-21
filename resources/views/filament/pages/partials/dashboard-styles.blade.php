<style>
    .workspace-dashboard {
        --dashboard-card: #fff;
        --dashboard-border: var(--gray-200);
        --dashboard-muted: var(--gray-600);
        --dashboard-accent: var(--primary-700);
        --dashboard-success: var(--success-700);
        display: grid;
        gap: 1.5rem;
    }

    .dark .workspace-dashboard {
        --dashboard-card: var(--gray-900);
        --dashboard-border: color-mix(in srgb, white 12%, transparent);
        --dashboard-muted: var(--gray-400);
        --dashboard-accent: var(--primary-400);
        --dashboard-success: var(--success-400);
    }

    .workspace-dashboard-metrics, .workspace-dashboard-columns { display: grid; gap: 1.25rem; }
    .workspace-dashboard-metrics { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .workspace-dashboard-columns { grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); }
    .workspace-dashboard-card {
        min-width: 0;
        border: 1px solid var(--dashboard-border);
        border-radius: .8rem;
        background: var(--dashboard-card);
    }

    .workspace-dashboard-metric {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        gap: .9rem;
        padding: 1rem 1.2rem;
        min-height: 5.2rem;
        font-size: .9rem;
    }

    a.workspace-dashboard-metric:hover { border-color: var(--dashboard-accent); }
    .workspace-dashboard-metric strong { display: block; font-size: 1.65rem; line-height: 1.3; font-weight: 650; }
    .workspace-dashboard-metric-icon { width: 1.65rem; height: 1.65rem; color: var(--dashboard-accent); }
    .workspace-dashboard-arrow { width: 1.15rem; height: 1.15rem; color: var(--dashboard-muted); }
    .workspace-dashboard-section { padding: 1.15rem 1.25rem .4rem; }
    .workspace-dashboard-section-header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem 1rem; margin-bottom: .85rem; }
    .workspace-dashboard-section-header h2 { font-size: 1.175rem; font-weight: 650; }
    .workspace-dashboard-table { width: 100%; text-align: start; border-collapse: collapse; }
    .workspace-dashboard-table th { text-align: start; font-weight: 500; }
    .workspace-dashboard-table :is(th, td) { padding: .65rem .5rem; }
    .workspace-dashboard-table :is(th, td):first-child { padding-inline-start: 0; }
    .workspace-dashboard-table :is(th, td):last-child { padding-inline-end: 0; text-align: end; }
    .workspace-dashboard-table thead { color: var(--dashboard-muted); font-size: .78rem; }
    .workspace-dashboard-table tbody tr, .workspace-dashboard-requests li, .workspace-dashboard-publications li {
        border-block-start: 1px solid var(--dashboard-border);
    }

    .workspace-dashboard-table tbody, .workspace-dashboard-requests, .workspace-dashboard-publications { font-size: .88rem; }
    .workspace-dashboard-record { min-width: 0; display: flex; align-items: center; gap: .65rem; overflow-wrap: anywhere; }
    .workspace-dashboard-record:hover strong { text-decoration: underline; }
    .workspace-dashboard-record strong { font-weight: 620; }
    .workspace-dashboard-record small { display: block; margin-top: .13rem; color: var(--dashboard-muted); font-size: .8rem; }
    .workspace-dashboard-record .workspace-dashboard-mobile-date { display: none; }
    .workspace-dashboard-record > svg { width: 1.15rem; height: 1.15rem; flex: none; color: var(--dashboard-muted); }
    .workspace-dashboard-requests li, .workspace-dashboard-publications li { display: grid; align-items: center; gap: .65rem; padding-block: .75rem; }
    .workspace-dashboard-requests li { grid-template-columns: minmax(0, 1fr) auto auto; }
    .workspace-dashboard-publications li { grid-template-columns: minmax(0, 2fr) minmax(5rem, 1fr) minmax(7rem, 1fr) minmax(5rem, 1fr) 10.5rem; }
    .workspace-dashboard-published { display: inline-flex; align-items: center; gap: .4rem; color: var(--dashboard-success); }
    .workspace-dashboard-published svg { width: 1.05rem; height: 1.05rem; }
    .workspace-dashboard :is(p, li).workspace-dashboard-empty { display: block; padding-block: 1rem; color: var(--dashboard-muted); font-size: .875rem; }

    @media (max-width: 74rem) {
        .workspace-dashboard-columns { grid-template-columns: minmax(0, 1fr); }
    }

    @media (max-width: 45rem) {
        .workspace-dashboard-metrics { grid-template-columns: minmax(0, 1fr); gap: .65rem; }
        .workspace-dashboard-metric { min-height: 3.8rem; padding-block: .65rem; }
        .workspace-dashboard-metric strong { display: inline; margin-inline-start: .55rem; font-size: 1.1rem; }
        .workspace-dashboard-section { padding-inline: .85rem; }
        .workspace-dashboard-publications li { grid-template-columns: minmax(0, 1fr) auto; }
        .workspace-dashboard-drafts :is(th, td):nth-child(3) { display: none; }
        .workspace-dashboard-record .workspace-dashboard-mobile-date { display: block; }
    }
</style>
