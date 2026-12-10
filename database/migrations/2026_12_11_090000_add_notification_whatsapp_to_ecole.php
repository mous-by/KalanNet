<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Réglage par école : WhatsApp aux parents d'un élève absent à un appel d'épreuve (actif par défaut). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ecole') && !Schema::hasColumn('ecole', 'notification_whatsapp')) {
            Schema::table('ecole', function (Blueprint $table) {
                $table->boolean('notification_whatsapp')->default(true)->after('notification_email');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ecole', 'notification_whatsapp')) {
            Schema::table('ecole', function (Blueprint $table) {
                $table->dropColumn('notification_whatsapp');
            });
        }
    }
};
