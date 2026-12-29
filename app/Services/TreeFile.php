<?php

namespace App\Services;

use App\Models\FamilyTree;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use ZipArchive;

class TreeFile
{
    public const LIMIT = 300;

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['transfer' => $message]);
    }

    public static function fromTree(FamilyTree $tree): array
    {
        return self::validate($tree->people()->orderBy('id')->get()->map(fn ($p) => ['key' => 'I'.$p->id, 'name' => $p->name, 'birth_year' => $p->birth_year])->all(),
            $tree->links()->get()->map(fn ($l) => [$l->kind, 'I'.$l->source, 'I'.$l->target])->all());
    }

    public static function read(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $extension = strtolower($file->getClientOriginalExtension());
        if (in_array($extension, ['ged', 'gedcom'])) {
            return self::gedcom(file_get_contents($path));
        }
        if ($extension === 'csv') {
            $fp = fopen($path, 'rb');
            $rows = [];
            while (($row = fgetcsv($fp, null, ',', '"', '')) !== false) {
                if (count($rows) > self::LIMIT) {
                    self::fail('Split this file into smaller batches.');
                }
                $rows[] = $row;
            }
            fclose($fp);
        } elseif ($extension === 'xlsx') {
            $rows = self::spreadsheet($path);
        } else {
            self::fail('Choose a .ged, .csv or .xlsx file.');
        }
        $header = array_map(fn ($v) => strtolower(trim((string) $v)), array_shift($rows) ?? []);
        if ($header) {
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
        }
        if (! in_array('name', $header, true) || array_diff($header, ['name', 'id', 'birth_year', 'parent_ids', 'spouse_ids']) || count($header) !== count(array_unique($header))) {
            self::fail('Use the template headers. Name is required.');
        }
        $people = $links = [];
        foreach ($rows as $i => $row) {
            if (! array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                continue;
            }
            if (count($row) > count($header)) {
                self::fail('Too many columns on row '.($i + 2));
            }
            $values = array_combine($header, array_map(fn ($v) => trim((string) $v), array_pad($row, count($header), '')));
            $key = $values['id'] ?? (string) ($i + 1);
            $people[] = ['key' => $key, 'name' => $values['name'], 'birth_year' => $values['birth_year'] ?? null];
            foreach (['parent_ids' => 'parent', 'spouse_ids' => 'spouse'] as $column => $kind) {
                foreach (preg_split('/\s*;\s*/', $values[$column] ?? '', -1, PREG_SPLIT_NO_EMPTY) as $id) {
                    $links[] = [$kind, $id, $key];
                }
            }
        }

        return self::validate($people, $links);
    }

    private static function spreadsheet(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            self::fail('Invalid Excel workbook.');
        }
        $size = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $size += $zip->statIndex($i)['size'];
        }
        $zip->close();
        if ($size > 12000000) {
            self::fail('The uncompressed workbook exceeds 12 MB.');
        }
        try {
            $reader = new Xlsx;
            $info = $reader->listWorksheetInfo($path);
            if (count($info) !== 1 || $info[0]['totalRows'] > self::LIMIT + 1 || $info[0]['totalColumns'] > 5) {
                self::fail('Use one sheet with up to 300 rows and five columns.');
            }
            $book = $reader->setReadDataOnly(true)->load($path);
            $rows = $book->getSheet(0)->toArray(null, false, false, false);
            $book->disconnectWorksheets();
            foreach ($rows as $row) {
                foreach ($row as $value) {
                    if (is_string($value) && str_starts_with($value, '=')) {
                        self::fail('Replace formulas with their values first.');
                    }
                }
            }

            return $rows;
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable) {
            self::fail('Unable to read this workbook.');
        }
    }

    private static function gedcom(string $data): array
    {
        $people = $families = $links = [];
        $person = $family = null;
        $birth = false;
        foreach (preg_split('/\R/', str_replace("\xEF\xBB\xBF", '', $data)) as $line) {
            if (str_starts_with($line, '0 ')) {
                $person = $family = null;
                $birth = false;
                if (preg_match('/^0 @([^@]+)@ (INDI|FAM)\s*$/', $line, $m)) {
                    if ($m[2] === 'INDI') {
                        $person = count($people);
                        $people[] = ['key' => $m[1], 'name' => '', 'birth_year' => null];
                    } else {
                        $family = count($families);
                        $families[] = ['parents' => [], 'children' => []];
                    }
                }
            } elseif ($person !== null) {
                if (str_starts_with($line, '1 ')) {
                    $birth = trim($line) === '1 BIRT';
                }
                if (str_starts_with($line, '1 NAME ') && $people[$person]['name'] === '') {
                    $people[$person]['name'] = str_replace(['/', '@@'], ['', '@'], substr($line, 7));
                }
                if ($birth && preg_match('/^2 DATE (?:\d{1,2} [A-Z]{3} )?(\d{1,4})\s*$/', $line, $m)) {
                    $people[$person]['birth_year'] = $m[1];
                }
            } elseif ($family !== null && preg_match('/^1 (HUSB|WIFE|CHIL) @([^@]+)@\s*$/', $line, $m)) {
                $families[$family][$m[1] === 'CHIL' ? 'children' : 'parents'][] = $m[2];
            }
        }
        foreach ($families as $f) {
            if (count($f['parents']) > 2) {
                self::fail('Invalid family record.');
            }
            if (count($f['parents']) === 2) {
                $links[] = ['spouse', ...$f['parents']];
            }
            foreach ($f['parents'] as $p) {
                foreach ($f['children'] as $child) {
                    $links[] = ['parent', $p, $child];
                }
            }
        }

        return self::validate($people, $links);
    }

    private static function validate(array $people, array $links): array
    {
        if (! $people || count($people) > self::LIMIT || count($links) > 900) {
            self::fail('Use 1–300 people and up to 900 relationships per batch.');
        }
        $known = [];
        foreach ($people as &$p) {
            $key = $p['key'];
            if (! preg_match('/^[A-Za-z0-9_.:-]{1,64}$/D', $key) || isset($known[$key])) {
                self::fail('Each row needs a distinct, nonempty ID.');
            }
            $known[$key] = true;
            $p['name'] = trim($p['name']);
            if (! mb_check_encoding($p['name'], 'UTF-8') || ! $p['name'] || mb_strlen($p['name']) > 150 || preg_match('/[\x00-\x1F]/', $p['name'])) {
                self::fail("Check the name for ID $key.");
            }
            $year = (string) $p['birth_year'];
            if ($year !== '' && (! ctype_digit($year) || (int) $year < 1 || (int) $year > now()->year)) {
                self::fail("Invalid birth year for $key.");
            }
            $p['birth_year'] = $year === '' ? null : (int) $year;
        }
        foreach ($links as [$kind,$a,$b]) {
            if (! isset($known[$a],$known[$b]) || $a === $b) {
                self::fail('Check missing or self-referencing relationship IDs.');
            }
        }

        return compact('people', 'links');
    }

    public static function export(FamilyTree $tree): string
    {
        $families = $children = $pointers = [];
        $links = $tree->links()->orderBy('id')->get();
        foreach ($links as $link) {
            if ($link->kind === 'parent') {
                $children[$link->source][] = $link->target;
            } else {
                $families[] = [[$link->source, $link->target], []];
            }
        }
        foreach ($families as $i => [[$a,$b]]) {
            $shared = array_intersect($children[$a] ?? [], $children[$b] ?? []);
            $families[$i][1] = $shared;
            foreach ([$a, $b] as $id) {
                $children[$id] = array_diff($children[$id] ?? [], $shared);
            }
        }
        foreach ($children as $id => $kids) {
            if ($kids) {
                $families[] = [[$id], $kids];
            }
        }
        $records = [];
        foreach ($families as $i => [$parents,$kids]) {
            $records[] = "0 @F$i@ FAM";
            foreach ($parents as $j => $id) {
                $records[] = '1 '.($j ? 'WIFE' : 'HUSB')." @I$id@";
                $pointers[$id][] = "1 FAMS @F$i@";
            }
            foreach ($kids as $id) {
                $records[] = "1 CHIL @I$id@";
                $pointers[$id][] = "1 FAMC @F$i@";
            }
        }
        $out = ['0 HEAD', '1 GEDC', '2 VERS 7.0'];
        foreach ($tree->people()->orderBy('id')->get() as $p) {
            $out[] = "0 @I{$p->id}@ INDI";
            $out[] = '1 NAME '.str_replace(["\r", "\n", '/', '@'], [' ', ' ', ' ', '@@'], $p->name);
            if ($p->birth_year) {
                $out[] = '1 BIRT';
                $out[] = '2 DATE '.$p->birth_year;
            }
            array_push($out,...($pointers[$p->id] ?? []));
        }

        return implode("\r\n",[...$out, ...$records, '0 TRLR', '']);
    }
}
