<?php

namespace Database\Seeders;

use App\Models\Equipment;
use Illuminate\Database\Seeder;

class EquipmentSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['name' => 'Laptop', 'category' => 'Computer', 'icon' => '💻'],
            ['name' => 'Mouse', 'category' => 'Accessory', 'icon' => '🖱️'],
            ['name' => 'Keyboard', 'category' => 'Accessory', 'icon' => '⌨️'],
            ['name' => 'Projector', 'category' => 'Presentation', 'icon' => '📽️'],
            ['name' => 'Headset', 'category' => 'Audio', 'icon' => '🎧'],
        ] as $item) {
            Equipment::firstOrCreate(['name' => $item['name']], $item);
        }
    }
}
