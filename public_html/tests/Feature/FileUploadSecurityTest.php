<?php

namespace Tests\Feature;

use App\Models\Upload;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FileUploadSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private array $createdFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.system_key' => 'test-system-key']);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $path) {
            if (file_exists($path)) {
                @unlink($path);
            }
        }
        parent::tearDown();
    }

    public function test_api_base64_image_upload_blocks_path_traversal_php_shells_and_spoofed_images()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        Sanctum::actingAs($customer);

        $traversalTarget = public_path('traversal_probe_should_not_exist.txt');
        @unlink($traversalTarget);

        // 1. Path traversal attempt must fail BEFORE touching disk
        foreach ([
            '/api/v2/file/image-upload',
            '/api/v2/profile/update-image',
            '/api/v2/profile/image-upload',
        ] as $endpoint) {
            $this->withHeaders(['System-Key' => 'test-system-key'])
                ->postJson($endpoint, [
                    'filename' => '../../traversal_probe_should_not_exist.txt',
                    'image' => base64_encode('overwrite attempt'),
                ])->assertStatus(400)
                ->assertJson(['result' => false]);

            $this->assertFileDoesNotExist($traversalTarget);

            // 2. Disallowed .php extension rejected
            $this->withHeaders(['System-Key' => 'test-system-key'])
                ->postJson($endpoint, [
                    'filename' => 'shell.php',
                    'image' => base64_encode('<?php echo 1; ?>'),
                ])->assertStatus(400)
                ->assertJson(['result' => false]);

            // 3. Non-image bytes masquerading as .png rejected
            $this->withHeaders(['System-Key' => 'test-system-key'])
                ->postJson($endpoint, [
                    'filename' => 'fake.png',
                    'image' => base64_encode('<?php system($_GET["x"]); ?>'),
                ])->assertStatus(400)
                ->assertJson(['result' => false]);
        }
    }

    public function test_api_uploads_sanitize_svg_xss_and_accept_valid_png()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        Sanctum::actingAs($customer);

        // 1. Base64 SVG XSS stripped on write
        $dirtySvg = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><circle cx="10" cy="10" r="5"/></svg>';
        $res = $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/file/image-upload', [
                'filename' => 'icon.svg',
                'image' => base64_encode($dirtySvg),
            ])->assertStatus(200)
            ->assertJson(['result' => true]);

        $upload = Upload::findOrFail($res->json('upload_id'));
        $fullPath = public_path($upload->file_name);
        $this->createdFiles[] = $fullPath;

        $this->assertFileExists($fullPath);
        $storedContent = file_get_contents($fullPath);
        $this->assertStringNotContainsString('<script', strtolower($storedContent));
        $this->assertStringNotContainsString('onload', strtolower($storedContent));

        // 2. Multipart customer upload also sanitizes SVG
        $tmpSvg = tempnam(sys_get_temp_dir(), 'svgtest');
        file_put_contents($tmpSvg, $dirtySvg);
        $uploadedFile = new UploadedFile($tmpSvg, 'multipart.svg', 'image/svg+xml', null, true);

        $beforeCount = Upload::where('user_id', $customer->id)->count();
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->post('/api/v2/file/upload', [
                'aiz_file' => $uploadedFile,
            ])->assertStatus(200);
        @unlink($tmpSvg);

        $latest = Upload::where('user_id', $customer->id)->orderByDesc('id')->firstOrFail();
        $this->assertGreaterThan($beforeCount, Upload::where('user_id', $customer->id)->count());
        $multipartPath = public_path($latest->file_name);
        $this->createdFiles[] = $multipartPath;
        $storedMultipart = file_get_contents($multipartPath);
        $this->assertStringNotContainsString('<script', strtolower($storedMultipart));
        $this->assertStringNotContainsString('onload', strtolower($storedMultipart));

        // 3. Valid 1x1 PNG accepted
        $tinyPngBase64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $pngRes = $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/profile/image-upload', [
                'filename' => 'avatar.png',
                'image' => $tinyPngBase64,
            ])->assertStatus(200)
            ->assertJson(['result' => true]);

        $pngUpload = Upload::findOrFail($pngRes->json('upload_id'));
        $this->createdFiles[] = public_path($pngUpload->file_name);
        $this->assertSame('png', $pngUpload->extension);
    }

    public function test_api_file_listing_and_deletion_are_scoped_to_owner()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $adminUpload = new Upload();
        $adminUpload->file_original_name = 'admin-secret-doc';
        $adminUpload->file_name = 'uploads/all/admin-secret-doc.png';
        $adminUpload->user_id = $admin->id;
        $adminUpload->extension = 'png';
        $adminUpload->type = 'image';
        $adminUpload->file_size = 100;
        $adminUpload->save();

        Sanctum::actingAs($customer);

        // Customer listing must not leak admin's upload
        $listRes = $this->withHeaders(['System-Key' => 'test-system-key'])
            ->getJson('/api/v2/file-all')
            ->assertStatus(200);

        $ids = collect($listRes->json('data'))->pluck('id')->all();
        $this->assertNotContains($adminUpload->id, $ids);

        // Seller also cannot delete admin upload (previously customer check excluded seller)
        $seller = User::where('email', 'seller@example.com')->firstOrFail();
        Sanctum::actingAs($seller);

        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->getJson('/api/v2/file/delete/' . $adminUpload->id)
            ->assertStatus(403)
            ->assertJson(['result' => false]);

        $this->assertNotNull(Upload::find($adminUpload->id));

        // Customer cannot delete admin upload via seller file delete endpoint either
        Sanctum::actingAs($customer);
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->getJson('/api/v2/seller/file/delete/' . $adminUpload->id)
            ->assertStatus(403)
            ->assertJson(['result' => false]);

        $this->assertNotNull(Upload::find($adminUpload->id));

        // Seller multipart SVG upload sanitizes XSS
        $dirtySvg = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><circle cx="10" cy="10" r="5"/></svg>';
        $tmpSvg = tempnam(sys_get_temp_dir(), 'sellersvg');
        file_put_contents($tmpSvg, $dirtySvg);
        $uploadedSvg = new UploadedFile($tmpSvg, 'seller.svg', 'image/svg+xml', null, true);

        Sanctum::actingAs($seller);
        $beforeSellerCount = Upload::where('user_id', $seller->id)->count();
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->post('/api/v2/seller/file/upload', [
                'aiz_file' => $uploadedSvg,
            ])->assertStatus(200)
            ->assertJson(['result' => true]);
        @unlink($tmpSvg);

        $sellerLatest = Upload::where('user_id', $seller->id)->orderByDesc('id')->firstOrFail();
        $this->assertGreaterThan($beforeSellerCount, Upload::where('user_id', $seller->id)->count());
        $sellerPath = public_path($sellerLatest->file_name);
        $this->createdFiles[] = $sellerPath;
        $storedSellerSvg = file_get_contents($sellerPath);
        $this->assertStringNotContainsString('<script', strtolower($storedSellerSvg));
        $this->assertStringNotContainsString('onload', strtolower($storedSellerSvg));
    }
}
