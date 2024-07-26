<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use App\Models\Knowledge;

class KnowledgeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {

        $data = file_get_contents(storage_path('knowledge.json'));
        $data = json_decode($data, true);

        // Loop through the JSON data and insert it into the database
        foreach ($data as $item) {
            Knowledge::create([
                'question' => $item['question'],
                'solution' => $item['solution'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}