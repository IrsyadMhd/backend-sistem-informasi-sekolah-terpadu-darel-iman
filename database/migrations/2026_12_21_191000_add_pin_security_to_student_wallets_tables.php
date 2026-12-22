<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('student_wallets')) {
            Schema::table('student_wallets', function (Blueprint $table) {
                if (! Schema::hasColumn('student_wallets', 'pin_hash')) {
                    $table->string('pin_hash', 255)->nullable()->after('frozen_reason');
                }
                if (! Schema::hasColumn('student_wallets', 'pin_set_at')) {
                    $table->timestamp('pin_set_at')->nullable()->after('pin_hash');
                }
                if (! Schema::hasColumn('student_wallets', 'pin_failed_attempts')) {
                    $table->unsignedTinyInteger('pin_failed_attempts')->default(0)->after('pin_set_at');
                }
                if (! Schema::hasColumn('student_wallets', 'pin_locked_until')) {
                    $table->timestamp('pin_locked_until')->nullable()->after('pin_failed_attempts');
                }
                if (! Schema::hasColumn('student_wallets', 'pin_required_override')) {
                    $table->boolean('pin_required_override')->nullable()->after('pin_locked_until');
                }
            });
        }

        if (Schema::hasTable('unit_wallet_settings')) {
            Schema::table('unit_wallet_settings', function (Blueprint $table) {
                if (! Schema::hasColumn('unit_wallet_settings', 'require_pin')) {
                    $table->boolean('require_pin')->default(true)->after('allow_parent_limit_request');
                }
                if (! Schema::hasColumn('unit_wallet_settings', 'pin_free_max_amount')) {
                    $table->unsignedInteger('pin_free_max_amount')->default(0)->after('require_pin');
                }
                if (! Schema::hasColumn('unit_wallet_settings', 'max_pin_attempts')) {
                    $table->unsignedTinyInteger('max_pin_attempts')->default(5)->after('pin_free_max_amount');
                }
                if (! Schema::hasColumn('unit_wallet_settings', 'pin_lock_minutes')) {
                    $table->unsignedSmallInteger('pin_lock_minutes')->default(15)->after('max_pin_attempts');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('student_wallets')) {
            Schema::table('student_wallets', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    'pin_hash',
                    'pin_set_at',
                    'pin_failed_attempts',
                    'pin_locked_until',
                    'pin_required_override',
                ], fn ($col) => Schema::hasColumn('student_wallets', $col)));
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('unit_wallet_settings')) {
            Schema::table('unit_wallet_settings', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    'require_pin',
                    'pin_free_max_amount',
                    'max_pin_attempts',
                    'pin_lock_minutes',
                ], fn ($col) => Schema::hasColumn('unit_wallet_settings', $col)));
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};

