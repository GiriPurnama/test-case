<?php

namespace App\Exports;

use App\Models\TestCase;
use App\Models\TestCaseEvidence;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpPresentation\DocumentLayout;
use PhpOffice\PhpPresentation\IOFactory;
use PhpOffice\PhpPresentation\PhpPresentation;
use PhpOffice\PhpPresentation\Shape\AutoShape;
use PhpOffice\PhpPresentation\Shape\RichText;
use PhpOffice\PhpPresentation\Slide;
use PhpOffice\PhpPresentation\Style\Alignment;
use PhpOffice\PhpPresentation\Style\Color;
use PhpOffice\PhpPresentation\Style\Fill;

class ManualGuidePptx
{
    // Koordinat slide memakai piksel; PHPPresentation mengonversinya ke EMU.
    private const WIDTH = 1280;

    private const HEIGHT = 720;

    private const MARGIN = 48;

    private const HEADER = 106;

    private const BLUE = '1E3A5F';

    private const BLUE_LIGHT = 'DBE7F5';

    private const TEXT = '1F2937';

    private const MUTED = '64748B';

    private PhpPresentation $presentation;

    private int $slideNumber = 0;

    /**
     * @param  Collection<int, TestCase>  $cases
     * @param  array<string, string>  $meta
     * @param  array<int, array<string, mixed>>  $findingSummary
     */
    public function save(Collection $cases, array $meta, string $path, array $aiSteps = [], array $findingSummary = [], array $options = []): void
    {
        $options = $options + ['include_findings' => true, 'include_notes' => true];

        $this->presentation = new PhpPresentation;
        $this->presentation->removeSlideByIndex(0);
        $this->presentation->getLayout()
            ->setCX(self::WIDTH, DocumentLayout::UNIT_PIXEL)
            ->setCY(self::HEIGHT, DocumentLayout::UNIT_PIXEL);

        $this->presentation->getDocumentProperties()
            ->setTitle($meta['title'])
            ->setSubject($meta['subtitle'] ?? '')
            ->setCreator('TestFlow UAT');

        $this->coverSlide($meta);
        $this->tocSlide($cases, $meta);

        if ($options['include_findings'] && $findingSummary !== []) {
            $this->findingSlide($findingSummary, $meta);
        }

        foreach ($cases->groupBy(fn (TestCase $case) => $case->module ?: 'Tanpa Modul') as $module => $moduleCases) {
            $this->moduleSlide((string) $module, $moduleCases->count());

            foreach ($moduleCases as $case) {
                $images = $case->evidences->filter(fn (TestCaseEvidence $evidence) => $evidence->isImage())->values();

                foreach ($images as $index => $image) {
                    $this->stepSlide($case, $image, $index + 1, $images->count(), $meta, $aiSteps[$case->id] ?? null, $options);
                }
            }
        }

        IOFactory::createWriter($this->presentation, 'PowerPoint2007')->save($path);
    }

    /**
     * @param  array<string, string>  $meta
     */
    private function coverSlide(array $meta): void
    {
        $slide = $this->newSlide();
        $coverColor = ltrim((string) ($meta['cover_color'] ?? '#1E3A5F'), '#');

        $this->rectangle($slide, 0, 0, self::WIDTH, self::HEIGHT, $coverColor);
        $this->logo($slide, $meta['logo_path'] ?? null);

        $this->text($slide, 'MANUAL GUIDE', 96, 150, 1090, 40, 14, self::BLUE_LIGHT, true);
        $this->text($slide, $meta['title'], 96, 196, 1090, 150, 34, 'FFFFFF', true);
        $this->text($slide, $meta['subtitle'] ?? '', 96, 352, 1090, 70, 16, self::BLUE_LIGHT);
        $this->rectangle($slide, 96, 442, 192, 4, 'F59E0B');

        $this->text(
            $slide,
            'Aplikasi: '.$meta['application'].'   |   Work Order: '.$meta['work_order'].'   |   Environment: '.$meta['environment'],
            96,
            480,
            1090,
            40,
            11,
            self::BLUE_LIGHT,
        );
        $this->text(
            $slide,
            'Disusun dari hasil UAT pada '.$meta['period_label'].' · '.$meta['generated_at'].' oleh '.$meta['generated_by'],
            96,
            520,
            1090,
            40,
            10,
            'A9C1DB',
        );

        if (! empty($meta['share_url'])) {
            $this->text($slide, 'Versi digital: '.$meta['share_url'], 96, 560, 1090, 30, 9, 'A9C1DB');
        }
    }

