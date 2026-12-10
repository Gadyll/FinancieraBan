<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Elimina tablas huérfanas sin uso en el panel web:
     * - activity_log (reemplazada por audit_logs propia)
     * - password_reset_tokens y users locales (la autenticación vive en FastAPI)
     */
    public function up(): void
    {
        Schema::dropIfExists('activity_log');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');

        if (Schema::hasTable('migrations')) {
            DB::table('migrations')->whereIn('migration', [
                '2026_10_01_201745_create_activity_log_table',
                '2026_10_01_201746_add_event_column_to_activity_log_table',
                '2026_10_01_201747_add_batch_uuid_column_to_activity_log_table',
            ])->delete();
        }
    }

    public function down(): void
    {
        // Tablas huérfanas eliminadas intencionalmente; no se recrean.
    }
};
