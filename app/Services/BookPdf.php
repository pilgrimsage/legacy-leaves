<?php

namespace App\Services;

use App\Models\FamilyTree;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class BookPdf
{
    private function photo(string $path): string
    {
        $disk = Storage::disk('local');
        $message = ['photo' => 'A selected photo is missing, too large or unreadable. Check the gallery before exporting.'];
        if (! $disk->exists($path)) {
            throw ValidationException::withMessages($message);
        }
        $bytes = $disk->get($path);
        $size = @getimagesizefromstring($bytes);
        if (! $size || $size[0] * $size[1] > 25000000) {
            throw ValidationException::withMessages($message);
        }
        $source = @imagecreatefromstring($bytes);
        if (! $source) {
            throw ValidationException::withMessages($message);
        }
        $ratio = min(1, 1100 / max($size[0], $size[1]));
        $w = max(1, (int) ($size[0] * $ratio));
        $h = max(1, (int) ($size[1] * $ratio));
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagecopyresampled($image, $source, 0, 0, 0, 0, $w, $h, $size[0], $size[1]);
        ob_start();
        imagejpeg($image, null, 85);

        return 'data:image/jpeg;base64,'.base64_encode(ob_get_clean());
    }

    public function render(FamilyTree $family, array $book): string
    {
        [$accent,$font] = match ($book['theme']) {
            'heritage' => ['#8b4627', 'DejaVu Serif'],
            'midnight' => ['#273856', 'DejaVu Sans'],
            default => ['#215641', 'DejaVu Serif'],
        };
        $people = $family->people->keyBy('id');
        $entries = $family->memories->keyBy('id');
        $photos = [];
        $diagrams = [];
        $selected = array_flip(array_column(array_filter($book['blocks'], fn ($b) => $b['type'] === 'entry'), 'id'));
        foreach ($entries as $entry) {
            foreach ($entry->files as $file) {
                if ($file->is_image && ($file->id === $book['cover'] || isset($selected[$entry->id]))) {
                    $photos[$file->id] = $this->photo($file->path);
                }
            }
        }
        foreach ($family->links as $link) {
            $spouse = $link->kind === 'spouse';
            $diagrams[$link->source][$spouse ? 'Spouses' : 'Children'][] = $people[$link->target]->name;
            $diagrams[$link->target][$spouse ? 'Spouses' : 'Parents'][] = $people[$link->source]->name;
        }
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setIsFontSubsettingEnabled(true);
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->loadHtml(view('book', compact('book', 'accent', 'font', 'people', 'entries', 'photos', 'diagrams'))->render(), 'UTF-8');
        $pdf->render();
        $pdf->getCanvas()->page_text(485, 797, '{PAGE_NUM} / {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 9, [0.3, 0.32, 0.33]);

        return $pdf->output();
    }
}
