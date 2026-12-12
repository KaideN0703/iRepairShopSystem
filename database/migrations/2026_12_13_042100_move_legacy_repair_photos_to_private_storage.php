<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    /**
     * Older repair photos were saved under public folders, where anyone with the link could open them.
     * Move each photo a repair still uses into private storage so it is only served through the access check.
     */
    public function up(): void
    {
        $legacyPhotos = DB::table('repair_ticket_photos')
            ->where('file_path', 'not like', 'repair-photos/%')
            ->get(['id', 'file_path']);

        foreach ($legacyPhotos as $photo) {
            $publicCopies = $this->publicCopiesOf((string) $photo->file_path);
            if ($publicCopies === []) {
                continue;
            }

            $source = $publicCopies[0];
            $target = 'repair-photos/'.basename($source);
            $targetPath = storage_path('app/private/'.$target);
            if (is_file($targetPath) && md5_file($targetPath) !== md5_file($source)) {
                $target = 'repair-photos/legacy_'.$photo->id.'_'.basename($source);
                $targetPath = storage_path('app/private/'.$target);
            }

            File::ensureDirectoryExists(dirname($targetPath));
            if (! is_file($targetPath)) {
                File::copy($source, $targetPath);
            }

            DB::table('repair_ticket_photos')->where('id', $photo->id)->update(['file_path' => $target]);

            $privateHash = md5_file($targetPath);
            foreach ($publicCopies as $copy) {
                if (md5_file($copy) === $privateHash) {
                    File::delete($copy);
                }
            }
        }
    }

    /**
     * Photos stay in private storage; moving them back would make them public again.
     */
    public function down(): void
    {
        //
    }

    /**
     * Existing files for a legacy path such as /storage/repair-photos/abc.jpg, in the places older versions saved them.
     *
     * @return list<string>
     */
    private function publicCopiesOf(string $legacyPath): array
    {
        $relative = ltrim(str_replace('/storage/', '', $legacyPath), '/');
        $filename = basename($legacyPath);
        if ($filename === '' || str_contains($relative, '..')) {
            return [];
        }

        $candidates = array_unique([
            storage_path('app/public/'.$relative),
            storage_path('app/public/repair-photos/'.$filename),
            public_path('repair-photos/'.$filename),
            public_path($relative),
        ]);

        return array_values(array_filter($candidates, is_file(...)));
    }
};
