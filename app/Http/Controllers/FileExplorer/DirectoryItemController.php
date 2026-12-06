<?php

namespace App\Http\Controllers\FileExplorer;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use League\Flysystem\PathTraversalDetected;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Validation\ValidationException;

class DirectoryItemController extends Controller
{
    protected static array $indexRules = [
        'path' => 'nullable|string',
    ];

    protected static array $storeRules = [
        'newName' => 'required|string',
        'workingDirectory' => 'required|string',
        'type' => 'required|string',
    ];

    protected static array $updateRules = [
        'id' => 'required|string',
        'type' => 'required|string',
        'newPath' => 'required|string',
        'workingDirectory' => 'required|string',
        'mode' => 'required|string', // mv or cp
    ];

    protected static array $destroyRules = [
        'id' => 'required|string',
        'type' => 'required|string',
        'workingDirectory' => 'required|string',
    ];

    protected static array $downloadRules = [
        'path' => 'required|string',
    ];

    protected static array $uploadRules = [
        'file' => 'required|file|max:1048576',
        'workingDirectory' => 'nullable|string',
    ];

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate(static::$indexRules);
        $disk = $this->disk();
        $directories = $disk->directories($validated['path'] ?? '');
        $files = $disk->files($validated['path'] ?? '');
        sort($directories, SORT_NATURAL);
        sort($files, SORT_NATURAL);
        $items = [];
        foreach ($directories as $directory) {
            if (isset($validated['path'])) {
                $directory = str_replace($validated['path'].'/', '', $directory);
            }
            $items[] = [
                'id' => $directory,
                'type' => 'dir',
            ];
        }
        foreach ($files as $file) {
            if (isset($validated['path'])) {
                $file = str_replace($validated['path'].'/', '', $file);
            }
            $items[] = [
                'id' => $file,
                'type' => 'file',
            ];
        }

        return new JsonResponse($items);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(static::$storeRules);
        $disk = $this->disk();
        $disk->makeDirectory($validated['workingDirectory'].'/'.$validated['newName']);

        return new JsonResponse([
            'id' => $validated['newName'],
            'type' => 'dir',
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @throws ValidationException
     */
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate(static::$updateRules);
        $disk = $this->disk();
        if ($validated['mode'] == 'mv') {
            $disk->move($validated['workingDirectory'].'/'.$validated['id'], $validated['newPath']);
        } elseif ($validated['mode'] == 'cp') {
            $disk->copy($validated['workingDirectory'].'/'.$validated['id'], $validated['newPath']);
        } else {
            throw ValidationException::withMessages(['mode must be mv or cp']);
        }
        $split = explode('/', $validated['newPath']);

        return new JsonResponse([
            'id' => $split[count($split) - 1],
            'type' => $validated['type'],
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate(static::$destroyRules);
        $disk = $this->disk();
        if ($validated['type'] === 'dir') {
            $disk->deleteDirectory($validated['workingDirectory'].'/'.$validated['id']);
        } else {
            $disk->delete($validated['workingDirectory'].'/'.$validated['id']);
        }

        return new JsonResponse([
            'success' => true,
        ]);
    }

    public function downloadUrl(Request $request): JsonResponse
    {
        $validated = $request->validate(static::$downloadRules);
        abort_unless($this->fileExists($validated['path']), 404);

        return new JsonResponse([
            'url' => URL::temporarySignedRoute(
                'file-explorer.download',
                now()->addMinutes(5),
                ['path' => $validated['path']],
                absolute: false,
            ),
        ]);
    }

    public function download(Request $request): StreamedResponse
    {
        $validated = $request->validate(static::$downloadRules);
        abort_unless($this->fileExists($validated['path']), 404);

        return $this->disk()->download($validated['path']);
    }

    public function upload(Request $request): JsonResponse
    {
        $validated = $request->validate(static::$uploadRules);
        $file = $request->file('file');
        $dir = $validated['workingDirectory'] ?? '';
        abort_if($dir !== '' && ! $this->directoryExists($dir), 404);

        $name = basename($file->getClientOriginalName());
        if (in_array($name, ['', '.', '..'], true)) {
            throw ValidationException::withMessages(['file' => 'Invalid file name.']);
        }

        $savedName = $this->availableName($dir, $name);
        $this->disk()->putFileAs($dir, $file, $savedName);

        return new JsonResponse(['id' => $savedName, 'type' => 'file'], 201);
    }

    private function availableName(string $dir, string $name): string
    {
        $prefix = $dir !== '' ? $dir.'/' : '';
        if (! $this->disk()->exists($prefix.$name)) {
            return $name;
        }

        $dot = strrpos($name, '.');
        if ($dot === false || $dot === 0) {
            $stem = $name;
            $ext = '';
        } else {
            $stem = substr($name, 0, $dot);
            $ext = substr($name, $dot);
        }

        for ($i = 1; ; $i++) {
            $candidate = "$stem ($i)$ext";
            if (! $this->disk()->exists($prefix.$candidate)) {
                return $candidate;
            }
        }
    }

    private function directoryExists(string $path): bool
    {
        try {
            return $this->disk()->directoryExists($path);
        } catch (PathTraversalDetected) {
            return false;
        }
    }

    private function fileExists(string $path): bool
    {
        try {
            return $this->disk()->fileExists($path);
        } catch (PathTraversalDetected) {
            return false;
        }
    }

    private function disk(): Filesystem
    {
        return Storage::disk('media');
    }
}
