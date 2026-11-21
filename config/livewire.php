<?php

return [
    // Sections → équipements → rubriques → contenus → listes imbriquées.
    // Les autres limites de payload conservent les valeurs par défaut de Livewire.
    'payload' => [
        'max_size' => 1024 * 1024,
        'max_nesting_depth' => 32,
        'max_calls' => 50,
        'max_components' => 200,
    ],
];
