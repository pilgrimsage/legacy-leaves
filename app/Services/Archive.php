<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class Archive
{
    private const TABLES = ['users', 'family_trees', 'people', 'relationships', 'memories', 'keepsakes', 'audit_events', 'purchases', 'account_alerts', 'tree_invitations', 'tree_changes'];

    private function root(string $name): string
    {
        if (! preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $name)) {
            throw new RuntimeException('Invalid archive name.');
        }

        return storage_path('backups/'.$name);
    }

    private function write(string $path, string $data): void
    {
        if (file_put_contents($path, $data, LOCK_EX) !== strlen($data)) {
            throw new RuntimeException('Archive write failed.');
        }
    }

    private function paths(): iterable
    {
        foreach (['people' => 'photo', 'keepsakes' => 'path'] as $table => $column) {
            foreach (DB::table($table)->whereNotNull($column)->lazyById() as $row) {
                $path = $row->$column;
                if (! preg_match('#^(portraits|history)/[a-zA-Z0-9_-]+\.[a-zA-Z0-9]+$#D', $path)) {
                    throw new RuntimeException('Unexpected media path.');
                }
                yield $path;
            }
        }
    }

    public function backup(string $name): void
    {
        $root = $this->root($name);
        if (file_exists($root) || ! mkdir($root, 0700, true)) {
            throw new RuntimeException('Choose a new archive name.');
        }
        $manifest = ['snapshot' => bin2hex(random_bytes(16)), 'version' => 3, 'counts' => [], 'media' => 0];
        DB::transaction(function () use ($root, &$manifest) {
            foreach (self::TABLES as $table) {
                $count = 0;
                DB::table($table)->chunkById(50, function ($rows) use (&$count, $table, $root, $manifest) {
                    if ($table === 'users') {
                        foreach ($rows as $row) {
                            $row->remember_token = null;
                        }
                    }
                    $payload = ['snapshot' => $manifest['snapshot'], 'table' => $table, 'index' => $count, 'rows' => $rows->all()];
                    $this->write("$root/$table-$count", Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)));
                    $count++;
                });
                $manifest['counts'][$table] = $count;
            }
            foreach ($this->paths() as $path) {
                $data = Storage::disk('local')->get($path);
                if ($data === null) {
                    throw new RuntimeException('Referenced media is missing.');
                }
                $this->write("$root/media-".$manifest['media'], Crypt::encryptString($manifest['snapshot']."\n".$path."\n".$data));
                $manifest['media']++;
            }
        });
        $this->write("$root/manifest", Crypt::encryptString(json_encode($manifest, JSON_THROW_ON_ERROR)));
    }

    public function restore(string $name): void
    {
        $root = $this->root($name);
        if (! is_file("$root/manifest")) {
            throw new RuntimeException('Incomplete or missing archive.');
        }
        $manifest = json_decode(Crypt::decryptString(file_get_contents("$root/manifest")), true, 512, JSON_THROW_ON_ERROR);
        if ($manifest['version'] !== 3 || array_keys($manifest['counts']) !== self::TABLES) {
            throw new RuntimeException('Unsupported archive.');
        }
        $disk = Storage::disk('local');
        $written = [];
        try {
            DB::transaction(function () use ($root, $manifest, $disk, &$written) {
                foreach ([...self::TABLES, 'sessions', 'password_reset_tokens', 'jobs'] as $table) {
                    if (DB::table($table)->exists()) {
                        throw new RuntimeException('Restore requires a fresh migrated database.');
                    }
                }
                foreach (['history', 'portraits'] as $folder) {
                    if ($disk->allFiles($folder)) {
                        throw new RuntimeException('Restore requires empty media folders.');
                    }
                }
                foreach ($manifest['counts'] as $table => $count) {
                    for ($i = 0; $i < $count; $i++) {
                        $chunk = json_decode(Crypt::decryptString(file_get_contents("$root/$table-$i")), true, 512, JSON_THROW_ON_ERROR);
                        if ($chunk['snapshot'] !== $manifest['snapshot'] || $chunk['table'] !== $table || $chunk['index'] !== $i) {
                            throw new RuntimeException('Invalid archive chunk.');
                        }
                        DB::table($table)->insert($chunk['rows']);
                    }
                }
                $i = 0;
                foreach ($this->paths() as $path) {
                    [$snapshot,$actual,$bytes] = explode("\n", Crypt::decryptString(file_get_contents("$root/media-$i")), 3);
                    if ($snapshot !== $manifest['snapshot'] || $actual !== $path || $disk->exists($path)) {
                        throw new RuntimeException('Media mismatch.');
                    }
                    $written[] = $path;
                    if (! $disk->put($path, $bytes)) {
                        throw new RuntimeException('Media restore failed.');
                    }
                    $i++;
                }
                if ($i !== $manifest['media']) {
                    throw new RuntimeException('Media count mismatch.');
                }
            });
        } catch (Throwable $e) {
            if ($written) {
                $disk->delete($written);
            }
            throw $e;
        }
    }
}
