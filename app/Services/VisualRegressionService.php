<?php

namespace App\Services;

use App\Models\TestCaseAutomationRun;
use App\Models\TestCaseRecording;
use Illuminate\Support\Facades\Storage;

/**
 * Visual regression sederhana berbasis GD:
 * - Menyimpan screenshot baseline saat run lulus pertama kali.
 * - Membandingkan screenshot run berikutnya dengan baseline.
 * - Menghasilkan gambar diff (piksel berbeda ditandai merah) dan persentase selisih.
 */
class VisualRegressionService
{
    public function baselineBytes(TestCaseRecording $recording): ?string
    {
        if (! $recording->baseline_path) {
            return null;
        }

        $disk = Storage::disk('local');

        return $disk->exists($recording->baseline_path) ? $disk->get($recording->baseline_path) : null;
    }

    public function saveBaseline(TestCaseRecording $recording, string $content): string
    {
        $ext = $this->extensionFor($content);
        $path = 'automation/baselines/'.$recording->id.'/baseline.'.$ext;

        Storage::disk('local')->put($path, $content);

        $recording->update([
            'baseline_path' => $path,
            'baseline_hash' => hash('sha256', $content),
            'baseline_at' => now(),
        ]);

        return $path;
    }

    public function saveRunScreenshot(TestCaseAutomationRun $run, string $content): string
    {
        $path = 'automation/runs/'.$run->id.'/screenshot.'.$this->extensionFor($content);
        Storage::disk('local')->put($path, $content);

        return $path;
    }

    public function storeDiff(TestCaseAutomationRun $run, string $diffContent): string
    {
        $path = 'automation/diffs/'.$run->id.'/diff.png';
        Storage::disk('local')->put($path, $diffContent);

        return $path;
    }

    public function extensionFor(string $content): string
    {
        $info = @getimagesizefromstring($content);
        $mime = is_array($info) ? (string) ($info['mime'] ?? '') : '';

        return match ($mime) {
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => 'png',
        };
    }

    /**
     * Bandingkan dua gambar biner. Tanpa ekstensi GD, jatuh ke perbandingan hash.
     *
     * @return array{percentage: float, diff: ?string, width: int, height: int}
     */
    public function compare(string $baseline, string $current, float $threshold): array
    {
        if (! function_exists('imagecreatefromstring')) {
            $same = hash('sha256', $baseline) === hash('sha256', $current);

            return ['percentage' => $same ? 0.0 : 100.0, 'diff' => null, 'width' => 0, 'height' => 0];
        }

        $baseImage = @imagecreatefromstring($baseline);
        $newImage = @imagecreatefromstring($current);

        if (! $baseImage || ! $newImage) {
            $same = hash('sha256', $baseline) === hash('sha256', $current);

            return ['percentage' => $same ? 0.0 : 100.0, 'diff' => null, 'width' => 0, 'height' => 0];
        }

        $baseW = imagesx($baseImage);
        $baseH = imagesy($baseImage);
        $newW = imagesx($newImage);
        $newH = imagesy($newImage);
        $width = max($baseW, $newW);
        $height = max($baseH, $newH);
        $total = max(1, $width * $height);

        $diffCanvas = imagecreatetruecolor($width, $height);
        $red = imagecolorallocate($diffCanvas, 255, 0, 0);
        $background = imagecolorallocate($diffCanvas, 245, 245, 245);
        imagefill($diffCanvas, 0, 0, $background);

        $changed = 0;

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $inBase = $x < $baseW && $y < $baseH;
                $inNew = $x < $newW && $y < $newH;

                if (! $inBase || ! $inNew) {
                    $changed++;
                    imagesetpixel($diffCanvas, $x, $y, $red);

                    continue;
                }

                $baseColor = imagecolorat($baseImage, $x, $y);
                $newColor = imagecolorat($newImage, $x, $y);

                $dr = abs((($baseColor >> 16) & 0xFF) - (($newColor >> 16) & 0xFF));
                $dg = abs((($baseColor >> 8) & 0xFF) - (($newColor >> 8) & 0xFF));
                $db = abs(($baseColor & 0xFF) - ($newColor & 0xFF));

                if (($dr + $dg + $db) > 30) {
                    $changed++;
                    imagesetpixel($diffCanvas, $x, $y, $red);
                }
            }
        }

        ob_start();
        imagepng($diffCanvas);
        $diffContent = (string) ob_get_clean();

        imagedestroy($diffCanvas);
        imagedestroy($baseImage);
        imagedestroy($newImage);

        return [
            'percentage' => round($changed / $total * 100, 2),
            'diff' => $diffContent,
            'width' => $width,
            'height' => $height,
        ];
    }
}
