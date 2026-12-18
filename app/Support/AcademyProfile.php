<?php

namespace App\Support;

use App\Helpers\StorageHelper;
use App\Models\Setting;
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

    /** The logo, or the app's cricket-ball icon when none is uploaded. */
    public function logo(bool $embed): string
    {
        if ($this->logoPath) {
            $src = $this->image($this->logoPath, $embed, 360);
            if ($src) {
                return $src;
            }
        }

        return $embed
            ? ($this->fileDataUri(public_path('pwa/icon-192.png')) ?? '')
            : url('pwa/icon-192.png');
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
        if (! function_exists('imagecreatefromstring') || ! ($src = @imagecreatefromstring($bytes))) {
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
