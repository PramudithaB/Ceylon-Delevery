<?php

namespace App\Support\Pdf;

use RuntimeException;

/**
 * A small PDF 1.4 writer for printable labels: fixed-size pages, filled and stroked shapes,
 * text in the standard PDF fonts (Helvetica, Helvetica-Bold, Courier-Bold), and JPEG images
 * embedded once and reused on every page.
 *
 * Pages are written to a temporary stream as they are finished, so thousands of pages need
 * little memory. Coordinates are in points (1/72 inch) from the TOP-LEFT of the page.
 *
 * Text uses WinAnsi (Latin) encoding: characters outside it (e.g. Sinhala or Tamil script)
 * are printed as "?". The browser print sheet shows them correctly.
 */
class PdfWriter
{
    public const FONTS = ['F1' => 'Helvetica', 'F2' => 'Helvetica-Bold', 'F3' => 'Courier-Bold'];

    /** Glyph widths (1/1000 em) for characters 32–126. */
    private const WIDTHS = [
        'Helvetica' => [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584],
        'Helvetica-Bold' => [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584],
    ];

    /** @var resource */
    private $out;

    private int $offset = 0;

    /** @var array<int, int> object number => byte offset */
    private array $offsets = [];

    /** @var list<int> page object numbers */
    private array $pages = [];

    /** @var array<string, int> image name => object number */
    private array $images = [];

    private int $next = 3; // 1 = catalog, 2 = page tree (written at the end)

    /** @var array<string, int> */
    private array $fontObjects = [];

    private ?string $page = null; // content of the page being drawn

    public function __construct(private readonly float $width, private readonly float $height)
    {
        $this->out = fopen('php://temp/maxmemory:8388608', 'w+b') ?: throw new RuntimeException('Cannot open a temporary stream.');
        $this->write("%PDF-1.4\n%\xE2\xE3\xCF\xD3\n");

        foreach (self::FONTS as $key => $base) {
            $this->fontObjects[$key] = $this->object("<< /Type /Font /Subtype /Type1 /BaseFont /{$base} /Encoding /WinAnsiEncoding >>");
        }
    }

    /** Embed a JPEG once; draw it on any page with image(). */
    public function addJpeg(string $name, string $jpeg): void
    {
        $info = getimagesizefromstring($jpeg);
        if (! $info || $info[2] !== IMAGETYPE_JPEG) {
            throw new RuntimeException("{$name} is not a JPEG.");
        }
        $colour = ($info['channels'] ?? 3) === 1 ? '/DeviceGray' : (($info['channels'] ?? 3) === 4 ? '/DeviceCMYK' : '/DeviceRGB');
        $this->images[$name] = $this->object(
            "<< /Type /XObject /Subtype /Image /Width {$info[0]} /Height {$info[1]} /ColorSpace {$colour} /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($jpeg)." >>\nstream\n{$jpeg}\nendstream"
        );
    }

    public function beginPage(): void
    {
        if ($this->page !== null) {
            $this->endPage();
        }
        $this->page = "0 g 0 G\n";
    }

    public function endPage(): void
    {
        if ($this->page === null) {
            return;
        }
        $content = gzcompress($this->page, 6);
        $stream = $this->object('<< /Length '.strlen($content)." /Filter /FlateDecode >>\nstream\n{$content}\nendstream");

        $fonts = implode(' ', array_map(fn ($k, $n) => "/{$k} {$n} 0 R", array_keys($this->fontObjects), $this->fontObjects));
        $images = implode(' ', array_map(fn ($k, $n) => "/{$k} {$n} 0 R", array_keys($this->images), $this->images));
        $this->pages[] = $this->object(sprintf(
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources << /Font << %s >> /XObject << %s >> >> /Contents %d 0 R >>',
            $this->n($this->width), $this->n($this->height), $fonts, $images, $stream
        ));
        $this->page = null;
    }

    // Drawing (top-left coordinates, points)

    public function fillRect(float $x, float $y, float $w, float $h): void
    {
        $this->op(sprintf('%s %s %s %s re f', $this->n($x), $this->n($this->height - $y - $h), $this->n($w), $this->n($h)));
    }