    /**
     * @param  Collection<int, TestCase>  $cases
     * @param  array<string, string>  $meta
     */
    private function tocSlide(Collection $cases, array $meta): void
    {
        $slide = $this->newSlide();
        $this->header($slide, 'Daftar Isi', $meta['title']);

        $y = self::HEADER + 34;

        foreach ($cases->groupBy(fn (TestCase $case) => $case->module ?: 'Tanpa Modul') as $module => $moduleCases) {
            $imageCount = $moduleCases->sum(fn (TestCase $case) => $case->evidences->filter->isImage()->count());

            $this->text($slide, (string) $module, self::MARGIN, $y, 800, 32, 13, self::BLUE, true);
            $this->text(
                $slide,
                $moduleCases->count().' test case · '.$imageCount.' langkah',
                self::WIDTH - self::MARGIN - 360,
                $y,
                360,
                32,
                11,
                self::MUTED,
                false,
                Alignment::HORIZONTAL_RIGHT,
            );

            $y += 54;

            if ($y > self::HEIGHT - 90) {
                break;
            }
        }
    }

    /**
     * Ringkasan temuan terbuka per modul supaya pembaca manual guide tahu
     * bagian mana yang masih memiliki catatan perbaikan.
     *
     * @param  array<int, array<string, mixed>>  $summary
     * @param  array<string, string>  $meta
     */
    private function findingSlide(array $summary, array $meta): void
    {
        $slide = $this->newSlide();
        $this->header($slide, 'Ringkasan Temuan', $meta['title']);

        $y = self::HEADER + 26;
        $shown = 0;

        foreach ($summary as $entry) {
            if ($y > self::HEIGHT - 80 || $shown >= 7) {
                break;
            }

            $this->rectangle($slide, self::MARGIN, $y, self::WIDTH - (self::MARGIN * 2), 54, 'F1F5F9');

            $this->text($slide, (string) $entry['module'], self::MARGIN + 14, $y + 8, 640, 24, 12, self::BLUE, true);
            $this->text(
                $slide,
                $entry['total'].' temuan · '.$entry['open'].' terbuka · '.$entry['selesai'].' selesai',
                self::WIDTH - self::MARGIN - 420,
                $y + 9,
                400,
                22,
                10,
                self::MUTED,
                false,
                Alignment::HORIZONTAL_RIGHT,
            );

            $openTitles = collect($entry['items'])
                ->where('is_open', true)
                ->pluck('title')
                ->take(2)
                ->implode(' · ');

            if ($openTitles !== '') {
                $this->text(
                    $slide,
                    $this->limitText($openTitles, 120),
                    self::MARGIN + 14,
                    $y + 30,
                    self::WIDTH - (self::MARGIN * 2) - 28,
                    18,
                    8,
                    self::TEXT,
                );
            }

            $y += 62;
            $shown++;
        }

        $this->text($slide, 'Hanya temuan pada test case yang termasuk dalam panduan ini.', self::MARGIN, self::HEIGHT - 40, 800, 20, 8, self::MUTED);
    }

    private function moduleSlide(string $module, int $caseCount): void
    {
        $slide = $this->newSlide();
        $this->rectangle($slide, 0, 0, self::WIDTH, self::HEIGHT, self::BLUE);

        $this->text($slide, 'MODUL', 96, 210, 1090, 36, 13, self::BLUE_LIGHT, true);
        $this->text($slide, $module, 96, 254, 1090, 110, 30, 'FFFFFF', true);
        $this->text($slide, $caseCount.' test case pada modul ini', 96, 380, 1090, 40, 14, self::BLUE_LIGHT);
    }

