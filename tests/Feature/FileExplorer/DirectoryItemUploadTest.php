<?php

namespace Tests\Feature\FileExplorer;

use App\Models\Users\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DirectoryItemUploadTest extends TestCase
{
    private const URL = 'api/file-explorer/upload';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
    }

    private function upload(string $name, ?string $dir = 'shows', string $content = 'new'): \Illuminate\Testing\TestResponse
    {
        $data = ['file' => UploadedFile::fake()->createWithContent($name, $content)];
        if ($dir !== null) {
            $data['workingDirectory'] = $dir;
        }

        return $this->postJson(self::URL, $data);
    }

    public function test_requires_auth(): void
    {
        $this->upload('ep1.mkv')->assertUnauthorized();
    }

    public function test_uploads_to_the_root_with_empty_or_omitted_directory(): void
    {
        $this->actingAs(User::factory()->create());

        $this->upload('ep1.mkv', '')->assertCreated()->assertExactJson(['id' => 'ep1.mkv', 'type' => 'file']);
        $this->assertSame('new', Storage::disk('media')->get('ep1.mkv'));

        Storage::disk('media')->delete('ep1.mkv');
        $this->upload('ep1.mkv', null)->assertCreated()->assertExactJson(['id' => 'ep1.mkv', 'type' => 'file']);
        $this->assertSame('new', Storage::disk('media')->get('ep1.mkv'));
    }

    public function test_uploads_into_an_existing_directory(): void
    {
        $this->actingAs(User::factory()->create());
        Storage::disk('media')->makeDirectory('shows');

        $this->upload('ep1.mkv')->assertCreated()->assertExactJson(['id' => 'ep1.mkv', 'type' => 'file']);
        $this->assertSame('new', Storage::disk('media')->get('shows/ep1.mkv'));
    }

    public static function collisions(): array
    {
        return [
            'first copy' => ['ep1.mkv', ['ep1.mkv'], 'ep1 (1).mkv'],
            'next free' => ['ep1.mkv', ['ep1.mkv', 'ep1 (1).mkv'], 'ep1 (2).mkv'],
            'gap is reused' => ['ep1.mkv', ['ep1.mkv', 'ep1 (2).mkv'], 'ep1 (1).mkv'],
            'last dot splits' => ['archive.tar.gz', ['archive.tar.gz'], 'archive.tar (1).gz'],
            'no extension' => ['README', ['README'], 'README (1)'],
            'leading dot' => ['.env', ['.env'], '.env (1)'],
            'directory of same name' => ['notes', ['notes/keep.txt'], 'notes (1)'],
        ];
    }

    #[DataProvider('collisions')]
    public function test_name_collisions_never_overwrite(string $name, array $existing, string $expected): void
    {
        $this->actingAs(User::factory()->create());
        $disk = Storage::disk('media');
        $disk->makeDirectory('shows');
        foreach ($existing as $path) {
            $disk->put('shows/'.$path, 'old '.$path);
        }

        $this->upload($name)->assertCreated()->assertExactJson(['id' => $expected, 'type' => 'file']);

        $this->assertSame('new', $disk->get('shows/'.$expected));
        foreach ($existing as $path) {
            $this->assertSame('old '.$path, $disk->get('shows/'.$path));
        }
    }

    public function test_a_missing_or_escaping_directory_is_404(): void
    {
        $this->actingAs(User::factory()->create());

        $this->upload('ep1.mkv', 'missing')->assertNotFound();
        $this->upload('ep1.mkv', '../etc')->assertNotFound();
    }

    public function test_the_file_field_is_required(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson(self::URL, ['workingDirectory' => ''])->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_a_dot_dot_file_name_is_rejected(): void
    {
        $this->actingAs(User::factory()->create());

        $this->upload('..', '')->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_the_size_limit_is_one_gigabyte(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson(self::URL, ['file' => UploadedFile::fake()->create('big.mkv', 1048577)])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson(self::URL, ['file' => UploadedFile::fake()->create('max.mkv', 1048576)])
            ->assertCreated();
    }
}
