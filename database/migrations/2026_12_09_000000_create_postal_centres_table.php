<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The centre point of each Canadian postal area, for the Statistics reports that measure how far
 * members live from the lab. Data: GeoNames (geonames.org), CC BY 4.0; see database/data/README.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('postal_centres', function (Blueprint $table) {
            $table->string('code', 6)->primary();     // capitals, no space: "N2H" or "N2H1A1"
            $table->string('place', 200);
            $table->char('province', 2);
            $table->decimal('latitude', 8, 5);
            $table->decimal('longitude', 8, 5);
        });

        $file = fopen(database_path('data/postal-centres.csv'), 'r');
        $columns = fgetcsv($file, escape: '');
        $rows = [];
        while (($line = fgetcsv($file, escape: '')) !== false) {
            $rows[] = array_combine($columns, $line);
            if (count($rows) === 500) {
                DB::table('postal_centres')->insert($rows);
                $rows = [];
            }
        }
        DB::table('postal_centres')->insert($rows);
        fclose($file);
    }

    public function down(): void
    {
        Schema::dropIfExists('postal_centres');
    }
};
