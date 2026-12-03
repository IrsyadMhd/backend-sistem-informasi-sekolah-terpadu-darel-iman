<?php

namespace Database\Seeders;

use App\Models\DisciplineCategory;
use Illuminate\Database\Seeder;

class DisciplineCategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = [
            // --- PELANGGARAN KEDISIPLINAN (VIOLATIONS) ---
            [
                'code' => 'VIO-01',
                'name' => 'Terlambat Masuk Jam Pelajaran',
                'type' => 'violation',
                'level' => 'ringan',
                'point_weight' => -5,
                'is_active' => true,
            ],
            [
                'code' => 'VIO-02',
                'name' => 'Tidak Membawa Perlengkapan Belajar / Buku Paket',
                'type' => 'violation',
                'level' => 'ringan',
                'point_weight' => -5,
                'is_active' => true,
            ],
            [
                'code' => 'VIO-03',
                'name' => 'Seragam / Atribut Tidak Rapi & Tidak Sesuai Syar\'i',
                'type' => 'violation',
                'level' => 'ringan',
                'point_weight' => -5,
                'is_active' => true,
            ],
            [
                'code' => 'VIO-04',
                'name' => 'Mengganggu Ketertiban KBM / Gaduh di Kelas',
                'type' => 'violation',
                'level' => 'ringan',
                'point_weight' => -10,
                'is_active' => true,
            ],
            [
                'code' => 'VIO-05',
                'name' => 'Tidak Mengerjakan Tugas / PR Tepat Waktu',
                'type' => 'violation',
                'level' => 'sedang',
                'point_weight' => -10,
                'is_active' => true,
            ],
            [
                'code' => 'VIO-06',
                'name' => 'Tidur di Jam Pelajaran Tanpa Keterangan Uzur/Sakit',
                'type' => 'violation',
                'level' => 'ringan',
                'point_weight' => -5,
                'is_active' => true,
            ],
            [
                'code' => 'VIO-07',
                'name' => 'Menggunakan Perangkat Elektronik / HP Tanpa Izin Guru',
                'type' => 'violation',
                'level' => 'sedang',
                'point_weight' => -15,
                'is_active' => true,
            ],
            [
                'code' => 'VIO-08',
                'name' => 'Keluar Kelas / Membolos Tanpa Izin Guru Pengampu',
                'type' => 'violation',
                'level' => 'sedang',
                'point_weight' => -20,
                'is_active' => true,
            ],
            [
                'code' => 'VIO-09',
                'name' => 'Berkata Kasar / Tidak Sopan kepada Guru atau Teman',
                'type' => 'violation',
                'level' => 'sedang',
                'point_weight' => -25,
                'is_active' => true,
            ],
            [
                'code' => 'VIO-10',
                'name' => 'Ketidakjujuran Akademik / Menyontek Saat KBM & Ujian',
                'type' => 'violation',
                'level' => 'berat',
                'point_weight' => -35,
                'is_active' => true,
            ],
            [
                'code' => 'VIO-11',
                'name' => 'Bertengkar / Berkelahi di Area Sekolah',
                'type' => 'violation',
                'level' => 'berat',
                'point_weight' => -50,
                'is_active' => true,
            ],
            [
                'code' => 'VIO-12',
                'name' => 'Merusak Fasilitas Kelas / Sekolah',
                'type' => 'violation',
                'level' => 'berat',
                'point_weight' => -50,
                'is_active' => true,
            ],

            // --- APRESIASI & PRESTASI KEDISIPLINAN (ACHIEVEMENTS) ---
            [
                'code' => 'ACH-01',
                'name' => 'Sangat Aktif & Beradab Baik dalam Pembelajaran',
                'type' => 'achievement',
                'level' => 'ringan',
                'point_weight' => 5,
                'is_active' => true,
            ],
            [
                'code' => 'ACH-02',
                'name' => 'Membantu Kebersihan & Kerapian Kelas Tanpa Diminta',
                'type' => 'achievement',
                'level' => 'ringan',
                'point_weight' => 5,
                'is_active' => true,
            ],
            [
                'code' => 'ACH-03',
                'name' => 'Nilai Sempurna dalam Tugas / Proyek Pembelajaran',
                'type' => 'achievement',
                'level' => 'sedang',
                'point_weight' => 10,
                'is_active' => true,
            ],
            [
                'code' => 'ACH-04',
                'name' => 'Juara Kelas / Lomba / Keteladanan Akhlak Islami',
                'type' => 'achievement',
                'level' => 'berat',
                'point_weight' => 25,
                'is_active' => true,
            ],
            [
                'code' => 'ACH-05',
                'name' => 'Sholat Berjamaah 5 Waktu Tepat Waktu Penuh Selama 1 Pekan',
                'type' => 'achievement',
                'level' => 'sedang',
                'point_weight' => 15,
                'direct_consequence' => 'Apresiasi lisan musyrif & piagam pekanan',
                'is_active' => true,
            ],
            [
                'code' => 'ACH-06',
                'name' => 'Lulus Ujian Tasmi’ Hafalan Al-Qur’an Sekali Duduk (Mumtaz)',
                'type' => 'achievement',
                'level' => 'berat',
                'point_weight' => 30,
                'direct_consequence' => 'Sertifikat Tahfizh & penghargaan asrama',
                'is_active' => true,
            ],
            [
                'code' => 'ACH-07',
                'name' => 'Menjadi Imam / Muadzin / Kultum Sholat Berjamaah',
                'type' => 'achievement',
                'level' => 'ringan',
                'point_weight' => 10,
                'direct_consequence' => 'Pencatatan poin teladan ibadah',
                'is_active' => true,
            ],
            [
                'code' => 'ACH-08',
                'name' => 'Kamar / Asrama Terbersih & Terrapi Pekan Ini',
                'type' => 'achievement',
                'level' => 'ringan',
                'point_weight' => 10,
                'direct_consequence' => 'Bintang kebersihan asrama',
                'is_active' => true,
            ],
            [
                'code' => 'ACH-09',
                'name' => 'Juara Lomba Akademik / MTQ / Pidato Bahasa Tingkat Wilayah',
                'type' => 'achievement',
                'level' => 'berat',
                'point_weight' => 40,
                'direct_consequence' => 'Penghargaan Kepala Sekolah & Yayasan',
                'is_active' => true,
            ],
            [
                'code' => 'ACH-10',
                'name' => 'Menemukan & Mengembalikan Barang Temuan (Amanah & Jujur)',
                'type' => 'achievement',
                'level' => 'sedang',
                'point_weight' => 15,
                'direct_consequence' => 'Apresiasi akhlak mulia di apel pagi',
                'is_active' => true,
            ],
        ];

        foreach ($categories as $cat) {
            DisciplineCategory::updateOrCreate(
                ['code' => $cat['code']],
                $cat
            );
        }
    }
}
