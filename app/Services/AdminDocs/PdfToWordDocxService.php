<?php

namespace App\Services\AdminDocs;

use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Style\ListItem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PdfToWordDocxService
{
    /**
     * Generate a Thai-formatted .docx file from extracted OCR text/Markdown and return download response.
     *
     * @param  array{
     *   filename?: string,
     *   font_family?: string,
     *   font_size?: int,
     *   margin_preset?: string,
     *   include_page_numbers?: bool,
     *   preserve_page_breaks?: bool
     * }  $options
     */
    public function download(string $content, array $options = []): BinaryFileResponse
    {
        $fontFamily = in_array($options['font_family'] ?? '', ['TH Sarabun New', 'TH SarabunPSK'], true)
            ? (string) $options['font_family']
            : 'TH Sarabun New';
        $fontSize = in_array((int) ($options['font_size'] ?? 16), [14, 16, 18], true)
            ? (int) $options['font_size']
            : 16;
        $marginPreset = ($options['margin_preset'] ?? 'official') === 'normal' ? 'normal' : 'official';
        $includePageNumbers = array_key_exists('include_page_numbers', $options)
            ? (bool) $options['include_page_numbers']
            : true;
        $preservePageBreaks = array_key_exists('preserve_page_breaks', $options)
            ? (bool) $options['preserve_page_breaks']
            : true;

        $phpWord = new PhpWord();
        $phpWord->setDefaultFontName($fontFamily);
        $phpWord->setDefaultFontSize($fontSize);
        $phpWord->setDefaultParagraphStyle([
            'spaceAfter' => 60,
            'spaceBefore' => 0,
            'lineHeight' => 1.15,
        ]);

        $margins = $marginPreset === 'official'
            ? ['top' => 2.5, 'bottom' => 2.0, 'left' => 3.0, 'right' => 2.0]
            : ['top' => 2.54, 'bottom' => 2.54, 'left' => 2.54, 'right' => 2.54];

        $section = $phpWord->addSection([
            'orientation' => 'portrait',
            'pageSizeW' => Converter::cmToTwip(21.0),
            'pageSizeH' => Converter::cmToTwip(29.7),
            'marginTop' => Converter::cmToTwip($margins['top']),
            'marginBottom' => Converter::cmToTwip($margins['bottom']),
            'marginLeft' => Converter::cmToTwip($margins['left']),
            'marginRight' => Converter::cmToTwip($margins['right']),
            'footerHeight' => Converter::cmToTwip(1.2),
        ]);

        if ($includePageNumbers) {
            $footer = $section->addFooter();
            $footer->addPreserveText(
                'หน้า {PAGE} / {NUMPAGES}',
                ['name' => $fontFamily, 'size' => max(12, $fontSize - 2), 'color' => '475569'],
                ['alignment' => Jc::CENTER]
            );
        }

        $this->renderMarkdownContent($section, $content, $fontFamily, $fontSize, $preservePageBreaks);

        $directory = storage_path('app/temp');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $tempFile = $directory . DIRECTORY_SEPARATOR . uniqid('pdf2word_', true) . '.docx';
        IOFactory::createWriter($phpWord, 'Word2007')->save($tempFile);

        $downloadName = $this->sanitizeFilename((string) ($options['filename'] ?? ''));

        return response()->download($tempFile, $downloadName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }

    private function renderMarkdownContent(
        Section $section,
        string $content,
        string $fontFamily,
        int $fontSize,
        bool $preservePageBreaks
    ): void {
        $lines = preg_split("/\r\n|\r|\n/", $content) ?: [];
        $count = count($lines);
        $i = 0;

        while ($i < $count) {
            $rawLine = $lines[$i];
            $trimmed = trim($rawLine);

            if ($trimmed === '') {
                $i++;
                continue;
            }

            // Page break separator
            if ($trimmed === '---' || $trimmed === '***' || $trimmed === '===') {
                if ($preservePageBreaks) {
                    $section->addPageBreak();
                }
                $i++;
                continue;
            }

            // Markdown table block
            if ($this->isTableLine($trimmed)) {
                $tableLines = [];
                while ($i < $count && $this->isTableLine(trim($lines[$i]))) {
                    $tableLines[] = trim($lines[$i]);
                    $i++;
                }
                $this->addMarkdownTable($section, $tableLines, $fontFamily, $fontSize);
                continue;
            }

            // Extract optional layout alignment/indent tags: [center]...[/center], [right]...[/right], [indent]...[/indent]
            $paragraphStyle = ['spaceAfter' => 60, 'lineHeight' => 1.15];
            $lineBody = $trimmed;

            if (preg_match('/^\[center\](.*)\[\/center\]$/s', $lineBody, $tagMatch)) {
                $paragraphStyle['alignment'] = Jc::CENTER;
                $lineBody = trim($tagMatch[1]);
            } elseif (preg_match('/^\[right\](.*)\[\/right\]$/s', $lineBody, $tagMatch)) {
                $paragraphStyle['alignment'] = Jc::RIGHT;
                $lineBody = trim($tagMatch[1]);
            } elseif (preg_match('/^\[indent\](.*)\[\/indent\]$/s', $lineBody, $tagMatch)) {
                $paragraphStyle['indentation'] = ['firstLine' => Converter::cmToTwip(1.5)];
                $lineBody = trim($tagMatch[1]);
            }

            // Headings
            if (preg_match('/^(#{1,3})\s+(.+)$/', $lineBody, $m)) {
                $level = strlen($m[1]);
                $headingSize = match ($level) {
                    1 => $fontSize + 4,
                    2 => $fontSize + 2,
                    default => $fontSize + 1,
                };
                $headingStyle = ['spaceBefore' => 120, 'spaceAfter' => 80];
                if (isset($paragraphStyle['alignment'])) {
                    $headingStyle['alignment'] = $paragraphStyle['alignment'];
                }
                $section->addText(
                    $this->stripInlineMarkdown($m[2]),
                    ['name' => $fontFamily, 'size' => $headingSize, 'bold' => true],
                    $headingStyle
                );
                $i++;
                continue;
            }

            // Unordered list
            if (preg_match('/^[-*•]\s+(.+)$/', $lineBody, $m)) {
                $listRun = $section->addListItemRun(0, ListItem::TYPE_BULLET_FILLED);
                $this->appendFormattedRuns($listRun, $m[1], $fontFamily, $fontSize);
                $i++;
                continue;
            }

            // Ordered list
            if (preg_match('/^\d+[.)]\s+(.+)$/', $lineBody, $m)) {
                $listRun = $section->addListItemRun(0, ListItem::TYPE_NUMBER);
                $this->appendFormattedRuns($listRun, $m[1], $fontFamily, $fontSize);
                $i++;
                continue;
            }

            // Normal paragraph with inline **bold** and alignment/indent support
            $textRun = $section->addTextRun($paragraphStyle);
            $this->appendFormattedRuns($textRun, $lineBody, $fontFamily, $fontSize);
            $i++;
        }
    }

    private function isTableLine(string $line): bool
    {
        return str_starts_with($line, '|') && str_ends_with($line, '|') && strlen($line) > 2;
    }

    /**
     * @param  list<string>  $tableLines
     */
    private function addMarkdownTable(Section $section, array $tableLines, string $fontFamily, int $fontSize): void
    {
        $rows = [];
        foreach ($tableLines as $line) {
            // Skip separator rows like | --- | :---: |
            if (preg_match('/^\|[\s:\-\|]+\|$/', $line)) {
                continue;
            }
            $cells = array_map('trim', explode('|', trim($line, '|')));
            if (count($cells) > 0) {
                $rows[] = $cells;
            }
        }

        if (count($rows) === 0) {
            return;
        }

        $colCount = max(array_map('count', $rows));
        $tableWidthTwips = Converter::cmToTwip(16.0);
        $colWidth = (int) floor($tableWidthTwips / max(1, $colCount));

        $table = $section->addTable([
            'borderSize' => 6,
            'borderColor' => '94A3B8',
            'cellMargin' => 80,
            'alignment' => Jc::CENTER,
        ]);

        foreach ($rows as $rowIdx => $cells) {
            $table->addRow();
            $isHeader = $rowIdx === 0 && count($rows) > 1;

            for ($c = 0; $c < $colCount; $c++) {
                $cellStyle = $isHeader ? ['bgColor' => 'F1F5F9'] : [];
                $cell = $table->addCell($colWidth, $cellStyle);
                $cellText = $this->stripInlineMarkdown($cells[$c] ?? '');
                $cell->addText(
                    $cellText,
                    [
                        'name' => $fontFamily,
                        'size' => max(12, $fontSize - 1),
                        'bold' => $isHeader,
                    ],
                    ['spaceAfter' => 0, 'lineHeight' => 1.1]
                );
            }
        }

        $section->addTextBreak(1);
    }

    /**
     * @param  \PhpOffice\PhpWord\Element\TextRun|\PhpOffice\PhpWord\Element\ListItemRun  $run
     */
    private function appendFormattedRuns(object $run, string $text, string $fontFamily, int $fontSize): void
    {
        $parts = preg_split('/(\*\*[^*]+\*\*)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [$text];

        foreach ($parts as $part) {
            if (str_starts_with($part, '**') && str_ends_with($part, '**') && strlen($part) > 4) {
                $run->addText(
                    substr($part, 2, -2),
                    ['name' => $fontFamily, 'size' => $fontSize, 'bold' => true]
                );
            } else {
                $run->addText(
                    $part,
                    ['name' => $fontFamily, 'size' => $fontSize]
                );
            }
        }
    }

    private function stripInlineMarkdown(string $text): string
    {
        return str_replace(['**', '__', '`'], '', trim($text));
    }

    private function sanitizeFilename(string $filename): string
    {
        $base = trim(pathinfo($filename, PATHINFO_FILENAME));
        $base = preg_replace('/[\\\\\/:*?"<>|]+/', '_', $base) ?? '';
        $base = trim($base, " \t\n\r\0\x0B.");

        if ($base === '') {
            $base = 'PDF_to_Word_' . date('Ymd_His');
        }

        return $base . '.docx';
    }
}
