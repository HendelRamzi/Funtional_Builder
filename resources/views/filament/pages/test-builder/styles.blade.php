<style>
    .test-builder-page {
        --tb-canvas: #edf2e8;
        --tb-surface: #fff;
        --tb-soft: #eaf1e4;
        --tb-line: #dce5d8;
        --tb-ink: #21372c;
        --tb-muted: #526457;
        --tb-green: #00652f;
        --tb-hover: #004d25;
        --tb-shadow: 0 2px 6px rgb(25 61 39 / .08);
        --primary-50: #f1f7ee;
        --primary-100: #e5efe0;
        --primary-300: #a4cfa7;
        --primary-400: #75b681;
        --primary-500: #33864e;
        --primary-600: var(--tb-green);
        --primary-700: var(--tb-hover);
        color: var(--tb-ink);
        font-weight: 400;
    }

    .dark .test-builder-page {
        --tb-surface: #1d2c22;
        --tb-soft: #263a2d;
        --tb-line: #405748;
        --tb-ink: #edf4eb;
        --tb-muted: #b7c8b9;
        --tb-green: #267744;
        --tb-hover: #1a5d34;
    }

    body:has(.test-builder-page) :is(.fi-sidebar, .fi-topbar-ctn, .fi-layout-sidebar-toggle-btn-ctn) {
        display: none !important;
    }

    body:has(.test-builder-page) .fi-main-ctn { margin-inline-start: 0; background: #edf2e8; }
    .dark body:has(.test-builder-page) .fi-main-ctn { background: #152018; }
    body:has(.test-builder-page) .fi-main { padding-inline: clamp(.65rem, 2vw, 2rem); }
    .test-builder-page .fi-page-header-main-ctn { gap: 0; }
    .test-builder-page .fi-page-header-main-ctn > .fi-header { display: none; }
    .test-builder-page :is(h1, h2, h3, h4, .fi-btn, .fi-fo-field-label-content, .fi-fo-builder-item-header-label, .fi-fo-repeater-item-header-label) {
        font-weight: 500;
    }

    .tb-workbench {
        --tb-gap: 1rem;
        display: grid;
        gap: var(--tb-gap);
        grid-template-columns: minmax(0, 1fr);
        grid-template-areas: 'command' 'equipment' 'editor' 'comments';
        align-items: start;
    }

    .tb-card {
        min-width: 0;
        border: 1px solid var(--tb-line);
        border-radius: .8rem;
        background: var(--tb-surface);
        box-shadow: var(--tb-shadow);
    }

    .tb-commandbar {
        grid-area: command;
        position: sticky;
        top: .65rem;
        z-index: 20;
        padding: .65rem .8rem;
    }

    .test-builder-page :is(.tb-commandbar, .tb-brand, .tb-commands, .tb-view-switch, .tb-app-trigger, .tb-equipment-navigation) {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: .55rem;
    }

    .tb-commandbar { gap: .65rem 1rem; }
    .tb-brand h1 { font-size: 1.15rem; }
    .tb-commands { margin-inline-start: auto; }
    .tb-app-trigger { padding: .2rem; cursor: pointer; }
    .tb-app-trigger svg:first-child {
        box-sizing: content-box;
        padding: .45rem;
        background: var(--tb-green);
        color: white;
        border-radius: .45rem;
    }

    .tb-app-nav .fi-dropdown-panel { max-height: min(60vh, 30rem); overflow: auto; }
    .tb-nav-label { padding: .35rem .65rem; color: var(--tb-muted); font-size: .75rem; }
    .test-builder-page :is(.tb-app-trigger, .tb-view-switch, .tb-icon-button, .tb-tree, .tb-comments-header) svg {
        width: 1rem;
        height: 1rem;
        flex-shrink: 0;
    }

    .test-builder-page .tb-view-switch {
        gap: .15rem;
        padding: .17rem;
        border-radius: .45rem;
        background: var(--tb-soft);
    }

    .tb-view-switch button {
        display: inline-flex;
        align-items: center;
        gap: .35rem;
        padding: .43rem .62rem;
        border-radius: .34rem;
        font-size: .82rem;
        cursor: pointer;
    }

    .tb-view-switch button[aria-pressed=true], .tb-icon-button.tb-step {
        background: var(--tb-green);
        color: white;
    }

    .test-builder-page button:focus-visible { outline: 2px solid var(--primary-500); outline-offset: 2px; }

    .tb-outline { grid-area: outline; display: none; padding: 1rem; min-height: 100%; }
    .tb-outline-heading, .tb-search-heading { display: flex; align-items: center; justify-content: space-between; gap: .4rem; }
    .tb-outline h2, .tb-comments h2 { font-size: 1.05rem; }
    .tb-navigation { display: grid; min-width: 0; gap: .55rem; }
    .tb-search-heading { color: var(--tb-muted); font-size: .79rem; }
    .tb-search-heading button { text-decoration: underline; cursor: pointer; }

    .tb-tree { display: grid; gap: .6rem; margin-block-start: .2rem; }
    .tb-tree-section, .tb-tree-equipment { width: 100%; text-align: start; cursor: pointer; }
    .tb-tree-section { padding: .55rem .35rem; font-size: .9rem; }
    .tb-tree-section[aria-current=true], .tb-tree-section:hover, .tb-tree-item:hover, .tb-tree-item[data-selected=true] { background: var(--tb-soft); border-radius: .4rem; }
    .tb-tree-item { display: flex; min-width: 0; border-bottom: 1px solid var(--tb-line); }
    .tb-tree-equipment { display: flex; justify-content: space-between; align-items: center; gap: .45rem; padding: .55rem; min-width: 0; }
    .tb-tree-text { display: grid; gap: .15rem; overflow-wrap: anywhere; font-size: .9rem; }
    .tb-tree-text small { font-size: .76rem; color: var(--tb-muted); }
    .tb-tree-item[data-deleted=true] .tb-tree-text { text-decoration: line-through; }
    .tb-tree-item[data-selected=true] svg { color: var(--primary-500); }
    .tb-tree-comments { display: flex; align-items: center; gap: .15rem; margin-inline-end: .25rem; }
    .tb-tree-comments button { display: flex; cursor: pointer; gap: .15rem; align-items: center; padding: .25rem; font-size: .72rem; color: var(--tb-muted); }

    .tb-editor-heading {
        grid-area: equipment;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: .75rem;
        padding: 1rem clamp(.8rem, 2vw, 1.5rem);
        scroll-margin-top: 6rem;
        overflow-wrap: anywhere;
    }

    .tb-editor-heading h2 { font-size: clamp(1.45rem, 3vw, 2rem); line-height: 1.2; }
    .tb-editor-heading p { font-size: .9rem; color: var(--tb-muted); margin-top: .25rem; }
    .tb-equipment-navigation { flex-shrink: 0; }

    .tb-icon-button {
        display: inline-grid;
        place-items: center;
        width: 2rem;
        height: 2rem;
        border: 1px solid var(--tb-line);
        border-radius: .4rem;
        color: var(--tb-ink);
        background: var(--tb-soft);
        cursor: pointer;
    }

    .tb-icon-button:disabled { opacity: .48; cursor: default; }
    .tb-icon-button:not(:disabled):hover { filter: brightness(.92); }

    .tb-editor { grid-area: editor; position: relative; }
    .tb-rubric-bar { padding-inline-end: 3.25rem; border-bottom: 1px solid var(--tb-line); }
    .tb-rubric-tabs { display: flex; gap: .16rem; padding-inline: .65rem; overflow: auto; }
    .tb-rubric-tabs button {
        display: flex;
        align-items: center;
        justify-content: start;
        flex: 0 0 auto;
        gap: .35rem;
        height: 3rem;
        padding-inline: .6rem;
        border-bottom: 2px solid transparent;
        font-size: .84rem;
        cursor: pointer;
    }

    .tb-rubric-tabs button[aria-pressed=true] { border-color: var(--primary-500); }
    .tb-rubric-tabs button:hover { background: var(--tb-soft); }
    .tb-rubric-change { width: .4rem; height: .4rem; border-radius: 50%; background: #be3034; }
    .tb-form { padding: .85rem clamp(.65rem, 1.5vw, 1.2rem); min-width: 0; }
    .tb-empty { font-size: .8rem; color: var(--tb-muted); padding: .5rem .35rem; }
    .test-builder-page [data-workspace-hidden] { display: none !important; }
    .test-builder-page [data-workspace-equipment] { scroll-margin-top: 7rem; }

    /* Les formulaires et actions Filament restent montés lorsque la sélection change. */
    .tb-workbench[data-mode=focused] :is([data-workspace-section], [data-workspace-equipment], [data-workspace-rubric]) {
        background: transparent;
        box-shadow: none;
        border: 0;
        border-radius: 0;
    }

    .tb-workbench[data-mode=focused] :is([data-workspace-section], [data-workspace-equipment], [data-workspace-rubric]) > :is(.fi-fo-builder-item-content, .fi-fo-repeater-item-content) {
        padding: .35rem 0;
        border: 0;
    }

    .tb-workbench[data-mode=focused] [data-workspace-section] :is(.fi-fo-builder-items, .fi-fo-repeater-items) { gap: .5rem; }
    .tb-workbench[data-mode=focused][data-equipment-selected=true] :is(
        [data-workspace-section] > .fi-fo-builder-item-header,
        [data-workspace-structure-field] > .fi-fo-field-label-col,
        [data-workspace-section] .fi-fo-repeater-actions,
        [data-workspace-section] .fi-fo-repeater-add,
        [data-workspace-equipment] > .fi-fo-repeater-item-header .fi-fo-repeater-item-header-label,
        [data-workspace-rubric] > .fi-fo-builder-item-header .fi-fo-builder-item-header-label
    ) { display: none; }

    .tb-workbench[data-mode=focused]:not([data-editing-equipment=true]) [data-workspace-equipment]
        .fi-sc-component:has(> .fi-fo-field input:is([id$=".tag"], [id$=".description"])) { display: none; }

    .tb-workbench[data-mode=focused] :is([data-workspace-rubric], [data-workspace-equipment]) > :is(.fi-fo-builder-item-header, .fi-fo-repeater-item-header) {
        justify-content: flex-end;
        background: transparent;
        padding: .3rem 0;
        border-bottom: 1px solid var(--tb-line);
    }

    .tb-workbench[data-mode=focused] [data-workspace-rubrics] > .fi-fo-builder-block-picker {
        position: absolute;
        inset-block-start: .48rem;
        inset-inline-end: .7rem;
    }

    .tb-workbench[data-mode=focused] [data-workspace-rubrics] > .fi-fo-builder-block-picker .fi-dropdown-trigger .fi-btn {
        overflow: hidden;
        width: 2rem;
        height: 2rem;
        padding: 0;
        font-size: 0;
        border: 1px solid var(--primary-500);
        background: var(--tb-surface);
        color: var(--primary-500);
    }

    .tb-workbench[data-mode=focused] [data-workspace-rubrics] > .fi-fo-builder-block-picker .fi-dropdown-trigger .fi-btn::before {
        content: '+';
        font-size: 1.25rem;
        line-height: 1;
    }

    .tb-workbench[data-mode=focused] [data-workspace-rubrics] > .fi-fo-builder-block-picker .fi-btn:disabled {
        opacity: .55;
        cursor: default;
    }

    .tb-workbench[data-mode=focused] .fi-fo-builder-block-picker .fi-dropdown-panel { max-height: 16rem; overflow: auto; }

    .test-builder-page :is(.fi-input-wrp, .fi-section, .fi-modal-window, .fi-dropdown-panel) { --tw-ring-color: var(--tb-line); }
    .test-builder-page :is(.fi-modal-heading, .fi-section-header-heading, .fi-fo-field-label, .fi-input, .fi-select-input) { color: var(--tb-ink); }
    .test-builder-page .fi-btn { border-radius: .42rem; }
    .test-builder-page .fi-btn:is(.tb-verify, .fi-color-primary:not(.fi-outlined)) { background: var(--tb-green); color: white; }
    .test-builder-page .fi-btn:is(.tb-verify, .fi-color-primary:not(.fi-outlined)):hover { background: var(--tb-hover); }
    .test-builder-page .fi-btn.tb-verify > .fi-icon { color: inherit; }

    .test-builder-page .fi-fo-builder-item-preview h4 { font-weight: 500 !important; }
    .tb-condition-list { display: grid; gap: .45rem; }
    .tb-condition-list[data-nested] {
        margin: .45rem 0 0 1.15rem;
        padding: .5rem;
        border-inline-start: 2px solid var(--primary-300);
        border-radius: .35rem;
        background: var(--tb-soft);
    }
    .tb-condition-row { display: grid; grid-template-columns: 3.2rem minmax(0, 1fr); gap: .5rem; font-size: .86rem; }
    .tb-condition-row > span { padding: .3rem .5rem; border: 1px solid var(--tb-line); border-radius: .35rem; background: var(--tb-surface); }
    .tb-condition-row .tb-operator { color: var(--tb-muted); font-size: .77rem; text-align: center; }

    .tb-comments { grid-area: comments; display: flex; flex-direction: column; min-height: 100%; padding: 1rem; scroll-margin-top: 7rem; }
    .tb-comments-header { display: grid; grid-template-columns: 1fr auto; align-items: center; padding-block-end: .65rem; border-bottom: 1px solid var(--tb-line); }
    .tb-comments-header h2 { display: flex; align-items: center; gap: .45rem; }
    .tb-comments-header p { grid-column: 1 / -1; color: var(--tb-muted); font-size: .82rem; overflow-wrap: anywhere; }
    .tb-comment-count { padding: .08rem .4rem; background: var(--tb-green); color: white; border-radius: .28rem; font-size: .75rem; }
    .tb-threads { max-height: 34rem; overflow: auto; }
    .tb-thread { display: grid; gap: .7rem; padding: .85rem 0; border-bottom: 1px solid var(--tb-line); }
    .tb-thread-actions, .tb-message-header, .tb-composer-actions { display: flex; align-items: center; flex-wrap: wrap; gap: .45rem; }
    .tb-thread-actions, .tb-composer-actions { justify-content: flex-end; color: var(--tb-muted); font-size: .74rem; }
    .tb-message { display: grid; gap: .35rem; font-size: .85rem; }
    .tb-message p { white-space: pre-wrap; overflow-wrap: anywhere; }
    .tb-message time { display: block; font-size: .73rem; color: var(--tb-muted); }
    .tb-message-actions { display: flex; margin-inline-start: auto; }
    .tb-avatar { display: grid; place-items: center; width: 2rem; height: 2rem; border-radius: .4rem; background: var(--tb-soft); font-size: .75rem; }
    .tb-comment-composer { display: grid; gap: .55rem; margin-top: auto; padding-top: 1rem; }

    @media (min-width: 55rem) {
        .tb-workbench {
            grid-template-columns: clamp(12rem, 21vw, 19rem) minmax(0, 1fr);
            grid-template-areas: 'command command' 'outline equipment' 'outline editor' 'outline comments';
        }
        .tb-outline { display: block; }
        .test-builder-page .tb-mobile-outline { display: none; }
    }

    @media (min-width: 75rem) {
        .tb-workbench[data-comments-open=true] {
            grid-template-columns: clamp(12rem, 21vw, 19rem) minmax(0, 1fr) clamp(17rem, 26vw, 24rem);
            grid-template-areas: 'command command command' 'outline equipment equipment' 'outline editor comments';
        }
    }

    @media (max-width: 40rem) {
        .tb-commandbar { position: static; }
        .tb-commands { margin-inline-start: 0; }
        .tb-equipment-navigation { gap: .25rem; }
    }
</style>
