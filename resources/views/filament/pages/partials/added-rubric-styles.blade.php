<style>
    .fi-page .fi-fo-builder-item:has(> .fi-fo-builder-item-header [data-rubric-title]) {
        background-color: color-mix(in srgb, var(--danger-500) 5%, white);
    }

    .dark .fi-page .fi-fo-builder-item:has(> .fi-fo-builder-item-header [data-rubric-title]) {
        background-color: color-mix(in srgb, var(--danger-500) 10%, var(--gray-900));
    }

    .fi-fo-builder-item:has(> .fi-fo-builder-item-header [data-rubric-title]) [data-revision="added"] {
        color: inherit !important;
    }
</style>