    private function stepSlide(TestCase $case, TestCaseEvidence $image, int $imageIndex, int $imageCount, array $meta, ?string $aiStepsText = null, array $options = []): void
    {
        $options = $options + ['include_notes' => true];

        $slide = $this->newSlide();
        $this->header($slide, $image->guide_caption ?: $this->caseTitle($case), ($case->module ?: 'Tanpa Modul').' · '.$case->test_id);

        $leftX = self::MARGIN;
        $leftY = self::HEADER + 26;
        $leftWidth = 500;
        $imageX = 568;
        $imageWidth = self::WIDTH - $imageX - self::MARGIN;
        $imageBoxHeight = 442;
        $maxY = self::HEIGHT - 64;

        $y = $leftY;

        $steps = trim((string) ($aiStepsText ?: ($case->procedure_test ?: $case->script_test)));
        if ($steps !== '') {
            $y = $this->textBlock($slide, $aiStepsText ? 'LANGKAH PENGGUNAAN' : 'LANGKAH PENGUJIAN', $steps, $leftX, $y, $leftWidth, $maxY);
        }

        if (trim((string) $case->expected_result) !== '') {
            $y = $this->textBlock($slide, 'HASIL YANG DIHARAPKAN', (string) $case->expected_result, $leftX, $y, $leftWidth, $maxY);
        }

        if ($options['include_notes'] && trim((string) $case->actual_result) !== '' && $y < $maxY - 50) {
            $this->textBlock($slide, 'CATATAN PENGUJIAN', (string) $case->actual_result, $leftX, $y, $leftWidth, $maxY, 9, self::MUTED);
        }

        $this->image($slide, $image, $imageX, $leftY, $imageWidth, $imageBoxHeight);

        $caption = 'Gambar '.$imageIndex.' dari '.$imageCount.' · '.($case->tester_name ?: 'Tester').
            ($case->test_date ? ' · '.$case->test_date->format('d/m/Y') : '');

        $this->text($slide, $caption, $imageX, $leftY + $imageBoxHeight + 8, $imageWidth, 30, 9, self::MUTED);

        $this->text($slide, $meta['title'], self::MARGIN, self::HEIGHT - 36, 700, 24, 8, self::MUTED);
        $this->text($slide, 'Halaman '.$this->slideNumber, self::WIDTH - self::MARGIN - 160, self::HEIGHT - 36, 160, 24, 8, self::MUTED, false, Alignment::HORIZONTAL_RIGHT);
    }

    private function header(Slide $slide, string $title, string $subtitle): void
    {
        $this->rectangle($slide, 0, 0, self::WIDTH, self::HEADER, self::BLUE);
        $this->text($slide, $title, self::MARGIN, 12, self::WIDTH - (self::MARGIN * 2), 50, 22, 'FFFFFF', true);
        $this->text($slide, $subtitle, self::MARGIN, 64, self::WIDTH - (self::MARGIN * 2), 32, 10, self::BLUE_LIGHT);
    }

    private function textBlock(Slide $slide, string $label, string $body, int $x, int $y, int $width, int $maxY, int $size = 11, string $color = self::TEXT): int
    {
        $this->text($slide, $label, $x, $y, $width, 22, 9, self::BLUE, true);
        $y += 26;

        $available = max(40, $maxY - $y);
        $lineHeight = (int) round($size * 1.65);
        $lines = max(1, (int) floor($available / $lineHeight));
        $charsPerLine = max(20, (int) floor($width / ($size * 0.64)));
        $characters = $charsPerLine * $lines;

        $body = $this->limitText($body, $characters);

        $lineCount = 0;
        foreach (explode("\n", $body) as $line) {
            $lineCount += max(1, (int) ceil(mb_strlen($line) / $charsPerLine));
        }

        $height = min($available, max(1, $lineCount) * $lineHeight);

        $this->text($slide, $body, $x, $y, $width, $height, $size, $color);

        return $y + $height + 12;
    }

