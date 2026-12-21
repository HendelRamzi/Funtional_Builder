<style>
    .document-alarm-editor { position: relative; }

    :is(.document-alarm-group-fixed, .document-alarm-content-group) > .fi-fo-builder-items > .fi-fo-builder-item {
        border: 0;
        background: transparent;
        box-shadow: none;
        outline: 0;
    }

    :is(.document-alarm-group-fixed, .document-alarm-content-group) > .fi-fo-builder-items > .fi-fo-builder-item > .fi-fo-builder-item-content {
        padding: 0;
    }

    .document-alarm-content-group { border-block-start: 1px solid rgb(128 128 128 / .25); }
    .document-alarm-content-group > .fi-fo-builder-items > .fi-fo-builder-item > .fi-fo-builder-item-header {
        padding-inline: 0;
        border: 0;
    }

    .document-alarm-list { border-block-start: 1px solid rgb(128 128 128 / .25); padding-block-start: .8rem; }
    .document-alarm-list > .fi-fo-field-label-col .fi-fo-field-label-ctn { justify-content: space-between; align-items: center; gap: .75rem; }
    .document-alarm-list > .fi-fo-field-label-col .fi-fo-field-label-content { font-size: 1rem; font-weight: 600; }
    .document-alarm-list .fi-fo-repeater > .fi-fo-repeater-add { display: none; }

    .document-alarm-code {
        display: inline-block;
        margin-inline-end: .4rem;
        padding: .15rem .45rem;
        border-radius: .35rem;
        background: color-mix(in srgb, var(--primary-500) 17%, transparent);
        color: var(--primary-700);
        font-weight: 600;
    }

    .dark .document-alarm-code { color: var(--primary-300); }
    .document-alarm-editor input { color: inherit !important; }
    .document-alarm-list .fi-fo-field-label:has(> .fi-fo-toggle) {
        width: 100%;
        align-items: center;
        justify-content: space-between;
    }
    .document-alarm-list .fi-fo-field-label > .fi-fo-toggle { order: 1; }
    .fi-modal-window:has(.document-alarm-editor) .fi-modal-heading { font-size: 1.25rem; }

    .document-alarm-content > .fi-fo-repeater-items { gap: .45rem; }
    .document-alarm-content > .fi-fo-repeater-items > .fi-fo-repeater-item { position: relative; }
    .document-alarm-content > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-header {
        position: absolute;
        inset: .45rem .5rem auto;
        z-index: 1;
        padding: 0;
        border: 0;
        background: transparent;
        pointer-events: none;
    }

    .document-alarm-content .fi-fo-repeater-item-header button { pointer-events: auto; }
    .document-alarm-content .fi-fo-repeater-item-header-label { visibility: hidden; }
    .document-alarm-content > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-content {
        padding: 0 2.25rem;
        border: 0;
    }

    .document-alarm-content .fi-input-wrp { background: transparent; box-shadow: none; }
    .document-alarm-content .fi-input-wrp:focus-within { outline: 2px solid var(--primary-500); }
    .document-alarm-content .fi-fo-repeater-item:has([data-list-placeholder="true"]) {
        background: transparent;
        box-shadow: none;
    }

    .document-alarm-content .fi-fo-repeater-item:has([data-list-placeholder="true"]) > .fi-fo-repeater-item-header { visibility: hidden; }
    .document-alarm-content .fi-fo-repeater-item:has([data-list-placeholder="true"]) > .fi-fo-repeater-item-content { padding-inline: 0; }
    .document-alarm-content [data-list-placeholder="true"] { opacity: 1; }
    .document-alarm-content [data-list-placeholder="true"] input::placeholder,
    .document-alarm-content [data-list-placeholder="true"] .fi-input-wrp-prefix .fi-icon {
        color: var(--primary-700);
    }
    .dark .document-alarm-content [data-list-placeholder="true"] input::placeholder,
    .dark .document-alarm-content [data-list-placeholder="true"] .fi-input-wrp-prefix .fi-icon {
        color: var(--primary-400);
    }

    .document-alarm-content .fi-fo-repeater-item:has(.document-list-deleted) > .fi-fo-repeater-item-header {
        position: static;
        padding: .45rem .5rem;
    }
    .document-alarm-content .document-list-deleted { visibility: visible; }

    @media (min-width: 760px) {
        .document-alarm-editor:has(.document-alarm-group-primary):not(:has(.document-alarm-unit [data-validation-error])) .document-rubric-display-name {
            inline-size: calc(75% - .75rem);
        }

        .document-alarm-editor:has(.document-rubric-display-name):not(:has(.document-alarm-unit [data-validation-error])) .document-alarm-group-primary .fi-sc-component:has(> .document-alarm-unit) {
            display: contents;
        }

        .document-alarm-editor:has(.document-rubric-display-name):not(:has(.document-alarm-unit [data-validation-error])) .document-alarm-group-primary .document-alarm-unit {
            position: absolute;
            inset-block-start: 0;
            inset-inline-end: 0;
            inline-size: 25%;
            z-index: 1;
        }
    }
</style>