    public function strokeRect(float $x, float $y, float $w, float $h, float $lineWidth, float $radius = 0): void
    {
        $this->op($this->n($lineWidth).' w');
        if ($radius <= 0) {
            $this->op(sprintf('%s %s %s %s re S', $this->n($x), $this->n($this->height - $y - $h), $this->n($w), $this->n($h)));

            return;
        }
        $this->op($this->roundedPath($x, $y, $w, $h, $radius).' S');
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $lineWidth): void
    {
        $this->op(sprintf('%s w %s %s m %s %s l S', $this->n($lineWidth), $this->n($x1), $this->n($this->height - $y1), $this->n($x2), $this->n($this->height - $y2)));
    }

    /** Draw an embedded image, optionally clipped to a circle. */
    public function image(string $name, float $x, float $y, float $w, float $h, bool $circle = false): void
    {
        $this->op('q');
        if ($circle) {
            $this->op($this->roundedPath($x, $y, $w, $h, min($w, $h) / 2).' W n');
        }
        $this->op(sprintf('%s 0 0 %s %s %s cm /%s Do Q', $this->n($w), $this->n($h), $this->n($x), $this->n($this->height - $y - $h), $name));
    }

    /**
     * Text with its baseline at $y. $align: left (x = left edge), center (x = middle), right (x = right edge).
     *
     * @param  string  $font  F1 Helvetica, F2 Helvetica-Bold, F3 Courier-Bold
     */
    public function text(string $s, float $x, float $y, float $size, string $font = 'F1', string $align = 'left', float $spacing = 0): void
    {
        $encoded = $this->encode($s);
        if ($encoded === '') {
            return;
        }
        $width = $this->encodedWidth($encoded, $font, $size) + $spacing * max(0, strlen($encoded) - 1);
        $x = match ($align) {
            'center' => $x - $width / 2,
            'right' => $x - $width,
            default => $x,
        };
        $this->op(sprintf('BT /%s %s Tf %s Tc %s %s Td (%s) Tj ET', $font, $this->n($size), $this->n($spacing), $this->n($x), $this->n($this->height - $y), $this->escape($encoded)));
    }

    public function width(string $s, string $font, float $size): float
    {
        return $this->encodedWidth($this->encode($s), $font, $size);
    }

    /** Shorten text with "..." until it fits $maxWidth. */
    public function fit(string $s, string $font, float $size, float $maxWidth): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
        if ($this->width($s, $font, $size) <= $maxWidth) {
            return $s;
        }
        while ($s !== '' && $this->width($s.'...', $font, $size) > $maxWidth) {
            $s = mb_substr($s, 0, -1);
        }

