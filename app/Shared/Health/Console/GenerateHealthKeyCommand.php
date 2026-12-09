<?php

declare(strict_types=1);

namespace App\Shared\Health\Console;

use Illuminate\Console\Command;

/** Writes a new HEALTH_DATA_KEY to .env (local development). Production keys come from the secret manager. */
final class GenerateHealthKeyCommand extends Command
{
    protected $signature = 'health:key {--show : Print the key instead of writing .env} {--force : Replace an existing key}';

    protected $description = 'Generate the health data encryption key (ADR-007)';

    public function handle(): int
    {
        $key = 'base64:'.base64_encode(random_bytes(32));

        if ($this->option('show')) {
            $this->line($key);

            return self::SUCCESS;
        }

        $path = $this->laravel->environmentFilePath();
        $env = is_file($path) ? (string) file_get_contents($path) : '';

        if (preg_match('/^HEALTH_DATA_KEY=.+$/m', $env) === 1 && ! $this->option('force')) {
            $this->components->warn('HEALTH_DATA_KEY is already set. Use --force to replace it (existing health data becomes unreadable unless the old key is kept in HEALTH_DATA_PREVIOUS_KEYS).');

            return self::FAILURE;
        }

        $env = preg_match('/^HEALTH_DATA_KEY=.*$/m', $env) === 1
            ? (string) preg_replace('/^HEALTH_DATA_KEY=.*$/m', 'HEALTH_DATA_KEY='.$key, $env)
            : rtrim($env, "\n")."\nHEALTH_DATA_KEY={$key}\n";

        file_put_contents($path, $env);
        $this->components->info('HEALTH_DATA_KEY written to .env.');

        return self::SUCCESS;
    }
}
