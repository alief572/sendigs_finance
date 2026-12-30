<?php
defined('BASEPATH') or exit('No direct script access allowed');

if (!function_exists('company_override')) {
    /**
     * Pengecualian company per dokumen: biayanya dibebankan ke company lain dari departemen pemohon.
     * Nilai = id kons_tr_company ('3' Sustain, '4' Vuca, '7' STM). Jangan dihapus selama dokumennya masih tampil di
     * daftar/cetakan, karena company di sana dihitung ulang setiap kali dibuka.
     *
     * @return array|null ['id' => string, 'nama' => string]
     */
    function company_override($no_doc)
    {
        $overrides = [
            'RQ-2026-00225' => ['id' => '4', 'nama' => 'Vuca'],
            'PI-2026-00002' => ['id' => '4', 'nama' => 'Vuca'],
            'PI-2026-00048' => ['id' => '7', 'nama' => 'STM'],
            'DPM-2026-00141' => ['id' => '4', 'nama' => 'Vuca'],
            'DPM-2026-00146' => ['id' => '4', 'nama' => 'Vuca'],
            'DPM-2026-00147' => ['id' => '3', 'nama' => 'Sustain'],
            'DPM-2026-00154' => ['id' => '3', 'nama' => 'Sustain'],
            'RQ-2026-00261' => ['id' => '4', 'nama' => 'Vuca'],
        ];

        return $overrides[(string) $no_doc] ?? null;
    }
}