        return rtrim($s).'...';
    }

    /**
     * Word-wrap into at most $maxLines lines of $maxWidth; the last line ends with "..." if cut.
     *
     * @return list<string>
     */
    public function wrap(string $s, string $font, float $size, float $maxWidth, int $maxLines): array
    {
        $words = preg_split('/\s+/u', trim($s)) ?: [];
        $lines = [];
        $line = '';
        foreach ($words as $i => $word) {
            $try = $line === '' ? $word : "{$line} {$word}";
            if ($this->width($try, $font, $size) <= $maxWidth) {
                $line = $try;

                continue;
            }
            if ($line !== '') {
                $lines[] = $line;
            }
            $line = $word;
            if (count($lines) === $maxLines) {
                $lines[$maxLines - 1] = $this->fit($lines[$maxLines - 1].' '.implode(' ', array_slice($words, $i)), $font, $size, $maxWidth);

                return $lines;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        foreach ($lines as $k => $l) {
            $lines[$k] = $this->fit($l, $font, $size, $maxWidth); // a single very long word
        }

        return $lines;
    }

    /**
     * Finish the file.
     *
     * @return resource rewound stream with the whole PDF
     */
    public function finish(array $info = [])
    {
        $this->endPage();

        $kids = implode(' ', array_map(fn ($n) => "{$n} 0 R", $this->pages));
        $this->object('<< /Type /Pages /Kids ['.$kids.'] /Count '.count($this->pages).' >>', 2);
        $this->object('<< /Type /Catalog /Pages 2 0 R /ViewerPreferences << /PrintScaling /None /PickTrayByPDFSize true >> >>', 1);

        $infoEntries = ['/Producer (Ceylon AG)', '/CreationDate (D:'.now()->format('YmdHis').')'];
        foreach ($info as $key => $value) {
            $infoEntries[] = '/'.$key.' ('.$this->escape($this->encode((string) $value)).')';
        }
        $infoObject = $this->object('<< '.implode(' ', $infoEntries).' >>');

        $xref = $this->offset;
        $size = max(array_keys($this->offsets)) + 1;
        $table = "xref\n0 {$size}\n0000000000 65535 f \n";
        for ($i = 1; $i < $size; $i++) {
            $table .= isset($this->offsets[$i]) ? sprintf("%010d 00000 n \n", $this->offsets[$i]) : "0000000000 65535 f \n";
        }
        $this->write($table."trailer\n<< /Size {$size} /Root 1 0 R /Info {$infoObject} 0 R >>\nstartxref\n{$xref}\n%%EOF\n");

        rewind($this->out);

        return $this->out;
    }

    public function pageCount(): int
    {
        return count($this->pages) + ($this->page !== null ? 1 : 0);
    }

    // Internals

    private function op(string $op): void
    {
        if ($this->page === null) {
            throw new RuntimeException('Call beginPage() first.');
        }
        $this->page .= $op."\n";
    }

    private function object(string $body, ?int $number = null): int
    {
        $number ??= $this->next++;
        $this->offsets[$number] = $this->offset;
        $this->write("{$number} 0 obj\n{$body}\nendobj\n");

        return $number;
    }

    private function write(string $bytes): void
    {
        fwrite($this->out, $bytes);
        $this->offset += strlen($bytes);
    }

    private function roundedPath(float $x, float $y, float $w, float $h, float $r): string
    {
        $k = 0.5523 * $r; // bezier handle for a quarter circle
        $Y = fn (float $v) => $this->n($this->height - $v);
        $X = fn (float $v) => $this->n($v);

        return implode(' ', [
            $X($x + $r).' '.$Y($y).' m',
            $X($x + $w - $r).' '.$Y($y).' l',
            $X($x + $w - $r + $k).' '.$Y($y).' '.$X($x + $w).' '.$Y($y + $r - $k).' '.$X($x + $w).' '.$Y($y + $r).' c',
            $X($x + $w).' '.$Y($y + $h - $r).' l',
            $X($x + $w).' '.$Y($y + $h - $r + $k).' '.$X($x + $w - $r + $k).' '.$Y($y + $h).' '.$X($x + $w - $r).' '.$Y($y + $h).' c',
            $X($x + $r).' '.$Y($y + $h).' l',
            $X($x + $r - $k).' '.$Y($y + $h).' '.$X($x).' '.$Y($y + $h - $r + $k).' '.$X($x).' '.$Y($y + $h - $r).' c',
            $X($x).' '.$Y($y + $r).' l',
            $X($x).' '.$Y($y + $r - $k).' '.$X($x + $r - $k).' '.$Y($y).' '.$X($x + $r).' '.$Y($y).' c h',
        ]);
    }

    /** UTF-8 → WinAnsi; characters it doesn't have become "?". */
    private function encode(string $s): string
    {
        $s = str_replace(["\r", "\n", "\t"], ' ', $s);
        $out = '';
        foreach (mb_str_split($s) as $char) {
            $converted = @iconv('UTF-8', 'Windows-1252//IGNORE', $char);
            $out .= $converted === false || $converted === '' ? '?' : $converted;
        }

        return $out;
    }

    private function encodedWidth(string $encoded, string $font, float $size): float
    {
        $base = self::FONTS[$font] ?? 'Helvetica';
        if ($base === 'Courier-Bold') {
            return strlen($encoded) * 600 * $size / 1000;
        }
        $widths = self::WIDTHS[$base];
        $total = 0;
        for ($i = 0, $n = strlen($encoded); $i < $n; $i++) {
            $c = ord($encoded[$i]);
            $total += $c >= 32 && $c <= 126 ? $widths[$c - 32] : 600;
        }

        return $total * $size / 1000;
    }

    private function escape(string $s): string
    {
        return strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }

    private function n(float $v): string
    {
        $s = rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.');

        return $s === '-0' || $s === '' ? '0' : $s;
    }
}
