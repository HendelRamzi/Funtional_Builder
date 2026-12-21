<x-filament-panels::page class="catalogue-order-page">
    <style>
        .catalogue-order-page .fi-header .fi-breadcrumbs {
            display: block;
        }

        .catalogue-order-page .fi-header-subheading {
            margin-top: .375rem;
            color: var(--gray-500);
            font-size: .875rem;
            line-height: 1.5;
        }

        .dark .catalogue-order-page .fi-header-subheading {
            color: var(--gray-400);
        }

        .catalogue-order-page :is(.fi-ta-header-ctn, .fi-ta-reorder-indicator) {
            display: none;
        }

        .catalogue-order-page .fi-ta-table > thead {
            position: absolute;
            inline-size: 1px;
            block-size: 1px;
            overflow: hidden;
            clip-path: inset(50%);
        }

        .catalogue-order-page .fi-ta-row:hover {
            background-color: var(--primary-50);
        }

        .dark .catalogue-order-page .fi-ta-row:hover {
            background-color: color-mix(in srgb, var(--primary-500) 12%, transparent);
        }

        .catalogue-order-page .fi-ta-reorder-handle > .fi-icon {
            display: none;
        }

        .catalogue-order-page .fi-ta-reorder-handle::before {
            content: '';
            inline-size: 12px;
            block-size: 18px;
            background: radial-gradient(circle, currentColor 1.25px, transparent 1.5px) 0 0 / 6px 6px;
        }
    </style>

    {{ $this->table }}
</x-filament-panels::page>
