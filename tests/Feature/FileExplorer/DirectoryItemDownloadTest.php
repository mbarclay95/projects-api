<?php

namespace Tests\Feature\FileExplorer;

use App\Models\Users\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class DirectoryItemDownloadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        Storage::disk('media')->put('shows/ep1.mkv', 'episode one');
    }

    public function test_download_url_requires_auth(): void
    {
        $this->getJson('api/file-explorer/download-url?path=shows/ep1.mkv')->assertUnauthorized();
    }

    public function test_download_url_returns_a_relative_signed_url_for_a_file(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->getJson('api/file-explorer/download-url?path=shows/ep1.mkv')
            ->assertOk();

        $this->assertStringStartsWith('/api/file-explorer/download?', $response->json('url'));
    }

    public function test_download_url_404s_for_a_directory_a_missing_path_and_traversal(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson('api/file-explorer/download-url?path=shows')->assertNotFound();
        $this->getJson('api/file-explorer/download-url?path=shows/nope.mkv')->assertNotFound();
        $this->getJson('api/file-explorer/download-url?path=../etc/passwd')->assertNotFound();
    }

    public function test_a_signed_url_streams_the_file_without_authentication(): void
    {
        $response = $this->getJson($this->signedUrl())->assertOk();

        $this->assertSame('episode one', $response->streamedContent());
        $disposition = $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString('ep1.mkv', $disposition);
    }

    public function test_an_altered_signature_is_forbidden(): void
    {
        $this->getJson($this->signedUrl().'x')->assertForbidden();
    }

    public function test_an_expired_url_is_forbidden(): void
    {
        $url = $this->signedUrl();

        $this->travel(6)->minutes();

        $this->getJson($url)->assertForbidden();
    }

    public function test_an_unsigned_request_is_forbidden(): void
    {
        $this->getJson('/api/file-explorer/download?path=shows/ep1.mkv')->assertForbidden();
    }

    private function signedUrl(): string
    {
        return URL::temporarySignedRoute(
            'file-explorer.download',
            now()->addMinutes(5),
            ['path' => 'shows/ep1.mkv'],
            absolute: false,
        );
    }
}
