<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class PdfGeneratorService
{
    private const PAGE_W = 595.28;

    private const PAGE_H = 841.89;

    private const MARGIN_L = 34.0;

    private const MARGIN_R = 34.0;

    private const MARGIN_T = 32.0;

    private const MARGIN_B = 38.0;

    /**
     * Generate PDF binary content from HTML string.
     */
    public function renderHtmlToPdf(string $html): string
    {
        $browsers = $this->findBrowserBinaries();

        foreach ($browsers as $browserPath) {
            $pdf = $this->renderWithBrowser($browserPath, $html);
            if ($pdf !== null && strlen($pdf) > 1000) {
                return $pdf;
            }
        }

        // Pure-PHP Structured A4 Vector Layout PDF Generator (matches A4 Print Preview on any server without Chromium)
        return $this->renderStructuredA4Pdf($html);
    }

    /**
     * Attempt rendering via headless Chrome or Edge with isolated user-data-dir.
     */
    protected function renderWithBrowser(string $browserBinary, string $html): ?string
    {
        $tempDir = sys_get_temp_dir();
        $uniqueId = uniqid('kaafi_pdf_', true);
        $tempHtml = $tempDir.DIRECTORY_SEPARATOR.$uniqueId.'.html';
        $tempPdf = $tempDir.DIRECTORY_SEPARATOR.$uniqueId.'.pdf';
        $userDataDir = $tempDir.DIRECTORY_SEPARATOR.'k_prof_'.$uniqueId;

        @mkdir($userDataDir, 0777, true);

        try {
            file_put_contents($tempHtml, $html);

            $commonFlags = [
                '--disable-gpu',
                '--no-sandbox',
                '--disable-dev-shm-usage',
                '--disable-extensions',
                '--disable-background-networking',
                '--disable-default-apps',
                '--disable-sync',
                '--hide-scrollbars',
                '--no-first-run',
                '--no-pdf-header-footer',
                "--user-data-dir={$userDataDir}",
                "--print-to-pdf={$tempPdf}",
                $tempHtml,
            ];

            $args = array_merge([$browserBinary, '--headless=new'], $commonFlags);
            $process = new Process($args);
            $process->setTimeout(25);
            $process->run();

            if (! file_exists($tempPdf) || filesize($tempPdf) === 0) {
                $args[1] = '--headless';
                $retryProcess = new Process($args);
                $retryProcess->setTimeout(25);
                $retryProcess->run();
            }

            if (file_exists($tempPdf) && filesize($tempPdf) > 0) {
                $content = file_get_contents($tempPdf);
                if ($content !== false && strlen($content) > 0) {
                    return $content;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Headless browser PDF generation error: '.$e->getMessage());
        } finally {
            if (file_exists($tempHtml)) {
                @unlink($tempHtml);
            }
            if (file_exists($tempPdf)) {
                @unlink($tempPdf);
            }
            $this->removeDirectoryRecursively($userDataDir);
        }

        return null;
    }

    /**
     * Locate installed Chrome and Edge binaries across platforms.
     *
     * @return array<int, string>
     */
    public function findBrowserBinaries(): array
    {
        $candidates = [
            'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
            'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
            'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
            'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe',
            getenv('LOCALAPPDATA') ? getenv('LOCALAPPDATA').'\\Google\\Chrome\\Application\\chrome.exe' : null,
            getenv('LOCALAPPDATA') ? getenv('LOCALAPPDATA').'\\Microsoft\\Edge\\Application\\msedge.exe' : null,
            '/usr/bin/google-chrome',
            '/usr/bin/google-chrome-stable',
            '/usr/bin/chromium',
            '/usr/bin/chromium-browser',
            '/snap/bin/chromium',
        ];

        $valid = [];
        foreach ($candidates as $path) {
            if ($path && file_exists($path)) {
                $valid[] = $path;
            }
        }

        return $valid;
    }

    /**
     * Structured A4 Vector Layout HTML-to-PDF Engine (Pure PHP, Multi-Page, Proportional Tables, KPI Cards, Section Banners).
     * Used directly on hosting environments without Chromium or when invoked for deterministic A4 formatting.
     */
    public function renderStructuredA4Pdf(string $html): string
    {
        $brandRgb = $this->extractPrimaryColorRgb($html);

        libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);

        // Remove non-printable elements (.no-print, script, style, link)
        foreach ($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " no-print ")] | //script | //style | //link') as $node) {
            $node->parentNode?->removeChild($node);
        }

        $pages = [''];
        $cursorY = self::PAGE_H - self::MARGIN_T;
        $contentW = self::PAGE_W - self::MARGIN_L - self::MARGIN_R;

        $ctx = [
            'pages' => &$pages,
            'pageIdx' => 0,
            'y' => &$cursorY,
            'contentW' => $contentW,
            'brandRgb' => $brandRgb,
        ];

        $bodyList = $dom->getElementsByTagName('body');
        $rootNode = $bodyList->length > 0 ? $bodyList->item(0) : $dom->documentElement;
        if ($rootNode) {
            $this->renderDomContainer($rootNode, $xpath, $ctx);
        }

        return $this->compileMultiPagePdf($pages);
    }

    /**
     * Traverse structured HTML blocks and render matching vector A4 components.
     *
     * @param  array<string, mixed>  $ctx
     */
    private function renderDomContainer(DOMNode $node, DOMXPath $xpath, array &$ctx): void
    {
        foreach ($node->childNodes as $child) {
            if (! ($child instanceof DOMElement)) {
                if ($child->nodeType === XML_TEXT_NODE) {
                    $txt = $this->cleanText($child->nodeValue ?? '');
                    if ($txt !== '') {
                        $this->drawParagraphBlock($ctx, $txt, 8.5, false, [0.06, 0.09, 0.16]);
                    }
                }

                continue;
            }

            $tag = strtolower($child->tagName);
            $cls = ' '.strtolower($child->getAttribute('class')).' ';

            if (str_contains($cls, ' hospital-header ')) {
                $this->drawHospitalHeader($child, $ctx);

                continue;
            }

            if (str_contains($cls, ' meta-grid ')) {
                $this->drawMetaGrid($child, $ctx);

                continue;
            }

            if (str_contains($cls, ' modern-kpi-strip ')) {
                $this->drawKpiStrip($child, $xpath, $ctx);

                continue;
            }

            if (str_contains($cls, ' section-banner ')) {
                $this->drawSectionBanner($child, $ctx);

                continue;
            }

            if ($tag === 'table') {
                $this->drawTable($child, $xpath, $ctx);

                continue;
            }

            if (str_contains($cls, ' reminder-box ') || str_contains($cls, ' run-analysis-box ')) {
                $bg = str_contains($cls, ' reminder-box ') ? [1.0, 0.98, 0.92] : [0.97, 0.98, 0.99];
                $border = str_contains($cls, ' reminder-box ') ? [0.96, 0.62, 0.04] : [0.80, 0.84, 0.90];
                $this->drawCalloutBox($child, $bg, $border, $ctx);

                continue;
            }

            if (str_contains($cls, ' signature-block ')) {
                $this->drawSignatureBlock($child, $ctx);

                continue;
            }

            if (in_array($tag, ['h1', 'h2', 'h3', 'h4'], true)) {
                $txt = $this->cleanText($child->textContent);
                if ($txt !== '') {
                    $size = $tag === 'h1' ? 13.0 : ($tag === 'h2' ? 11.0 : 9.5);
                    $this->drawParagraphBlock($ctx, $txt, $size, true, $ctx['brandRgb'], 3.0);
                }

                continue;
            }

            if ($tag === 'hr') {
                $this->ensureSpace($ctx, 10.0);
                $this->drawLine(
                    $ctx,
                    self::MARGIN_L,
                    $ctx['y'] - 3.0,
                    self::MARGIN_L + $ctx['contentW'],
                    $ctx['y'] - 3.0,
                    0.8,
                    [0.80, 0.84, 0.90]
                );
                $ctx['y'] -= 8.0;

                continue;
            }

            // Custom standalone header div without .hospital-header class (e.g., master-print top bar)
            if ($tag === 'div' && $this->hasDirectOrChildTag($child, 'h1')) {
                $h1Nodes = $xpath->query('.//h1', $child);
                if ($h1Nodes && $h1Nodes->length > 0 && ! $this->hasDescendantClass($child, 'hospital-header')) {
                    $this->drawGenericHeaderBox($child, $ctx);

                    continue;
                }
            }

            // If this container only holds inline elements / text, render as paragraph; otherwise recurse
            if ($this->isBlockLeaf($child)) {
                $txt = $this->cleanText($child->textContent);
                if ($txt !== '') {
                    $this->drawParagraphBlock($ctx, $txt, 8.2, false, [0.06, 0.09, 0.16], 2.0);
                }
            } else {
                $this->renderDomContainer($child, $xpath, $ctx);
            }
        }
    }

    /**
     * Draw official Hospital Header banner with Form badge and Status.
     *
     * @param  array<string, mixed>  $ctx
     */
    private function drawHospitalHeader(DOMElement $el, array &$ctx): void
    {
        $leftDivs = [];
        $rightDivs = [];
        foreach ($el->childNodes as $c) {
            if ($c instanceof DOMElement) {
                if (empty($leftDivs)) {
                    $leftDivs[] = $c;
                } else {
                    $rightDivs[] = $c;
                }
            }
        }

        $title = '';
        $tagline = '';
        $h1s = $el->getElementsByTagName('h1');
        if ($h1s->length > 0) {
            $title = $this->cleanText($h1s->item(0)->textContent);
        }
        $ps = $el->getElementsByTagName('p');
        if ($ps->length > 0) {
            $tagline = $this->cleanText($ps->item(0)->textContent);
        }

        $badgeText = '';
        $statusText = '';
        if (! empty($rightDivs)) {
            $rLines = array_values(array_filter(array_map(
                fn (string $l): string => $this->cleanText($l),
                explode("\n", $rightDivs[0]->textContent)
            )));
            $badgeText = $rLines[0] ?? '';
            $statusText = implode(' | ', array_slice($rLines, 1));
        }

        $this->ensureSpace($ctx, 48.0);
        $topY = $ctx['y'];
        $xL = self::MARGIN_L;
        $xR = self::MARGIN_L + $ctx['contentW'];

        // Title & Tagline
        $this->drawText($ctx, $xL, $topY - 14.0, $title ?: 'Hospital Official Report', 14.5, true, $ctx['brandRgb']);
        if ($tagline !== '') {
            $taglineWrapped = $this->wrapText($tagline, $ctx['contentW'] * 0.62, 7.8, false);
            $ty = $topY - 26.0;
            foreach (array_slice($taglineWrapped, 0, 2) as $tl) {
                $this->drawText($ctx, $xL, $ty, $tl, 7.8, false, [0.39, 0.45, 0.55]);
                $ty -= 10.0;
            }
        }

        // Right Form Badge Box
        if ($badgeText !== '') {
            $bw = max(92.0, $this->estimateTextWidth($badgeText, 8.2, true) + 16.0);
            $bx = $xR - $bw;
            $this->drawRect($ctx, $bx, $topY - 19.0, $bw, 17.0, [0.95, 0.96, 0.98], [0.80, 0.84, 0.88], 0.7);
            $tx = $bx + ($bw - $this->estimateTextWidth($badgeText, 8.2, true)) / 2.0;
            $this->drawText($ctx, $tx, $topY - 13.5, $badgeText, 8.2, true, [0.06, 0.09, 0.16]);
        }
        if ($statusText !== '') {
            $sw = $this->estimateTextWidth($statusText, 7.5, true);
            $this->drawText($ctx, $xR - $sw, $topY - 31.0, $statusText, 7.5, true, [0.39, 0.45, 0.55]);
        }

        // Bottom brand divider rule
        $bottomY = $topY - 39.0;
        $this->drawLine($ctx, $xL, $bottomY, $xR, $bottomY, 1.8, $ctx['brandRgb']);
        $ctx['y'] = $bottomY - 8.0;
    }

    /**
     * Draw non-.hospital-header top title bar (e.g., Master QC Report).
     *
     * @param  array<string, mixed>  $ctx
     */
    private function drawGenericHeaderBox(DOMElement $el, array &$ctx): void
    {
        $txtLines = array_values(array_filter(array_map(
            fn (string $l): string => $this->cleanText($l),
            explode("\n", $el->textContent)
        )));
        if (empty($txtLines)) {
            return;
        }

        $h1s = $el->getElementsByTagName('h1');
        $title = $h1s->length > 0 ? $this->cleanText($h1s->item(0)->textContent) : $txtLines[0];
        $subLines = array_values(array_filter($txtLines, fn (string $l): bool => $l !== $title));

        $needed = 24.0 + (count($subLines) * 10.5);
        $this->ensureSpace($ctx, $needed);

        $titleWrapped = $this->wrapText($title, $ctx['contentW'], 12.0, true);
        foreach ($titleWrapped as $tl) {
            $ctx['y'] -= 13.5;
            $this->drawText($ctx, self::MARGIN_L, $ctx['y'], $tl, 12.0, true, $ctx['brandRgb']);
        }
        foreach ($subLines as $sl) {
            foreach ($this->wrapText($sl, $ctx['contentW'], 8.0, false) as $w) {
                $ctx['y'] -= 10.5;
                $this->drawText($ctx, self::MARGIN_L, $ctx['y'], $w, 8.0, false, [0.39, 0.45, 0.55]);
            }
        }
        $ctx['y'] -= 5.0;
        $this->drawLine($ctx, self::MARGIN_L, $ctx['y'], self::MARGIN_L + $ctx['contentW'], $ctx['y'], 1.5, [0.06, 0.09, 0.16]);
        $ctx['y'] -= 9.0;
    }

    /**
     * Draw light-slate 3-column Metadata Grid Card.
     *
     * @param  array<string, mixed>  $ctx
     */
    private function drawMetaGrid(DOMElement $el, array &$ctx): void
    {
        $cells = [];
        foreach ($el->childNodes as $c) {
            if ($c instanceof DOMElement) {
                $t = $this->cleanText($c->textContent);
                if ($t !== '') {
                    $cells[] = $t;
                }
            }
        }
        if (empty($cells)) {
            return;
        }

        $cols = min(3, count($cells));
        $rows = array_chunk($cells, $cols);
        $boxH = (count($rows) * 14.0) + 10.0;

        $this->ensureSpace($ctx, $boxH + 6.0);
        $topY = $ctx['y'];
        $xL = self::MARGIN_L;
        $colW = $ctx['contentW'] / $cols;

        $this->drawRect($ctx, $xL, $topY - $boxH, $ctx['contentW'], $boxH, [0.97, 0.98, 0.99], [0.88, 0.91, 0.94], 0.7);

        $ry = $topY - 14.0;
        foreach ($rows as $row) {
            foreach ($row as $i => $cellTxt) {
                $cx = $xL + 8.0 + ($i * $colW);
                $maxW = $colW - 14.0;
                $truncated = $this->truncateToWidth($cellTxt, $maxW, 7.8, false);
                $colonPos = strpos($truncated, ':');
                if ($colonPos !== false && $colonPos < 28) {
                    $label = substr($truncated, 0, $colonPos + 1);
                    $val = ltrim(substr($truncated, $colonPos + 1));
                    $this->drawText($ctx, $cx, $ry, $label, 7.8, true, [0.20, 0.25, 0.33]);
                    $lw = $this->estimateTextWidth($label.' ', 7.8, true);
                    $this->drawText($ctx, $cx + $lw, $ry, $val, 7.8, false, [0.06, 0.09, 0.16]);
                } else {
                    $this->drawText($ctx, $cx, $ry, $truncated, 7.8, false, [0.06, 0.09, 0.16]);
                }
            }
            $ry -= 14.0;
        }

        $ctx['y'] = $topY - $boxH - 8.0;
    }

    /**
     * Draw side-by-side KPI Cards (.modern-kpi-strip).
     *
     * @param  array<string, mixed>  $ctx
     */
    private function drawKpiStrip(DOMElement $el, DOMXPath $xpath, array &$ctx): void
    {
        $cardNodes = $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " modern-kpi-card ")]', $el);
        if (! $cardNodes || $cardNodes->length === 0) {
            return;
        }

        $cards = [];
        foreach ($cardNodes as $cardEl) {
            if (! ($cardEl instanceof DOMElement)) {
                continue;
            }
            $lbl = '';
            $val = '';
            $sub = '';
            foreach ($cardEl->childNodes as $part) {
                if (! ($part instanceof DOMElement)) {
                    continue;
                }
                $pCls = strtolower($part->getAttribute('class'));
                if (str_contains($pCls, 'modern-kpi-label')) {
                    $lbl = $this->cleanText($part->textContent);
                } elseif (str_contains($pCls, 'modern-kpi-value')) {
                    $val = $this->cleanText($part->textContent);
                } elseif (str_contains($pCls, 'modern-kpi-sub')) {
                    $sub = $this->cleanText($part->textContent);
                }
            }
            $cards[] = ['label' => $lbl, 'value' => $val, 'sub' => $sub];
        }

        $count = count($cards);
        if ($count === 0) {
            return;
        }

        $gap = 7.0;
        $cardW = ($ctx['contentW'] - ($gap * ($count - 1))) / $count;
        $cardH = 48.0;

        $this->ensureSpace($ctx, $cardH + 8.0);
        $topY = $ctx['y'];

        foreach ($cards as $idx => $c) {
            $cx = self::MARGIN_L + ($idx * ($cardW + $gap));
            $this->drawRect($ctx, $cx, $topY - $cardH, $cardW, $cardH, [0.97, 0.98, 0.99], [0.88, 0.91, 0.94], 0.7);
            // Colored Top Accent Line
            $this->drawLine($ctx, $cx, $topY, $cx + $cardW, $topY, 2.4, $ctx['brandRgb']);

            $lblTxt = strtoupper($this->truncateToWidth($c['label'], $cardW - 12.0, 6.6, true));
            $valTxt = $this->truncateToWidth($c['value'], $cardW - 12.0, 12.0, true);
            $subTxt = $this->truncateToWidth($c['sub'], $cardW - 12.0, 6.8, false);

            $this->drawText($ctx, $cx + 7.0, $topY - 12.0, $lblTxt, 6.6, true, [0.39, 0.45, 0.55]);
            $this->drawText($ctx, $cx + 7.0, $topY - 27.5, $valTxt, 12.0, true, [0.06, 0.09, 0.16]);
            if ($subTxt !== '') {
                $this->drawText($ctx, $cx + 7.0, $topY - 39.5, $subTxt, 6.8, false, [0.39, 0.45, 0.55]);
            }
        }

        $ctx['y'] = $topY - $cardH - 9.0;
    }

    /**
     * Draw Full-Width Brand Primary Section Banner bar (white bold uppercase text).
     *
     * @param  array<string, mixed>  $ctx
     */
    private function drawSectionBanner(DOMElement $el, array &$ctx): void
    {
        $spans = [];
        foreach ($el->childNodes as $c) {
            if ($c instanceof DOMElement) {
                $t = $this->cleanText($c->textContent);
                if ($t !== '') {
                    $spans[] = $t;
                }
            }
        }

        $leftText = strtoupper($spans[0] ?? $this->cleanText($el->textContent));
        $rightText = $spans[1] ?? '';
        if ($leftText === '') {
            return;
        }

        // Keep-with-next reserve (banner + at least ~36pt for table header)
        $this->ensureSpace($ctx, 52.0);
        $bannerH = 18.0;
        $topY = $ctx['y'];
        $xL = self::MARGIN_L;
        $xR = $xL + $ctx['contentW'];

        $this->drawRect($ctx, $xL, $topY - $bannerH, $ctx['contentW'], $bannerH, $ctx['brandRgb'], null, 0);

        $rightW = $rightText !== '' ? $this->estimateTextWidth($rightText, 7.6, false) + 12.0 : 0.0;
        $leftTrunc = $this->truncateToWidth($leftText, $ctx['contentW'] - $rightW - 14.0, 8.0, true);
        $this->drawText($ctx, $xL + 8.0, $topY - 12.0, $leftTrunc, 8.0, true, [1.0, 1.0, 1.0]);

        if ($rightText !== '') {
            $rw = $this->estimateTextWidth($rightText, 7.6, false);
            $this->drawText($ctx, $xR - $rw - 8.0, $topY - 12.0, $rightText, 7.6, false, [0.92, 0.96, 1.0]);
        }

        $ctx['y'] = $topY - $bannerH - 5.0;
    }

    /**
     * Draw an HTML Table cleanly with proportional column widths, wrapped cell text, shaded header, and auto page repeats.
     *
     * @param  array<string, mixed>  $ctx
     */
    private function drawTable(DOMElement $tableEl, DOMXPath $xpath, array &$ctx): void
    {
        $rowsMeta = [];
        $headRowCount = 0;

        $trList = $xpath->query('.//tr', $tableEl);
        if (! $trList || $trList->length === 0) {
            return;
        }

        foreach ($trList as $trEl) {
            if (! ($trEl instanceof DOMElement)) {
                continue;
            }
            // Ignore nested sub-tables if parent query hit them
            if ($trEl->parentNode && $trEl->parentNode->parentNode instanceof DOMElement && $trEl->parentNode->parentNode !== $tableEl && strtolower($trEl->parentNode->parentNode->tagName) === 'table') {
                continue;
            }

            $parentTag = $trEl->parentNode instanceof DOMElement ? strtolower($trEl->parentNode->tagName) : '';
            $trCls = strtolower($trEl->getAttribute('class'));
            $isHeader = $parentTag === 'thead';
            $isTotal = str_contains($trCls, 'total-row');

            $cells = [];
            foreach ($trEl->childNodes as $tdEl) {
                if (! ($tdEl instanceof DOMElement)) {
                    continue;
                }
                $cTag = strtolower($tdEl->tagName);
                if ($cTag !== 'th' && $cTag !== 'td') {
                    continue;
                }
                if ($cTag === 'th') {
                    $isHeader = true;
                }
                $colspan = max(1, (int) ($tdEl->getAttribute('colspan') ?: 1));
                $styleAttr = strtolower($tdEl->getAttribute('style'));
                $align = str_contains($styleAttr, 'text-align: right') || str_contains($styleAttr, 'text-align:right')
                    ? 'right'
                    : (str_contains($styleAttr, 'text-align: center') || str_contains($styleAttr, 'text-align:center') ? 'center' : 'left');

                $cells[] = [
                    'text' => $this->cleanText($tdEl->textContent),
                    'colspan' => $colspan,
                    'align' => $align,
                    'bold' => $isHeader || $isTotal || str_contains($styleAttr, 'font-weight: bold') || str_contains($styleAttr, 'font-weight: 700'),
                ];
            }

            if (empty($cells)) {
                continue;
            }
            if ($isHeader) {
                $headRowCount++;
            }

            $rowsMeta[] = [
                'is_header' => $isHeader,
                'is_total' => $isTotal,
                'cells' => $cells,
            ];
        }

        if (empty($rowsMeta)) {
            return;
        }

        // Compute total logical columns
        $numCols = 0;
        foreach ($rowsMeta as $rm) {
            $sumSpan = array_sum(array_column($rm['cells'], 'colspan'));
            if ($sumSpan > $numCols) {
                $numCols = $sumSpan;
            }
        }
        if ($numCols === 0) {
            return;
        }

        // Compute smart proportional widths per column (numeric short columns stay slim; text columns get wider space)
        $colWeights = array_fill(0, $numCols, 10.0);
        foreach ($rowsMeta as $rm) {
            $colCursor = 0;
            foreach ($rm['cells'] as $c) {
                if ($c['colspan'] === 1 && $colCursor < $numCols) {
                    $len = min(54.0, max(7.0, strlen($c['text']) * 0.95));
                    if ($c['align'] === 'right' || $c['align'] === 'center') {
                        $len = min($len, 20.0);
                    }
                    if ($len > $colWeights[$colCursor]) {
                        $colWeights[$colCursor] = $len;
                    }
                }
                $colCursor += $c['colspan'];
            }
        }

        $weightSum = max(1.0, array_sum($colWeights));
        $colWidths = [];
        foreach ($colWeights as $w) {
            $colWidths[] = ($w / $weightSum) * $ctx['contentW'];
        }

        $headerRows = array_slice($rowsMeta, 0, $headRowCount);
        $lastIdx = count($rowsMeta) - 1;

        foreach ($rowsMeta as $rIdx => $rm) {
            $fontSize = $rm['is_header'] ? 7.6 : 7.5;
            $lineH = 9.5;
            $padY = 3.5;

            // Prepare wrapped lines for every cell in this row
            $colCursor = 0;
            $maxLines = 1;
            $preparedCells = [];
            foreach ($rm['cells'] as $c) {
                $w = 0.0;
                for ($k = 0; $k < $c['colspan'] && ($colCursor + $k) < $numCols; $k++) {
                    $w += $colWidths[$colCursor + $k];
                }
                $lines = $this->wrapText($c['text'], max(16.0, $w - 8.0), $fontSize, $c['bold']);
                if (empty($lines)) {
                    $lines = [''];
                }
                if (count($lines) > $maxLines) {
                    $maxLines = count($lines);
                }
                $preparedCells[] = [
                    'col_start' => $colCursor,
                    'width' => $w,
                    'lines' => $lines,
                    'align' => $c['align'],
                    'bold' => $c['bold'],
                ];
                $colCursor += $c['colspan'];
            }

            $rowH = ($maxLines * $lineH) + ($padY * 2.0);
            $prevPage = $ctx['pageIdx'];
            $this->ensureSpace($ctx, $rowH + 2.0);

            // Repeat table header row automatically if a page break occurred inside data rows
            if ($ctx['pageIdx'] !== $prevPage && ! $rm['is_header'] && ! empty($headerRows)) {
                foreach ($headerRows as $hrm) {
                    $this->renderPreparedTableRow($ctx, $hrm, $colWidths, $numCols, false);
                }
            }

            $this->renderPreparedTableRow($ctx, $rm, $colWidths, $numCols, $rIdx === $lastIdx, $preparedCells, $rowH, $fontSize, $lineH, $padY);
        }

        $ctx['y'] -= 8.0;
    }

    /**
     * Render a single table row vector background, borders, and wrapped text lines.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $rm
     * @param  array<int, float>  $colWidths
     * @param  array<int, array<string, mixed>>|null  $preparedCells
     */
    private function renderPreparedTableRow(
        array &$ctx,
        array $rm,
        array $colWidths,
        int $numCols,
        bool $isLastRow,
        ?array $preparedCells = null,
        float $rowH = 16.0,
        float $fontSize = 7.5,
        float $lineH = 9.5,
        float $padY = 3.5
    ): void {
        if ($preparedCells === null) {
            $colCursor = 0;
            $maxLines = 1;
            $preparedCells = [];
            foreach ($rm['cells'] as $c) {
                $w = 0.0;
                for ($k = 0; $k < $c['colspan'] && ($colCursor + $k) < $numCols; $k++) {
                    $w += $colWidths[$colCursor + $k];
                }
                $lines = $this->wrapText($c['text'], max(16.0, $w - 8.0), $fontSize, $c['bold']);
                $lines = ! empty($lines) ? $lines : [''];
                if (count($lines) > $maxLines) {
                    $maxLines = count($lines);
                }
                $preparedCells[] = [
                    'col_start' => $colCursor,
                    'width' => $w,
                    'lines' => $lines,
                    'align' => $c['align'],
                    'bold' => $c['bold'],
                ];
                $colCursor += $c['colspan'];
            }
            $rowH = ($maxLines * $lineH) + ($padY * 2.0);
        }

        $topY = $ctx['y'];
        $botY = $topY - $rowH;
        $xL = self::MARGIN_L;
        $xR = $xL + $ctx['contentW'];

        // Row shading
        if ($rm['is_header']) {
            $this->drawRect($ctx, $xL, $botY, $ctx['contentW'], $rowH, [0.95, 0.96, 0.98], null, 0);
            $this->drawLine($ctx, $xL, $topY, $xR, $topY, 1.2, [0.06, 0.09, 0.16]);
            $this->drawLine($ctx, $xL, $botY, $xR, $botY, 1.1, [0.06, 0.09, 0.16]);
        } elseif ($rm['is_total']) {
            $this->drawRect($ctx, $xL, $botY, $ctx['contentW'], $rowH, [0.94, 0.96, 0.99], null, 0);
            $this->drawLine($ctx, $xL, $topY, $xR, $topY, 0.9, [0.06, 0.09, 0.16]);
            $this->drawLine($ctx, $xL, $botY, $xR, $botY, 1.2, [0.06, 0.09, 0.16]);
        } else {
            $this->drawLine($ctx, $xL, $botY, $xR, $botY, $isLastRow ? 1.1 : 0.4, $isLastRow ? [0.06, 0.09, 0.16] : [0.85, 0.88, 0.92]);
        }

        // Precompute column start X offsets
        $colX = [self::MARGIN_L];
        for ($i = 0; $i < $numCols; $i++) {
            $colX[$i + 1] = $colX[$i] + $colWidths[$i];
        }

        foreach ($preparedCells as $pc) {
            $cx = $colX[$pc['col_start']] ?? self::MARGIN_L;
            $ly = $topY - $padY - 7.5;
            foreach ($pc['lines'] as $lineTxt) {
                $tw = $this->estimateTextWidth($lineTxt, $fontSize, $pc['bold']);
                $tx = match ($pc['align']) {
                    'right' => $cx + $pc['width'] - 4.0 - $tw,
                    'center' => $cx + max(4.0, ($pc['width'] - $tw) / 2.0),
                    default => $cx + 4.0,
                };
                $color = $this->inferSemanticTextColor($lineTxt, $rm['is_header']);
                $this->drawText($ctx, $tx, $ly, $lineTxt, $fontSize, $pc['bold'], $color);
                $ly -= $lineH;
            }
        }

        $ctx['y'] = $botY;
    }

    /**
     * Draw a bordered Callout / Reminder / Analysis Card Box.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<int, float>  $bgRgb
     * @param  array<int, float>  $borderRgb
     */
    private function drawCalloutBox(DOMElement $el, array $bgRgb, array $borderRgb, array &$ctx): void
    {
        $rawLines = array_values(array_filter(array_map(
            fn (string $l): string => $this->cleanText($l),
            explode("\n", $el->textContent)
        )));
        if (empty($rawLines)) {
            return;
        }

        $wrappedAll = [];
        foreach ($rawLines as $idx => $rl) {
            foreach ($this->wrapText($rl, $ctx['contentW'] - 16.0, 8.0, $idx === 0) as $w) {
                $wrappedAll[] = ['text' => $w, 'bold' => $idx === 0];
            }
        }

        $boxH = (count($wrappedAll) * 10.5) + 12.0;
        $this->ensureSpace($ctx, $boxH + 6.0);
        $topY = $ctx['y'];
        $this->drawRect($ctx, self::MARGIN_L, $topY - $boxH, $ctx['contentW'], $boxH, $bgRgb, $borderRgb, 0.9);

        $ly = $topY - 13.0;
        foreach ($wrappedAll as $row) {
            $this->drawText($ctx, self::MARGIN_L + 8.0, $ly, $row['text'], 8.0, $row['bold'], [0.06, 0.09, 0.16]);
            $ly -= 10.5;
        }

        $ctx['y'] = $topY - $boxH - 8.0;
    }

    /**
     * Draw Signature / Verification Audit Stamp Block.
     *
     * @param  array<string, mixed>  $ctx
     */
    private function drawSignatureBlock(DOMElement $el, array &$ctx): void
    {
        $cols = [];
        foreach ($el->childNodes as $c) {
            if ($c instanceof DOMElement) {
                $lines = array_values(array_filter(array_map(
                    fn (string $l): string => $this->cleanText($l),
                    explode("\n", $c->textContent)
                )));
                if (! empty($lines)) {
                    $cols[] = $lines;
                }
            }
        }
        if (empty($cols)) {
            return;
        }

        $maxLines = max(array_map('count', $cols));
        $boxH = ($maxLines * 11.5) + 14.0;
        $this->ensureSpace($ctx, $boxH + 8.0);
        $topY = $ctx['y'];

        $this->drawLine($ctx, self::MARGIN_L, $topY, self::MARGIN_L + $ctx['contentW'], $topY, 0.8, [0.80, 0.84, 0.88]);

        $colW = $ctx['contentW'] / max(1, count($cols));
        foreach ($cols as $idx => $lines) {
            $cx = self::MARGIN_L + ($idx * $colW);
            $ly = $topY - 14.0;
            foreach ($lines as $lIdx => $lt) {
                $trunc = $this->truncateToWidth($lt, $colW - 10.0, 8.0, $lIdx === 0);
                $this->drawText($ctx, $cx, $ly, $trunc, 8.0, $lIdx === 0, $lIdx === 0 ? $ctx['brandRgb'] : [0.20, 0.25, 0.33]);
                $ly -= 11.5;
            }
        }

        $ctx['y'] = $topY - $boxH - 6.0;
    }

    /**
     * Draw a standard paragraph text block with automatic word wrapping and page breaks.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<int, float>  $rgb
     */
    private function drawParagraphBlock(array &$ctx, string $text, float $fontSize, bool $bold, array $rgb, float $bottomPad = 4.0): void
    {
        $lines = $this->wrapText($text, $ctx['contentW'], $fontSize, $bold);
        $lineH = $fontSize + 3.0;
        foreach ($lines as $line) {
            $this->ensureSpace($ctx, $lineH + 2.0);
            $ctx['y'] -= $lineH;
            $this->drawText($ctx, self::MARGIN_L, $ctx['y'] + 2.0, $line, $fontSize, $bold, $rgb);
        }
        $ctx['y'] -= $bottomPad;
    }

    /**
     * Ensure vertical space remains on current page; otherwise allocate a fresh A4 page.
     *
     * @param  array<string, mixed>  $ctx
     */
    private function ensureSpace(array &$ctx, float $neededHeight): void
    {
        if (($ctx['y'] - $neededHeight) >= self::MARGIN_B) {
            return;
        }
        $ctx['pages'][] = '';
        $ctx['pageIdx'] = count($ctx['pages']) - 1;
        $ctx['y'] = self::PAGE_H - self::MARGIN_T;
    }

    /**
     * Append a text instruction using Helvetica (F1) or Helvetica-Bold (F2).
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<int, float>  $rgb
     */
    private function drawText(array &$ctx, float $x, float $y, string $text, float $size, bool $bold, array $rgb): void
    {
        if ($text === '') {
            return;
        }
        $font = $bold ? 'F2' : 'F1';
        $safe = $this->pdfEscape($text);
        $r = sprintf('%.3f', $rgb[0]);
        $g = sprintf('%.3f', $rgb[1]);
        $b = sprintf('%.3f', $rgb[2]);
        $ctx['pages'][$ctx['pageIdx']] .= sprintf(
            "BT /%s %.2f Tf %s %s %s rg %.2f %.2f Td (%s) Tj ET\n",
            $font,
            $size,
            $r,
            $g,
            $b,
            $x,
            $y,
            $safe
        );
    }

    /**
     * Append a filled and/or stroked vector rectangle.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<int, float>|null  $fillRgb
     * @param  array<int, float>|null  $strokeRgb
     */
    private function drawRect(array &$ctx, float $x, float $y, float $w, float $h, ?array $fillRgb, ?array $strokeRgb, float $lineW = 0.5): void
    {
        $cmd = "q\n";
        if ($fillRgb !== null) {
            $cmd .= sprintf("%.3f %.3f %.3f rg\n", $fillRgb[0], $fillRgb[1], $fillRgb[2]);
        }
        if ($strokeRgb !== null) {
            $cmd .= sprintf("%.3f %.3f %.3f RG %.2f w\n", $strokeRgb[0], $strokeRgb[1], $strokeRgb[2], $lineW);
        }
        $op = ($fillRgb !== null && $strokeRgb !== null) ? 'B' : ($fillRgb !== null ? 'f' : 'S');
        $cmd .= sprintf("%.2f %.2f %.2f %.2f re %s\nQ\n", $x, $y, $w, $h, $op);
        $ctx['pages'][$ctx['pageIdx']] .= $cmd;
    }

    /**
     * Append a crisp vector line segment.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<int, float>  $rgb
     */
    private function drawLine(array &$ctx, float $x1, float $y1, float $x2, float $y2, float $width, array $rgb): void
    {
        $ctx['pages'][$ctx['pageIdx']] .= sprintf(
            "q %.3f %.3f %.3f RG %.2f w %.2f %.2f m %.2f %.2f l S Q\n",
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $width,
            $x1,
            $y1,
            $x2,
            $y2
        );
    }

    /**
     * Assemble final multi-page PDF 1.4 binary with Type1 Helvetica + Helvetica-Bold fonts and running footers.
     *
     * @param  array<int, string>  $pageStreams
     */
    private function compileMultiPagePdf(array $pageStreams): string
    {
        $totalPages = count($pageStreams);
        foreach ($pageStreams as $idx => $stream) {
            $pageNum = $idx + 1;
            $footerText = "Official Hospital Analytics A4 Document  |  Page {$pageNum} of {$totalPages}";
            $fw = $this->estimateTextWidth($footerText, 7.2, false);
            $fx = (self::PAGE_W - $fw) / 2.0;
            $line = sprintf("q 0.82 0.85 0.90 RG 0.6 w %.2f 26 m %.2f 26 l S Q\n", self::MARGIN_L, self::PAGE_W - self::MARGIN_R);
            $label = sprintf("BT /F1 7.20 Tf 0.42 0.47 0.55 rg %.2f 16.00 Td (%s) Tj ET\n", $fx, $this->pdfEscape($footerText));
            $pageStreams[$idx] = $stream.$line.$label;
        }

        // Objects: 1=Catalog, 2=Pages, 3=Helvetica, 4=Helvetica-Bold, then pairs (PageObj, ContentObj)
        $objects = [];
        $objects[1] = ''; // Placeholder populated after page IDs are known
        $objects[2] = '';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        $pageObjIds = [];
        $nextId = 5;
        foreach ($pageStreams as $stream) {
            $pageId = $nextId++;
            $contentId = $nextId++;
            $pageObjIds[] = $pageId;

            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Contents %d 0 R /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> >>',
                self::PAGE_W,
                self::PAGE_H,
                $contentId
            );
            $objects[$contentId] = sprintf("<< /Length %d >>\nstream\n%sendstream", strlen($stream), $stream);
        }

        $kidsStr = implode(' ', array_map(fn (int $id): string => $id.' 0 R', $pageObjIds));
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', $kidsStr, count($pageObjIds));

        ksort($objects);

        $body = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $objContent) {
            $offsets[$id] = strlen($body);
            $body .= "{$id} 0 obj\n{$objContent}\nendobj\n";
        }

        $xrefOffset = strlen($body);
        $totalObjs = count($offsets);
        $body .= "xref\n0 {$totalObjs}\n0000000000 65535 f \n";
        for ($i = 1; $i < $totalObjs; $i++) {
            $body .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $body .= "trailer << /Size {$totalObjs} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $body;
    }

    /**
     * Extract brand primary hex color from HTML CSS variable `--color-primary`.
     *
     * @return array<int, float>
     */
    private function extractPrimaryColorRgb(string $html): array
    {
        if (preg_match('/--color-primary:\s*#([0-9a-fA-F]{6})/', $html, $m)) {
            $hex = $m[1];

            return [
                round(hexdec(substr($hex, 0, 2)) / 255, 3),
                round(hexdec(substr($hex, 2, 2)) / 255, 3),
                round(hexdec(substr($hex, 4, 2)) / 255, 3),
            ];
        }

        return [0.071, 0.306, 0.471]; // Default Kaafi Navy #124E78
    }

    /**
     * @return array<int, float>
     */
    private function inferSemanticTextColor(string $text, bool $isHeader): array
    {
        if ($isHeader) {
            return [0.06, 0.09, 0.16];
        }
        $upper = strtoupper(trim($text));
        if (in_array($upper, ['PASSED', 'APPROVED', 'STABLE', 'VERIFIED'], true)) {
            return [0.02, 0.47, 0.34];
        }
        if (in_array($upper, ['DRIFT', 'SKEWING', 'WARNING', 'ATTENTION', "NEVER QC'D"], true)) {
            return [0.71, 0.33, 0.04];
        }
        if (in_array($upper, ['FAILED', 'CRITICAL', 'DEVIATING', 'STOCKOUT'], true)) {
            return [0.78, 0.11, 0.15];
        }

        return [0.06, 0.09, 0.16];
    }

    private function cleanText(string $raw): string
    {
        $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $replaced = str_replace(
            ['•', '–', '—', '→', '←', '×', '✓', '≈', '≥', '≤', "\u{00A0}"],
            ['|', '-', '--', '->', '<-', 'x', '[OK]', '~', '>=', '<=', ' '],
            $decoded
        );
        $ascii = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $replaced);
        $clean = $ascii !== false ? $ascii : $replaced;

        return trim((string) preg_replace('/\s+/', ' ', $clean));
    }

    private function pdfEscape(string $str): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $str);
    }

    private function estimateTextWidth(string $text, float $fontSize, bool $bold): float
    {
        $factor = $bold ? 0.54 : 0.49;

        return strlen($text) * $fontSize * $factor;
    }

    private function truncateToWidth(string $text, float $maxWidth, float $fontSize, bool $bold): string
    {
        if ($this->estimateTextWidth($text, $fontSize, $bold) <= $maxWidth) {
            return $text;
        }
        $charW = max(1.0, $fontSize * ($bold ? 0.54 : 0.49));
        $maxChars = max(3, (int) floor($maxWidth / $charW) - 3);

        return substr($text, 0, $maxChars).'...';
    }

    /**
     * @return array<int, string>
     */
    private function wrapText(string $text, float $maxWidth, float $fontSize, bool $bold): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }
        if ($this->estimateTextWidth($text, $fontSize, $bold) <= $maxWidth) {
            return [$text];
        }

        $words = preg_split('/\s+/', $text) ?: [$text];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;
            if ($this->estimateTextWidth($candidate, $fontSize, $bold) <= $maxWidth) {
                $current = $candidate;
            } else {
                if ($current !== '') {
                    $lines[] = $current;
                }
                if ($this->estimateTextWidth($word, $fontSize, $bold) > $maxWidth) {
                    $lines[] = $this->truncateToWidth($word, $maxWidth, $fontSize, $bold);
                    $current = '';
                } else {
                    $current = $word;
                }
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }

    private function hasDirectOrChildTag(DOMElement $el, string $tag): bool
    {
        return $el->getElementsByTagName($tag)->length > 0;
    }

    private function hasDescendantClass(DOMElement $el, string $clsName): bool
    {
        foreach ($el->getElementsByTagName('*') as $d) {
            if (str_contains(' '.strtolower($d->getAttribute('class')).' ', ' '.$clsName.' ')) {
                return true;
            }
        }

        return false;
    }

    private function isBlockLeaf(DOMElement $el): bool
    {
        $blockTags = ['div', 'table', 'section', 'header', 'footer', 'article', 'h1', 'h2', 'h3', 'h4', 'hr'];
        foreach ($el->childNodes as $c) {
            if ($c instanceof DOMElement && in_array(strtolower($c->tagName), $blockTags, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Cleanly remove temporary profile directory.
     */
    protected function removeDirectoryRecursively(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        try {
            $files = array_diff(scandir($dir) ?: [], ['.', '..']);
            foreach ($files as $file) {
                $p = $dir.DIRECTORY_SEPARATOR.$file;
                if (is_dir($p)) {
                    $this->removeDirectoryRecursively($p);
                } else {
                    @unlink($p);
                }
            }
            @rmdir($dir);
        } catch (\Throwable) {
            // Ignore non-critical cleanup errors
        }
    }
}
