<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The watchdog: a record of who looked at other members' information, when and why. It is separate
 * from the audit log, which records changes. Entries are only ever added: each one carries the hash
 * of the one before it, so a changed or removed entry can be detected (php artisan watchdog:verify).
 *
 * Also gives the Board (the role named BoD, where it exists) the permission to read the watchdog.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watchdog_entries', function (Blueprint $table) {
            $table->id();
            $table->dateTime('created_at')->index();
            $table->unsignedInteger('user_id')->nullable()->index();  // who looked
            $table->text('actor_roles');                               // their role names at the time
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('action', 40);                              // e.g. report.run, report.export
            $table->string('subject', 80);                             // e.g. member-activity
            $table->text('filters');                                   // JSON, exactly as hashed
            $table->text('targets');                                   // JSON list of member ids looked up
            $table->unsignedInteger('row_count')->nullable();
            $table->string('reason_category', 40)->nullable();
            $table->text('reason')->nullable();
            $table->char('prev_hash', 64);
            $table->char('hash', 64)->unique();
        });

        // The members each entry looked up, one row each, so "how often was this member looked up"
        // is a simple query (for the targeting alerts).
        Schema::create('watchdog_targets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('watchdog_entry_id')->index();
            $table->unsignedInteger('user_id');
            $table->dateTime('created_at');
            $table->index(['user_id', 'created_at']);
        });

        // One row: the hash of the newest entry and how many there are. Writers lock it, so entries
        // are chained one after another; a missing last entry shows up as a mismatch here.
        Schema::create('watchdog_chain', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->char('head_hash', 64);
            $table->unsignedBigInteger('entries');
            $table->dateTime('updated_at')->nullable();
        });
        DB::table('watchdog_chain')->insert(['id' => 1, 'head_hash' => str_repeat('0', 64), 'entries' => 0, 'updated_at' => null]);

        $board = DB::table('roles')->where('name', 'BoD')->value('id');
        if ($board !== null && ! DB::table('role_permissions')->where(['role_id' => $board, 'object' => 'watchdog', 'operation' => 'view'])->exists()) {
            DB::table('role_permissions')->insert(['role_id' => $board, 'object' => 'watchdog', 'operation' => 'view', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('watchdog_chain');
        Schema::dropIfExists('watchdog_targets');
        Schema::dropIfExists('watchdog_entries');
        DB::table('role_permissions')->where(['object' => 'watchdog', 'operation' => 'view'])->delete();
    }
};
