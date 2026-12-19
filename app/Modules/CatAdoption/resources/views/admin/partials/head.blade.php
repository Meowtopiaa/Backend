<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Meowtopia Admin — Adopsi{{ isset($pageTitle) ? ' — ' . $pageTitle : '' }}</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@600;700&display=swap" rel="stylesheet">
@include('admin.partials.theme')
<style>
    .bento-hero--adoption {
        background: linear-gradient(135deg, #FFFFFF 0%, #FFF1F4 56%, #FFE4EA 100%);
        border-color: #FBCFDA;
    }
    .bento-hero--adoption .bento-hero-watermark { color: #F0809E; opacity: 0.14; }
    .panel + .panel { margin-top: 18px; }
    .panel-sub { font-size: 13px; color: var(--text-muted); margin-top: 2px; }
    .filter-select {
        height: 38px; padding: 0 12px; border-radius: 10px;
        border: 1px solid var(--border-strong); background: var(--surface);
        color: var(--text-primary); font-size: 13px;
    }
    .empty-state { text-align: center; padding: 36px 16px; color: var(--text-muted); font-size: 14px; }
    .pagination-wrap {
        display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;
        padding: 14px 20px; border-top: 1px solid var(--border); font-size: 13px; color: var(--text-muted);
    }
    .pagination-links { display: flex; gap: 6px; flex-wrap: wrap; }
    .adp-back { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: var(--text-muted); text-decoration: none; margin-bottom: 12px; }
    .adp-back:hover { color: var(--text-primary); }
    .adp-grid { display: grid; grid-template-columns: minmax(0, 1.6fr) minmax(280px, 1fr); gap: 18px; align-items: start; }
    @media (max-width: 1024px) { .adp-grid { grid-template-columns: 1fr; } }
    .adp-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px 18px; }
    .adp-fact-label { font-size: 12px; color: var(--text-muted); margin-bottom: 2px; }
    .adp-fact-value { font-size: 14px; color: var(--text-primary); font-weight: 600; word-break: break-word; }
    .adp-text { font-size: 14px; line-height: 1.6; color: var(--text-primary); white-space: pre-line; }
    .adp-photo { display: block; width: 100%; max-height: 420px; object-fit: contain; border-radius: 14px; background: #F5F2EC; border: 1px solid var(--border); }
    .adp-decision label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; }
    .adp-decision textarea { width: 100%; min-height: 96px; }
    .adp-decision-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
    .adp-hint { font-size: 12px; color: var(--text-muted); margin-top: 6px; line-height: 1.5; }
    .adp-history { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 12px; }
    .adp-history li { border-left: 3px solid var(--border-strong); padding: 2px 0 2px 12px; }
    .adp-history-meta { font-size: 12px; color: var(--text-muted); }
    .adp-history-note { font-size: 13px; margin-top: 4px; color: var(--text-primary); white-space: pre-line; }
    .adp-row-link { color: inherit; text-decoration: none; font-weight: 700; }
    .adp-row-link:hover { text-decoration: underline; }
</style>
