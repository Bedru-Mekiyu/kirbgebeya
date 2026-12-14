<?php

namespace Tests\Feature;

use Tests\TestCase;

/** The nightly backup: a complete database dump, old ones pruned, nothing half-written left behind. */
class BackupTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/kirb-backup-' . uniqid();
        $local = '/home/bedru/.local/opt/mariadb/bin/mysqldump';
        if (is_executable($local)) {
            config(['database.dump_binary' => $local]);
        }
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    public function test_it_writes_a_complete_private_dump_and_keeps_only_seven(): void
    {
        mkdir($this->dir, 0700, true);
        foreach (range(1, 9) as $day) {
            file_put_contents("{$this->dir}/db-2026010{$day}-010000.sql.gz", 'old');
        }

        $this->artisan('kirb:backup', ['--dir' => $this->dir])->assertExitCode(0);

        $files = glob($this->dir . '/db-*.sql.gz');
        $this->assertCount(7, $files);
        $this->assertFileDoesNotExist("{$this->dir}/db-20260101-010000.sql.gz");
        $new = end($files);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($new)), -4));
        $sql = implode('', gzfile($new));
        $this->assertStringContainsString('CREATE TABLE `orders`', $sql);
        $this->assertStringContainsString('Dump completed', substr($sql, -200));
    }

    public function test_a_failed_dump_leaves_no_file_and_reports_failure(): void
    {
        $connection = config('database.default');
        config(["database.connections.{$connection}.password" => 'wrong-password-' . uniqid(), "database.connections.{$connection}.username" => 'nobody_here']);

        $this->artisan('kirb:backup', ['--dir' => $this->dir])->assertExitCode(1);

        $this->assertSame([], glob($this->dir . '/*') ?: []);
    }
}
