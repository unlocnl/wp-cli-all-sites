<?php

declare(strict_types=1);

use Unloc\WpCliAllSites\AllSitesRunner;

if (! class_exists('WP_CLI')) {
    return;
}

WP_CLI::add_hook('before_run_command', function (array $args, array $assocArgs): void {
    $runner = new AllSitesRunner($args, $assocArgs);

    if (! $runner->shouldRun()) {
        return;
    }

    $runner->run();
    WP_CLI::halt(0);
});
