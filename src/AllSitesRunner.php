<?php

declare(strict_types=1);

namespace Unloc\WpCliAllSites;

use WP_CLI;

class AllSitesRunner
{
    private const DESTRUCTIVE_PREFIXES = [
        ['site', 'archive'],
        ['site', 'deactivate'],
        ['site', 'delete'],
        ['site', 'empty'],
        ['site', 'spam'],
    ];

    private const STRIP_KEYS = ['all-sites', 'continue-on-error', 'except'];

    public function __construct(
        private readonly array $args,
        private readonly array $assocArgs,
    ) {
    }

    public function shouldRun(): bool
    {
        return isset($this->assocArgs['all-sites']);
    }

    public function run(): void
    {
        $this->validate();
        $sites = $this->fetchSites();
        $sites = $this->filterExcluded($sites);
        $this->checkDestructive($sites);

        $continueOnError = isset($this->assocArgs['continue-on-error']);
        $total = count($sites);
        $succeeded = 0;
        $failed = [];

        foreach ($sites as $index => $siteUrl) {
            $label = $this->stripScheme(rtrim($siteUrl, '/'));
            WP_CLI::log(sprintf('--- [%d/%d] %s ---', $index + 1, $total, $label));

            $command = $this->buildCommandString($siteUrl);
            $exitCode = $this->launchCommand($command);

            if ($exitCode !== 0) {
                $failed[] = $label;

                if (! $continueOnError) {
                    WP_CLI::error("Command failed on {$label}. Use --continue-on-error to skip failures.");
                }
            } else {
                $succeeded++;
            }

            WP_CLI::log('');
        }

        if (! empty($failed)) {
            WP_CLI::log('=== Summary ===');
            WP_CLI::log(sprintf('%d succeeded, %d failed', $succeeded, count($failed)));
            WP_CLI::log('Failed: ' . implode(', ', $failed));
            WP_CLI::halt(1);
        }

        WP_CLI::success(sprintf('Ran on %d site(s).', $succeeded));
    }

    private function validate(): void
    {
        if ($this->hasExplicitUrl()) {
            WP_CLI::error('Cannot use --all-sites together with --url.');
        }

        if (! function_exists('is_multisite') || ! is_multisite()) {
            WP_CLI::error('--all-sites requires a WordPress multisite installation.');
        }
    }

    private function fetchSites(): array
    {
        $sites = get_sites([
            'fields' => 'ids',
            'number' => 0,
        ]);

        if (empty($sites)) {
            WP_CLI::error('No sites found in the network.');
        }

        $urls = [];
        foreach ($sites as $blogId) {
            $urls[] = get_site_url($blogId);
        }

        return $urls;
    }

    private function filterExcluded(array $urls): array
    {
        if (! isset($this->assocArgs['except'])) {
            return $urls;
        }

        $excludes = array_map('trim', explode(',', $this->assocArgs['except']));
        $excludeIds = [];
        $excludeUrls = [];

        foreach ($excludes as $exclude) {
            if (is_numeric($exclude)) {
                $excludeIds[] = (int) $exclude;
            } else {
                $excludeUrls[] = rtrim($this->stripScheme($exclude), '/');
            }
        }

        foreach ($excludeIds as $id) {
            $url = get_site_url($id);
            if ($url) {
                $excludeUrls[] = rtrim($this->stripScheme($url), '/');
            }
        }

        $filtered = array_filter($urls, function (string $url) use ($excludeUrls): bool {
            $normalized = rtrim($this->stripScheme($url), '/');

            foreach ($excludeUrls as $exclude) {
                if ($normalized === $exclude) {
                    return false;
                }
            }

            return true;
        });

        if (empty($filtered)) {
            WP_CLI::error('All sites were excluded by --except. Nothing to run.');
        }

        return array_values($filtered);
    }

    private function launchCommand(string $commandString): int
    {
        $php = escapeshellarg(getenv('WP_CLI_PHP') ?: PHP_BINARY);
        $script = escapeshellarg($GLOBALS['argv'][0]);

        $command = "{$php} {$script} --no-color {$commandString} < /dev/null 2>&1";

        $returnCode = 0;
        passthru($command, $returnCode);

        return $returnCode;
    }

    private function buildCommandString(string $siteUrl): string
    {
        $parts = array_map('escapeshellarg', $this->args);

        foreach ($this->assocArgs as $key => $value) {
            if (in_array($key, self::STRIP_KEYS, true)) {
                continue;
            }

            if ($value === true) {
                $parts[] = escapeshellarg("--{$key}");
            } else {
                $parts[] = escapeshellarg("--{$key}={$value}");
            }
        }

        $parts[] = escapeshellarg('--url=' . $this->stripScheme($siteUrl));

        return implode(' ', $parts);
    }

    private function checkDestructive(array $sites): void
    {
        if (isset($this->assocArgs['yes'])) {
            return;
        }

        $isDestructive = false;
        foreach (self::DESTRUCTIVE_PREFIXES as $prefix) {
            if (array_slice($this->args, 0, count($prefix)) === $prefix) {
                $isDestructive = true;
                break;
            }
        }

        if (! $isDestructive) {
            return;
        }

        $command = implode(' ', $this->args);
        $count = count($sites);

        WP_CLI::warning(sprintf(
            'You are about to run `%s` on %d site(s). This is a destructive operation.',
            $command,
            $count
        ));

        fwrite(STDOUT, 'Are you sure? [y/N] ');
        $answer = strtolower(trim(fgets(STDIN)));

        if ($answer !== 'y' && $answer !== 'yes') {
            WP_CLI::error('Aborted.');
        }
    }

    private function hasExplicitUrl(): bool
    {
        foreach ($GLOBALS['argv'] as $arg) {
            if ($arg === '--url' || str_starts_with($arg, '--url=')) {
                return true;
            }
        }

        return false;
    }

    private function stripScheme(string $url): string
    {
        return preg_replace('#^https?://#', '', $url);
    }
}
