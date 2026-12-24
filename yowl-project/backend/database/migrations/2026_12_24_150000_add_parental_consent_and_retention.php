<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Accord parental des membres mineurs et durées de conservation.
     *
     * Code du numérique du Bénin, articles 446 (accord d'un titulaire de
     * l'autorité parentale pour un mineur) et 383 et 433 (durée limitée).
     * La preuve de l'accord vit dans sa propre table : elle doit pouvoir être
     * montrée, et elle disparaît avec le compte.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_login_at')->nullable()->after('login_count');
            $table->timestamp('inactivity_warned_at')->nullable()->after('last_login_at');
        });

        // Sans date de dernière connexion connue, le compte part de
        // maintenant : personne n'est supprimé pour une colonne qui n'existait
        // pas encore.
        DB::table('users')->whereNull('last_login_at')->update(['last_login_at' => now()]);

        // Les bornes d'âge ne sont plus des réglages : un mineur s'inscrit
        // avec l'accord d'un parent, sans âge minimum ni maximum.
        DB::table('settings')->whereIn('key', ['registration.age_min', 'registration.age_max'])->delete();

        Schema::create('parental_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('guardian_email');
            // Seule l'empreinte du jeton est gardée, comme pour un mot de passe.
            $table->string('token_hash', 64)->unique();
            $table->string('status', 16)->default('pending'); // pending, granted, refused, revoked
            $table->timestamp('requested_at');
            $table->timestamp('link_expires_at');
            $table->timestamp('decided_at')->nullable();
            $table->string('decided_ip', 45)->nullable();
            $table->string('decided_user_agent', 255)->nullable();
            $table->string('text_version', 32);
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parental_consents');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['last_login_at', 'inactivity_warned_at']);
        });
    }
};
