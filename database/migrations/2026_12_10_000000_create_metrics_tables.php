<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The metrics tables: figures about the lab worked out ahead of time from the sensitive tables
 * (door swipes, status history, applications, postal codes), so the Statistics pages read small
 * aggregate rows instead of querying those tables on every page load. See App\Metrics.
 *
 * metrics holds no member ids: only counts and averages, each with its name, its period and,
 * for a breakdown, its labels. metric_builds records each time they were wiped and worked out again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('metrics', function (Blueprint $table) {
            $table->id();
            // A series name (door_visits) or, for a breakdown, its name and column (tenure.members).
            $table->string('name', 80);
            // hour, day, week, month, or snapshot (a breakdown as of the build).
            $table->string('period', 10);
            // Start of the hour, day, week or month, in the lab's time zone. Empty for a snapshot.
            $table->dateTime('starts_at')->nullable();
            // A snapshot's row number, so its rows read back in order.
            $table->unsignedSmallInteger('position')->nullable();
            // A snapshot row's labels, such as {"length_of_membership": "3 years"}.
            $table->json('labels')->nullable();
            $table->decimal('value', 16, 4)->nullable();

            $table->index(['name', 'period', 'starts_at']);
        });

        Schema::create('metric_builds', function (Blueprint $table) {
            $table->id();
            // The lab day the build ran on: figures cover complete days, weeks and months before it.
            $table->date('as_of');
            $table->dateTime('started_at');
            $table->dateTime('finished_at');
            $table->decimal('seconds', 8, 2);
            $table->unsignedInteger('rows');
            // Who pressed "Wipe and recompute" (empty when run from the command line).
            $table->unsignedInteger('user_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('metric_builds');
        Schema::dropIfExists('metrics');
    }
};
