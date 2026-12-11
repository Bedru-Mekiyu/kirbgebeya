<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** The rewrite rule that stops anything in public/uploads from being run by the web server. */
class UploadsExecutionBlockTest extends TestCase
{
    private function isBlocked(string $path): bool
    {
        $htaccess = file_get_contents(__DIR__ . '/../../.htaccess');
        $this->assertSame(1, preg_match('/^\s*RewriteRule\s+(\^public\/uploads\/\S+)\s+-\s+\[([^\]]+)\]/m', $htaccess, $rule));
        $this->assertContains('F', explode(',', $rule[2]));
        $flags = in_array('NC', explode(',', $rule[2])) ? 'i' : '';

        return preg_match('#' . $rule[1] . '#' . $flags, $path) === 1;
    }

    public function test_scripts_in_uploads_are_blocked_however_the_url_is_written(): void
    {
        foreach ([
            'public/uploads/env-read.php',
            'public/uploads/all/upload.php/1.js',
            'public/uploads/all/upload.PHP',
            'public/uploads/shell.phtml/x',
            'public/uploads/shell.php7',
            'public/uploads/shell.pht',
            'public/uploads/shell.phps',
            'public/uploads/page.shtml/x',
        ] as $path) {
            $this->assertTrue($this->isBlocked($path), $path);
        }
    }

    public function test_normal_uploads_are_still_served(): void
    {
        foreach (['public/uploads/all/photo.jpg', 'public/uploads/all/doc.pdf', 'public/uploads/all/my.phpbook.png'] as $path) {
            $this->assertFalse($this->isBlocked($path), $path);
        }
    }
}
