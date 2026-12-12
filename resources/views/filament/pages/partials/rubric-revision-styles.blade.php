<style>
    .fi-page [data-rubric-status='added'],
    .fi-page [data-equipment-status='added'],
    .fi-page .fi-fo-repeater-item:has(> .fi-fo-repeater-item-header [data-equipment-status='added']),
    .fi-page .rubric-revision-line[data-revision='added'],
    .fi-page .fi-fo-builder-item:has(> .fi-fo-builder-item-header [data-rubric-status='added']) {
        --rubric-status-color: var(--success-600);
        --rubric-status-tint: var(--success-500);
    }

    .fi-page [data-rubric-status='deleted'],
    .fi-page [data-equipment-status='deleted'],
    .fi-page .fi-fo-repeater-item:has(> .fi-fo-repeater-item-header [data-equipment-status='deleted']),
    .fi-page .rubric-revision-line[data-revision='deleted'],
    .fi-page .fi-fo-builder-item:has(> .fi-fo-builder-item-header [data-rubric-status='deleted']) {
        --rubric-status-color: var(--danger-600);
        --rubric-status-tint: var(--danger-500);
    }

    .fi-page .rubric-revision-line[data-revision='modified'] {
        --rubric-status-tint: var(--warning-500);
    }

    .fi-page .tb-editor-heading[data-equipment-status],
    .fi-page .tb-editor[data-equipment-status='deleted'],
    .fi-page .fi-fo-repeater-item:has(> .fi-fo-repeater-item-header [data-equipment-status]),
    .fi-page .fi-fo-builder-item:has(> .fi-fo-builder-item-header [data-rubric-status]) {
        background-color: color-mix(in srgb, var(--rubric-status-tint) 6%, white);
    }

    .dark .fi-page .tb-editor-heading[data-equipment-status],
    .dark .fi-page .tb-editor[data-equipment-status='deleted'],
    .dark .fi-page .fi-fo-repeater-item:has(> .fi-fo-repeater-item-header [data-equipment-status]),
    .dark .fi-page .fi-fo-builder-item:has(> .fi-fo-builder-item-header [data-rubric-status]) {
        background-color: color-mix(in srgb, var(--rubric-status-tint) 12%, var(--gray-900));
    }

    .fi-page :is(.document-section-title, [data-document-equipment]) [data-revision]:not(.rubric-revision-title),
    .fi-page [data-document-equipment] [data-revision='modified'] > span {
        color: inherit !important;
    }

    .tb-equipment-title {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: .45rem;
    }

    .tb-editor-heading[data-equipment-status] .tb-equipment-title {
        border-inline-start: 2px solid var(--rubric-status-color);
        padding-inline-start: .5rem;
    }

    .tb-editor-heading[data-equipment-status='deleted'] :is(h2, p),
    .tb-editor[data-equipment-status='deleted'] .tb-rubric-tabs button > span:first-child {
        text-decoration: line-through;
    }

    .rubric-revision-title,
    .rubric-revision-line {
        display: inline-flex;
        align-items: baseline;
        flex-wrap: wrap;
        gap: .45rem;
        max-inline-size: 100%;
    }

    .rubric-revision-title {
        border-inline-start: 2px solid var(--rubric-status-color);
        padding-inline-start: .5rem;
    }

    .rubric-revision-line {
        padding: .25rem .5rem;
        border-radius: .375rem;
        background-color: color-mix(in srgb, var(--rubric-status-tint) 9%, transparent);
    }

    .fi-page .rubric-deleted-branch {
        padding: .25rem .5rem;
        border-radius: .375rem;
        background-color: color-mix(in srgb, var(--danger-500) 9%, transparent);
    }

    .fi-page .rubric-deleted-branch :is(.rubric-revision-line, .tb-condition-list[data-nested], .tb-condition-row > span) {
        background-color: transparent;
    }

    .tb-rubric-change[data-revision='added'] { background-color: var(--success-600); }
    .tb-rubric-change[data-revision='modified'] { background-color: var(--warning-600); }

    .rubric-revision-comparison {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
        align-items: end;
        gap: .5rem;
        min-inline-size: 0;
    }

    .rubric-revision-comparison small {
        display: block;
        color: var(--gray-600);
        font-size: .75rem;
    }

    .dark .rubric-revision-comparison small { color: var(--gray-400); }

    .rubric-revision-comparison > .fi-icon {
        inline-size: 1rem;
        block-size: 1rem;
        margin-block-end: .25rem;
        color: var(--gray-500);
    }
</style>
