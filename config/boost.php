<?php

return [
    'enabled' => env('APP_ENV', 'production') === 'local' && (bool) env('BOOST_ENABLED', true),

    'browser_logs_watcher' => (bool) env('BOOST_BROWSER_LOGS_WATCHER', false),
];
