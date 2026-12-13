<?php

declare(strict_types=1);

return [
    'nav' => 'Channels',
    'title' => 'Channels',
    'description' => 'Connect your online stores and marketplaces to Vendolum.',
    'overview' => [
        'empty' => 'No store is connected yet.',
        'coming' => 'Connections, product matching, stock and price sync and online orders arrive in the next releases and appear here once they are switched on for your workspace.',
        'help_link' => 'Channels help',
    ],
    'help' => [
        'title' => 'Channels help',
        'intro' => 'Channels connect a store or marketplace to your products, stock and orders in Vendolum.',
        'connections' => 'A connection is one store of your workspace. New connections start in shadow mode: Vendolum calculates and shows what it would send, but writes nothing to the store until you take the connection live.',
        'permissions' => 'Viewing connections, managing them and approving orders are separate permissions; ask the workspace owner if something is missing.',
    ],
];
