<?php

namespace App\Support;

/** Menu sidebar panel administrator, dipakai layouts.panel (Analitik) dan layouts.admin (halaman kelola). */
class MenuAdmin
{
    /** @return array<string, list<array{0: string, 1: string, 2: string}>> judul grup => [rute, ikon, label] */
    public static function grup(): array
    {
        return [
            'Analitik' => [
                ['admin.analitik', 'bi-bar-chart-line', 'Pasar kerja'],
            ],
            'Kelola' => [
                ['admin.dashboard', 'bi-grid', 'Ringkasan sistem'],
                ['admin.pengguna.index', 'bi-people', 'Pengguna'],
                ['admin.verifikator.index', 'bi-person-check', 'Verifikator'],
                ['admin.perusahaan.index', 'bi-building', 'Perusahaan'],
                ['admin.keahlian.index', 'bi-patch-check', 'Keahlian'],
                ['admin.jenis-bukti.index', 'bi-tags', 'Jenis bukti'],
            ],
        ];
    }

    /** Menu aktif untuk rute resource, misalnya admin.pengguna.create ikut menyalakan admin.pengguna.index. */
    public static function aktif(string $rute): bool
    {
        $pola = str_ends_with($rute, '.index') ? substr($rute, 0, -strlen('index')) . '*' : $rute;

        return request()->routeIs($pola);
    }
}
