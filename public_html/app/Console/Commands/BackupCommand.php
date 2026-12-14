<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * Dumps the database (and, with --uploads, the uploaded files) outside the web root.
 * These copies sit on the same server, so they do not replace a copy kept elsewhere.
 */
class BackupCommand extends Command
{
    protected $signature = 'kirb:backup {--dir= : Where to write} {--uploads : Also archive uploaded files}';

    protected $description = 'Back up the database, and optionally the uploads';

    private const KEEP_DATABASE = 7;
    private const KEEP_UPLOADS = 2;

    public function handle(): int
    {
        $dir = $this->option('dir') ?: dirname(base_path()) . '/db-backups/daily';
        if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
            $this->error("Cannot create $dir");

            return self::FAILURE;
        }

        $stamp = date('Ymd-His');
        if (!$this->dumpDatabase("$dir/db-$stamp.sql.gz")) {
            return self::FAILURE;
        }
        $this->prune("$dir/db-*.sql.gz", self::KEEP_DATABASE);

        if ($this->option('uploads') && is_dir(base_path('public/uploads'))) {
            $archive = "$dir/uploads-$stamp.tar.gz";
            $tar = new Process(['tar', '-czf', $archive, '-C', base_path('public'), 'uploads']);
            $tar->setTimeout(1800)->run();
            if (!$tar->isSuccessful()) {
                @unlink($archive);
                $this->error('Uploads archive failed: ' . trim($tar->getErrorOutput()));

                return self::FAILURE;
            }
            chmod($archive, 0600);
            $this->prune("$dir/uploads-*.tar.gz", self::KEEP_UPLOADS);
        }

        $this->info("Backup written to $dir");

        return self::SUCCESS;
    }

    private function dumpDatabase(string $target): bool
    {
        $db = config('database.connections.' . config('database.default'));
        // the password goes in a private file, so it never shows in the process list
        $options = tempnam(sys_get_temp_dir(), 'kirb');
        $quote = fn ($value) => '"' . addcslashes((string) $value, "\\\"") . '"';
        file_put_contents($options, "[client]\n"
            . 'user=' . $quote($db['username']) . "\n"
            . 'password=' . $quote($db['password']) . "\n"
            . (empty($db['unix_socket']) ? 'host=' . $quote($db['host']) . "\nport=" . (int) $db['port'] . "\n" : 'socket=' . $quote($db['unix_socket']) . "\n"));

        $partial = "$target.partial";
        touch($partial);
        chmod($partial, 0600);
        $gz = gzopen($partial, 'wb6');
        $tail = '';
        try {
            $dump = new Process([
                config('database.dump_binary', 'mysqldump'), "--defaults-extra-file=$options",
                '--single-transaction', '--quick', '--no-tablespaces', '--default-character-set=utf8mb4', $db['database'],
            ]);
            $dump->setTimeout(1800);
            $errors = '';
            $dump->run(function ($type, $output) use ($gz, &$tail, &$errors) {
                if ($type === Process::OUT) {
                    gzwrite($gz, $output);
                    $tail = substr($tail . $output, -200);
                } else {
                    $errors .= $output;
                }
            });
        } finally {
            gzclose($gz);
            @unlink($options);
        }

        if (!$dump->isSuccessful() || !str_contains($tail, 'Dump completed')) {
            @unlink($partial);
            $this->error('Database dump failed: ' . trim($errors));

            return false;
        }

        return rename($partial, $target);
    }

    private function prune(string $pattern, int $keep): void
    {
        $files = glob($pattern) ?: [];
        rsort($files);
        foreach (array_slice($files, $keep) as $old) {
            @unlink($old);
        }
    }
}
