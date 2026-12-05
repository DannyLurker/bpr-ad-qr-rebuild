<?php

namespace App\Services\MasterData\Data;

/**
 * Normalized bank account record preserved from upstream `balasan` items.
 */
final readonly class MasterDataAccount
{
    public function __construct(
        public string $kdunit,
        public string $produk,
        public string $produkLabel,
        public string $norek,
        public string $cif,
        public string $namaCif,
        public string $namaRek,
        public string $namaRekening,
        public string $tanggalBuka,
        public ?string $saldo,
    ) {}

    /**
     * Map bank product code to its Indonesian display label.
     */
    public static function resolveProdukLabel(string $produk): string
    {
        return match ($produk) {
            'T' => 'Tabungan',
            'D' => 'Deposito',
            default => $produk,
        };
    }

    /**
     * Convert to the snake_case payload shape used by `kiosk` and `staff` projections.
     *
     * @return array{
     *     kdunit: string,
     *     produk: string,
     *     produk_label: string,
     *     norek: string,
     *     cif: string,
     *     nama_cif: string,
     *     nama_rek: string,
     *     nama_rekening: string,
     *     tanggal_buka: string,
     *     saldo: string|null,
     * }
     */
    public function toArray(): array
    {
        return [
            'kdunit' => $this->kdunit,
            'produk' => $this->produk,
            'produk_label' => $this->produkLabel,
            'norek' => $this->norek,
            'cif' => $this->cif,
            'nama_cif' => $this->namaCif,
            'nama_rek' => $this->namaRek,
            'nama_rekening' => $this->namaRekening,
            'tanggal_buka' => $this->tanggalBuka,
            'saldo' => $this->saldo,
        ];
    }
}
