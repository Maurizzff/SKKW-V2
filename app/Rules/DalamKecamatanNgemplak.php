<?php

namespace App\Rules;

use App\Services\WilayahService;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Dipasang pada field `latitude`; membaca `longitude` dari data request yang sama.
 * Menolak titik di luar batas Kecamatan Ngemplak, Boyolali.
 */
class DalamKecamatanNgemplak implements DataAwareRule, ValidationRule
{
    protected array $data = [];

    public function __construct(protected ?string $message = null) {}

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! config('wilayah.validasi_lokasi')) return;

        $lng = $this->data['longitude'] ?? null;
        if (! is_numeric($value) || ! is_numeric($lng)) return; // format angka sudah divalidasi rule 'numeric'

        if (! app(WilayahService::class)->inKecamatan((float) $value, (float) $lng)) {
            $fail($this->message ?? 'Lokasi Anda berada di luar wilayah Kecamatan Ngemplak, Boyolali. Laporan hanya dapat dikirim dari dalam wilayah Kecamatan Ngemplak.');
        }
    }
}
