<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DisorderClassSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['dryness' => 'Daun Mengering (Dryness)', 'fungal-disease' => 'Penyakit Jamur (Fungal Disease)', 'magnesium-deficiency' => 'Defisiensi Magnesium', 'scale-insect' => 'Serangan Kutu Perisai (Scale Insect)', 'ganoderma' => 'Ganoderma (Busuk Pangkal Batang)', 'marasmius-palmivorus' => 'Busuk Buah / Busuk Tandan (Marasmius palmivorus)'] as $slug => $name) {
            DB::table('disorder_classes')->insertOrIgnore(['slug' => $slug, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
