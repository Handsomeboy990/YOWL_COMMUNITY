<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le code de vérification d'adresse est désormais haché, et ses essais sont
 * comptés par compte.
 *
 * La colonne passe de 6 à 255 caractères pour recevoir l'empreinte. Un code
 * encore en clair au moment du déploiement ne sera plus reconnu : il expire
 * de toute façon en quinze minutes, et se redemande en un clic.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email_verification_code', 255)->nullable()->change();
            $table->unsignedTinyInteger('email_verification_attempts')->default(0)->after('email_verification_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('email_verification_attempts');
        });

        // Une empreinte ne tient pas dans 6 caractères : on vide les codes en
        // cours plutôt que de les tronquer.
        DB::table('users')->update(['email_verification_code' => null]);

        Schema::table('users', function (Blueprint $table) {
            $table->string('email_verification_code', 6)->nullable()->change();
        });
    }
};
