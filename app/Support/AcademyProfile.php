<?php

namespace App\Support;

use App\Helpers\StorageHelper;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * The academy's identity as printed on documents (invoices, salary slips):
 * name, contact lines, logo, payment instructions and signatory. Everything
 * comes from the cached Setting store, edited on the Settings page.
 *
 * Images are returned two ways: a normal URL for the on-screen page, and an
 * embedded base64 data URI for the PDF (the PDF engine cannot fetch our
 * storage URLs, and embedding keeps documents working with the S3-style disk).
 */
class AcademyProfile
{
    public const DEFAULT_TERMS = 'Fees once paid are not refundable or transferable. '
        .'Please pay on or before the due date to avoid a late fee.';

    public function __construct(
        public readonly string $name,
        public readonly ?string $logoPath,
        public readonly string $address,
        public readonly string $phone,
        public readonly string $email,
        public readonly string $website,
        public readonly string $paymentInstructions,
        public readonly string $terms,
        public readonly string $signatoryName,
        public readonly string $signatoryTitle,
        public readonly ?string $signaturePath,
        public readonly string $currency,
        public readonly bool $nameBesideLogo = false,
    ) {}

    public static function get(): self
    {
        return new self(
            name: (string) Setting::get('academy_name', 'Cricket Academy'),
            logoPath: Setting::get('academy_logo') ?: null,
            address: (string) Setting::get('academy_address', ''),
            phone: (string) Setting::get('academy_phone', ''),
            email: (string) Setting::get('academy_email', ''),
            website: (string) Setting::get('academy_website', ''),
            paymentInstructions: (string) Setting::get('payment_instructions', ''),
            terms: (string) (Setting::get('invoice_terms') ?: self::DEFAULT_TERMS),
            signatoryName: (string) Setting::get('signatory_name', ''),
            signatoryTitle: (string) (Setting::get('signatory_title') ?: 'Authorised Signatory'),
            signaturePath: Setting::get('signature_image') ?: null,
            currency: (string) Setting::get('currency_symbol', '₹'),
            nameBesideLogo: filter_var(Setting::get('letterhead_show_name', false), FILTER_VALIDATE_BOOLEAN),
        );
    }

    /** The letterhead's contact lines — address, then phone · email, then website — skipping blanks. */
    public function contactLines(): array
    {
        return array_values(array_filter([
            $this->address,
            implode('  ·  ', array_filter([$this->phone ? 'Tel: '.$this->phone : null, $this->email])),
            $this->website,
        ]));
    }

    /** Whether amounts can be spelled out ("Rupees … Only") — only for ₹. */
    public function wordsAvailable(): bool
    {
        return in_array(trim($this->currency), ['₹', 'Rs', 'Rs.', 'INR'], true);
    }

    /** Tallest and widest the printed logo may be, in CSS pixels. */
    private const LOGO_HEIGHT = 108;

    private const LOGO_MAX_WIDTH = 190;

    /**
     * The letterhead logo, ready to print: white margins trimmed, scaled once,
     * aspect ratio kept (a wide logo is never squeezed into a square), and
     * embedded as a data URI so the page and the PDF draw the same pixels.
     *
     * showName says whether the academy name should be typed beside the logo —
     * yes for the fallback icon, and for an uploaded logo only when the admin
     * ticks the box (a wordmark logo already spells the name).
     *
     * @return array{src: string, width: int, height: int, showName: bool}
     */
    public function letterheadLogo(): array
    {
        $built = $this->logoPath ? $this->builtLogo($this->logoPath) : null;

        if (! $built) {
            return [
                'src' => $this->fileDataUri(public_path('pwa/icon-192.png')) ?? '',
                'width' => 64, 'height' => 64, 'showName' => true,
            ];
        }

        $h = self::LOGO_HEIGHT;
        $w = (int) round($built['w'] * $h / $built['h']);

        if ($w > self::LOGO_MAX_WIDTH) {
            $w = self::LOGO_MAX_WIDTH;
            $h = (int) round($built['h'] * $w / $built['w']);
        }

        return ['src' => $built['src'], 'width' => $w, 'height' => $h, 'showName' => $this->nameBesideLogo];
    }

    /**
     * The same trimmed logo as raw PNG bytes (for generating the app icon), or
     * null when no logo is uploaded or it cannot be decoded.
     *
     * @return array{bytes: string, w: int, h: int}|null
     */
    public function logoImage(): ?array
    {
        $built = $this->logoPath ? $this->builtLogo($this->logoPath) : null;

        if (! $built) {
            return null;
        }

        $bytes = base64_decode(substr($built['src'], strlen('data:image/png;base64,')), true);

        return $bytes ? ['bytes' => $bytes, 'w' => $built['w'], 'h' => $built['h']] : null;
    }

    /**
     * The trimmed, shrunk logo — built once per uploaded file and cached, because
     * a print-quality upload (thousands of pixels wide) takes seconds and
     * hundreds of MB to decode. A new upload gets a new path, so it self-refreshes.
     *
     * @return array{src: string, w: int, h: int}|null
     */
    private function builtLogo(string $path): ?array
    {
        $key = 'letterhead-logo:v1:'.md5($path);

        if ($hit = Cache::get($key)) {
            return $hit;
        }

        // A broken file would otherwise be retried (and re-decoded) on every request.
        if (Cache::has($key.':failed')) {
            return null;
        }

        $built = $this->buildLogo($path);

        $built ? Cache::forever($key, $built) : Cache::put($key.':failed', 1, now()->addMinutes(10));

        return $built;
    }

