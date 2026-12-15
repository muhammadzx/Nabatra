<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\HeaderUtils;

class DatabaseUploads
{
    private const CHUNK_SIZE = 262144;

    public static function metadata(?string $path): ?array
    {
        if (! $path) {
            return null;
        }

        $file = DB::table('uploaded_files')->where('path', $path)->first(['mime_type', 'contents']);
        if (! $file) {
            return null;
        }

        $bytes = strlen($file->contents) + (int) DB::table('uploaded_file_chunks')
            ->where('path', $path)->selectRaw('COALESCE(SUM(OCTET_LENGTH(contents)), 0) as bytes')->value('bytes');

        return ['mime_type' => $file->mime_type, 'bytes' => $bytes];
    }

    public static function store(UploadedFile $file, string $directory): string
    {
        $path = $file->hashName($directory);

        self::write($path, $file->getMimeType() ?? 'application/octet-stream', $file->getContent());

        return $path;
    }

    public static function write(string $path, string $mimeType, string $contents): void
    {
        DB::transaction(function () use ($path, $mimeType, $contents) {
            $chunks = str_split($contents, self::CHUNK_SIZE);
            DB::table('uploaded_files')->insert([
                'path' => $path,
                'mime_type' => $mimeType,
                'contents' => $chunks[0] ?? '',
            ]);

            // Keep each insert below MySQL's packet limit, including binary escaping.
            foreach (array_slice($chunks, 1) as $position => $chunk) {
                DB::table('uploaded_file_chunks')->insert([
                    'path' => $path, 'position' => $position, 'contents' => $chunk,
                ]);
            }
        });
    }

    public static function delete(string|array $paths): void
    {
        DB::table('uploaded_files')->whereIn('path', (array) $paths)->delete();
    }

    public static function response(string $path, bool $download = false, bool $allowPdfInline = false)
    {
        $file = DB::table('uploaded_files')->where('path', $path)->first();
        abort_unless($file, 404);

        $headers = ['X-Content-Type-Options' => 'nosniff'];
        if ($download) {
            $headers['Content-Type'] = $file->mime_type;
            $headers['Content-Disposition'] = HeaderUtils::makeDisposition('attachment', basename($path));
            $headers['Cache-Control'] = 'private, no-store';
        } else {
            $allowed = ['image/jpeg', 'image/png', 'image/webp'];
            if ($allowPdfInline) {
                $allowed[] = 'application/pdf';
            }
            abort_unless(in_array($file->mime_type, $allowed, true), 404);
            $headers['Content-Type'] = $file->mime_type;
            $headers['Content-Disposition'] = HeaderUtils::makeDisposition('inline', basename($path));
            $headers['Cache-Control'] = 'private, no-store';
        }

        $chunks = DB::table('uploaded_file_chunks')->where('path', $path)->orderBy('position')->pluck('contents');

        return response($file->contents.$chunks->implode(''), 200, $headers);
    }
}
