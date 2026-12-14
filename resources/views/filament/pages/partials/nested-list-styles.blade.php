{{-- Habillage ciblé : les champs, actions et déplacements restent ceux de Filament. --}}
<style>
    .document-list-input { transition: opacity .15s ease; }
    .document-list-input[data-list-placeholder="true"] { opacity: .45; }
    .document-nested-group > .fi-fo-builder-items > .fi-fo-builder-item { border: 0; box-shadow: none; background: transparent; }
    .document-nested-group > .fi-fo-builder-items > .fi-fo-builder-item > .fi-fo-builder-item-content { padding: .5rem 0; }
    .document-nested-items > .fi-fo-repeater-items { gap: .75rem; }
    .document-nested-items > .fi-fo-repeater-items > .fi-fo-repeater-item { position: relative; border: 0; box-shadow: none; background: transparent; }
    .document-nested-items > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-header { position: absolute; inset-inline-end: 0; top: .25rem; padding: 0; gap: .25rem; background: transparent; border: 0; z-index: 1; }
    .document-nested-items > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-header .fi-fo-repeater-item-header-label { display: none; }
    .document-nested-items > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-content { padding: 0; padding-inline-end: 4.5rem; border: 0; }
    .document-nested-items > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-content > .fi-sc { gap: .5rem; }
    .document-nested-children:has(> .fi-fo-repeater-items) { margin-inline-start: .75rem; padding-inline-start: .75rem; border-inline-start: 2px solid rgb(128 128 128 / .25); }
    /* Les actions d'un descendant ne réduisent pas la largeur à chaque niveau. */
    .document-nested-children { margin-inline-end: -4.5rem; }
    .document-list-deleted small { color: var(--danger-600); padding-inline-start: .35rem; }
    .dark .document-list-deleted small { color: var(--danger-400); }
    .fi-fo-repeater-item:has(> .fi-fo-repeater-item-header .document-list-deleted) > .fi-fo-repeater-item-content { display: none; }
    .document-nested-items > .fi-fo-repeater-items > .fi-fo-repeater-item:has(> .fi-fo-repeater-item-header .document-list-deleted) > .fi-fo-repeater-item-header { position: static; }
    .document-nested-items > .fi-fo-repeater-items > .fi-fo-repeater-item:has(> .fi-fo-repeater-item-header .document-list-deleted) > .fi-fo-repeater-item-header > .fi-fo-repeater-item-header-label { display: block; }
</style>
