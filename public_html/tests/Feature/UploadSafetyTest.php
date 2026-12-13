<?php

namespace Tests\Feature;

use App\Models\Upload;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** An upload must never be saved as something the web server would execute or render as a page. */
class UploadSafetyTest extends TestCase
{
    use DatabaseTransactions;

    private array $written = [];

    protected function tearDown(): void
    {
        foreach ($this->written as $path) {
            @unlink(base_path('public/' . $path));
        }
        parent::tearDown();
    }

    private function upload(string $name, string $contents): ?string
    {
        $user = User::create(['name' => 'Audit uploader', 'email' => 'audit-' . uniqid() . '@localhost.test', 'password' => bcrypt('Secret12345!')]);
        $file = tempnam(sys_get_temp_dir(), 'audit');
        file_put_contents($file, $contents);
        $this->actingAs($user)->post('/aiz-uploader/upload', ['aiz_file' => new UploadedFile($file, $name, null, null, true)]);
        $path = Upload::where('user_id', $user->id)->value('file_name');
        if ($path) {
            $this->written[] = $path;
        }

        return $path;
    }

    public function test_script_disguised_as_a_picture_is_not_saved_as_a_script(): void
    {
        foreach ([
            'picture.jpg' => "<?php echo 'audit'; ?>",
            'notes.txt' => "<?php echo 'audit'; ?>",
            'photo.png' => '<html><body><script>alert(1)</script></body></html>',
        ] as $name => $contents) {
            $path = $this->upload($name, $contents);

            $allowed = pathinfo($name, PATHINFO_EXTENSION);
            $this->assertTrue($path === null || pathinfo($path, PATHINFO_EXTENSION) === $allowed, "$name was saved as $path");
        }
    }

    public function test_real_pictures_and_documents_still_upload(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        $this->assertStringEndsWith('.png', (string) $this->upload('photo.png', $png));
        $this->assertStringEndsWith('.txt', (string) $this->upload('notes.txt', 'just words'));
    }

    public function test_the_web_server_refuses_pages_and_scripts_in_uploads(): void
    {
        $rules = file_get_contents(base_path('public/uploads/.htaccess'));
        preg_match('/<FilesMatch "(.+?)">\s*Require all denied/', $rules, $deny);

        foreach (['a.php', 'a.PHP5', 'a.phtml', 'a.phar', 'a.html', 'a.HTM', 'a.shtml', 'a.xhtml', 'a.js'] as $name) {
            $this->assertMatchesRegularExpression('#' . ($deny[1] ?? '(?!)') . '#', $name);
        }
        foreach (['a.jpg', 'a.png', 'a.pdf', 'a.mp4', 'a.zip', 'a.json'] as $name) {
            $this->assertDoesNotMatchRegularExpression('#' . ($deny[1] ?? '(?!)') . '#', $name);
        }
    }
}