    private function buildLogo(string $path): ?array
    {
        try {
            $bytes = str_starts_with($path, 'http')
                ? @file_get_contents($path)
                : Storage::disk(StorageHelper::disk())->get($path);
        } catch (\Throwable) {
            return null;
        }

        if (! $bytes || ! function_exists('imagecreatefromstring') || ! ($info = @getimagesizefromstring($bytes))) {
            return null;
        }

        return $this->withMemoryFor($info[0], $info[1], function () use ($bytes, $info) {
            if (! ($src = @imagecreatefromstring($bytes))) {
                return null;
            }

            [$w, $h] = $info;

            // 1) Shrink straight onto white (also flattens any transparency, which a
            //    white letterhead does not need and which only bloats the PDF).
            $tw = min($w, 1000);
            $th = max(1, (int) round($h * $tw / $w));
            $mid = imagecreatetruecolor($tw, $th);
            imagefill($mid, 0, 0, imagecolorallocate($mid, 255, 255, 255));
            imagecopyresampled($mid, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
            unset($src); // frees the full-size bitmap before the next step

            // 2) Trim the white margin so the logo fills its box.
            if (($cropped = imagecropauto($mid, IMG_CROP_THRESHOLD, 0.06, 0xFFFFFF)) !== false) {
                $mid = $cropped;
            }

            // 3) Final size: ~330 dpi at the letterhead size — crisp in print, small in the PDF.
            $mw = imagesx($mid);
            $mh = imagesy($mid);
            $fw = min($mw, 460);
            $fh = max(1, (int) round($mh * $fw / $mw));
            $out = imagecreatetruecolor($fw, $fh);
            imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
            imagecopyresampled($out, $mid, 0, 0, 0, 0, $fw, $fh, $mw, $mh);
            unset($mid);

            // A flat-colour logo loses nothing as a dithered palette, at a third of the size.
            imagetruecolortopalette($out, true, 192);
            // …but the page behind it is pure white, so make the palette's white pure
            // too, or the logo prints inside a faintly tinted box.
            imagecolorset($out, imagecolorclosest($out, 255, 255, 255), 255, 255, 255);

            ob_start();
            imagepng($out, null, 9);
            $png = ob_get_clean();

            return ['src' => 'data:image/png;base64,'.base64_encode($png), 'w' => $fw, 'h' => $fh];
        });
    }

    /**
     * Run $work with enough memory to decode a $w x $h bitmap, raising the limit
     * only for the duration if the host allows it. Returns null (instead of dying
     * on an uncatchable out-of-memory) when it cannot be done safely.
     */
    private function withMemoryFor(int $w, int $h, callable $work): mixed
    {
        $limit = $this->memoryLimitBytes();

        if ($limit === -1) {
            return $work();
        }

        $need = (int) ($w * $h * 5.5) + memory_get_usage(true) + 48 * 1024 * 1024;

        if ($need <= $limit) {
            return $work();
        }

        $original = ini_get('memory_limit');
        @ini_set('memory_limit', (string) $need);

        try {
            return $this->memoryLimitBytes() >= $need || $this->memoryLimitBytes() === -1 ? $work() : null;
        } finally {
            @ini_set('memory_limit', $original);
        }
    }

    private function memoryLimitBytes(): int
    {
        $raw = trim((string) ini_get('memory_limit'));

        if ($raw === '' || $raw === '-1') {
            return -1;
        }

        $n = (int) $raw;

        return match (strtolower(substr($raw, -1))) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    }

    public function signature(bool $embed): ?string
    {
        return $this->signaturePath ? $this->image($this->signaturePath, $embed, 420) : null;
    }

    private function image(string $path, bool $embed, int $maxWidth): ?string
    {
        if (! $embed) {
            return StorageHelper::url($path);
        }

        try {
            $bytes = str_starts_with($path, 'http')
                ? @file_get_contents($path)
                : Storage::disk(StorageHelper::disk())->get($path);
        } catch (\Throwable) {
            return null;
        }

        return $bytes ? $this->normalise($bytes, $maxWidth) : null;
    }

    /**
     * Re-encode as a PNG capped at $maxWidth: guarantees a format the PDF
     * engine can draw (webp, gif …) and keeps a 3 MB upload from bloating
     * every PDF.
     */
    private function normalise(string $bytes, int $maxWidth): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! ($info = @getimagesizefromstring($bytes))) {
            return null;
        }

        return $this->withMemoryFor($info[0], $info[1], fn () => $this->normaliseDecoded($bytes, $maxWidth));
    }

    private function normaliseDecoded(string $bytes, int $maxWidth): ?string
    {
        if (! ($src = @imagecreatefromstring($bytes))) {
            return null;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $nw = min($w, $maxWidth);
        $nh = (int) round($h * ($nw / $w));

        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagepng($dst);
        $png = ob_get_clean();

        return 'data:image/png;base64,'.base64_encode($png);
    }

    private function fileDataUri(string $file): ?string
    {
        return is_file($file) ? 'data:image/png;base64,'.base64_encode(file_get_contents($file)) : null;
    }
}