    private function text(Slide $slide, string $text, int $x, int $y, int $width, int $height, int $size, string $color = self::TEXT, bool $bold = false, string $align = Alignment::HORIZONTAL_LEFT): RichText
    {
        $shape = $slide->createRichTextShape()
            ->setOffsetX($x)
            ->setOffsetY($y)
            ->setWidth($width)
            ->setHeight($height);

        $shape->getFill()->setFillType(Fill::FILL_NONE);

        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [''];

        foreach ($lines as $index => $line) {
            $paragraph = $index === 0 ? $shape->getActiveParagraph() : $shape->createParagraph();
            $paragraph->setAlignment((new Alignment)->setHorizontal($align));

            $run = $paragraph->createTextRun($line);
            $run->getFont()
                ->setName('Calibri')
                ->setSize($size)
                ->setBold($bold)
                ->setColor($this->color($color));
        }

        return $shape;
    }

    private function rectangle(Slide $slide, int $x, int $y, int $width, int $height, string $color): void
    {
        $shape = $slide->createAutoShape()
            ->setType(AutoShape::TYPE_RECTANGLE)
            ->setOffsetX($x)
            ->setOffsetY($y)
            ->setWidth($width)
            ->setHeight($height);

        $shape->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->setStartColor($this->color($color));

        $shape->getBorder()->setLineWidth(0)->setColor($this->color($color));
    }

    private function logo(Slide $slide, ?string $path): void
    {
        if (! $path || ! is_file($path)) {
            return;
        }

        [$width, $height] = @getimagesize($path) ?: [1, 1];
        $boxWidth = 170;
        $boxHeight = 60;
        $scale = min($boxWidth / max(1, $width), $boxHeight / max(1, $height));

        $slide->createDrawingShape()
            ->setName('Logo')
            ->setPath($path)
            ->setOffsetX(self::WIDTH - 96 - (int) floor($width * $scale))
            ->setOffsetY(64)
            ->setWidth((int) floor($width * $scale))
            ->setHeight((int) floor($height * $scale));
    }

    private function image(Slide $slide, TestCaseEvidence $evidence, int $x, int $y, int $boxWidth, int $boxHeight): void
    {
        $path = Storage::disk('local')->path($evidence->path);

        if (! is_file($path)) {
            $this->rectangle($slide, $x, $y, $boxWidth, $boxHeight, 'F1F5F9');
            $this->text($slide, 'File gambar tidak ditemukan.', $x, $y + (int) ($boxHeight / 2), $boxWidth, 40, 11, self::MUTED);

            return;
        }

        [$width, $height] = @getimagesize($path) ?: [16, 9];

        $scale = min($boxWidth / max(1, $width), $boxHeight / max(1, $height));
        $drawWidth = (int) floor($width * $scale);
        $drawHeight = (int) floor($height * $scale);

        $drawX = $x + (int) floor(($boxWidth - $drawWidth) / 2);
        $drawY = $y + (int) floor(($boxHeight - $drawHeight) / 2);

        $slide->createDrawingShape()
            ->setName($evidence->original_name)
            ->setPath($path)
            ->setOffsetX($drawX)
            ->setOffsetY($drawY)
            ->setWidth($drawWidth)
            ->setHeight($drawHeight);
    }

    private function caseTitle(TestCase $case): string
    {
        $title = trim((string) ($case->function_name ?: $case->script_test));

        return $this->limitText($title !== '' ? $title : 'Langkah Pengujian', 110);
    }

    private function limitText(string $text, int $limit): string
    {
        $text = trim($text);

        return mb_strlen($text) > $limit ? mb_substr($text, 0, $limit - 1).'…' : $text;
    }

    private function color(string $hex): Color
    {
        return new Color(strlen($hex) === 6 ? 'FF'.$hex : $hex);
    }

    private function newSlide(): Slide
    {
        $slide = $this->presentation->createSlide();
        $this->slideNumber++;

        return $slide;
    }
}
