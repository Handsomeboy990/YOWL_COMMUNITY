<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * L'accord d'un parent pour le compte d'un membre mineur.
 *
 * Code du numérique, article 446 : le traitement des données d'un mineur
 * passe par l'accord d'un titulaire de l'autorité parentale. La ligne garde
 * la preuve : à quelle adresse la demande est partie, quand le parent a
 * répondu, depuis quelle adresse IP et sur quelle version du texte.
 */
class ParentalConsent extends Model
{
    public const PENDING = 'pending';

    public const GRANTED = 'granted';

    public const REFUSED = 'refused';

    public const REVOKED = 'revoked';

    /**
     * Version du texte que le parent lit avant de répondre. Elle change quand
     * ce texte change, pour savoir ce qui a été accepté.
     */
    public const TEXT_VERSION = '2026-12-24';

    /** Jours pendant lesquels le lien envoyé au parent reste valable. */
    public const LINK_DAYS = 7;

    /** Jours après lesquels un compte sans réponse est supprimé. */
    public const WAIT_DAYS = 30;

    protected $fillable = [
        'user_id',
        'guardian_email',
        'token_hash',
        'status',
        'requested_at',
        'link_expires_at',
        'decided_at',
        'decided_ip',
        'decided_user_agent',
        'text_version',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'link_expires_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Crée une demande et renvoie le jeton en clair, le seul moment où il
     * existe : il part dans l'email du parent.
     *
     * @return array{0: self, 1: string}
     */
    public static function request(User $user, string $guardianEmail): array
    {
        $token = Str::random(48);
        $consent = self::create([
            'user_id' => $user->id,
            'guardian_email' => mb_strtolower(trim($guardianEmail)),
            'token_hash' => self::hashToken($token),
            'status' => self::PENDING,
            'requested_at' => now(),
            'link_expires_at' => now()->addDays(self::LINK_DAYS),
            'text_version' => self::TEXT_VERSION,
        ]);

        return [$consent, $token];
    }

    public static function findByToken(string $token): ?self
    {
        return self::where('token_hash', self::hashToken($token))->first();
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function isGranted(): bool
    {
        return $this->status === self::GRANTED;
    }
}
