<?php

namespace App\Models;

use App\Support\Settings;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    use HasRoles;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'username',
        'fullname',
        'email',
        'password',
        'picture',
        'birthdate',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'email_verification_code',
        'email_verification_expires_at',
        'email_verification_attempts',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'birthdate' => 'date',
            'email_verification_expires_at' => 'datetime',
            'email_verification_attempts' => 'integer',
            'is_active' => 'boolean',
            'digest_optin' => 'boolean',
            'email_optout' => 'boolean',
            'digest_sent_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'last_login_at' => 'datetime',
            'inactivity_warned_at' => 'datetime',
        ];
    }

    /**
     * Get the reviews for the user.
     */
    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    /**
     * Get the review reactions (likes/dislikes) for the user.
     */
    public function reviewReactions()
    {
        return $this->hasMany(ReviewReaction::class);
    }

    /**
     * Get the comments for the user.
     */
    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * Members this user follows.
     */
    public function followedUsers()
    {
        return $this->morphedByMany(User::class, 'followable', 'follows')->withTimestamps();
    }

    /**
     * Tags this user follows.
     */
    public function followedTags()
    {
        return $this->morphedByMany(Tag::class, 'followable', 'follows')->withTimestamps();
    }

    /**
     * Members following this user.
     */
    public function followers()
    {
        return $this->belongsToMany(User::class, 'follows', 'followable_id', 'user_id')
            ->where('follows.followable_type', self::class)
            ->withTimestamps();
    }

    /**
     * Browser push subscriptions registered by this user.
     */
    public function pushSubscriptions()
    {
        return $this->hasMany(PushSubscription::class);
    }

    public function parentalConsents()
    {
        return $this->hasMany(ParentalConsent::class);
    }

    /**
     * Âge de la majorité au Bénin, et seuil de l'accord parental retenu pour
     * YOWL : en dessous, un parent doit accepter le compte.
     */
    public const MAJORITY_AGE = 18;

    public function isMinor(): bool
    {
        return $this->birthdate !== null && $this->birthdate->copy()->addYears(self::MAJORITY_AGE)->isFuture();
    }

    public function latestParentalConsent(): ?ParentalConsent
    {
        return $this->parentalConsents()->latest('id')->first();
    }

    /**
     * Un mineur sans accord parental peut lire, pas publier.
     */
    public function awaitsParentalConsent(): bool
    {
        if (! $this->isMinor()) {
            return false;
        }

        return ! $this->parentalConsents()->where('status', ParentalConsent::GRANTED)->exists();
    }

    /**
     * An account whose personal data has been erased on request.
     */
    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }

    /**
     * Get all activities (reviews and comments) for the user.
     */
    public function activity()
    {
        $reviews = $this->reviews()->get();
        $comments = $this->comments()->get();
        $reactions = $this->reviewReactions()->get();

        return $reviews
            ->concat($comments)
            ->concat($reactions)
            ->sortByDesc(function ($item) {
                return $item->created_at;
            })
            ->values();
    }

    /**
     * Où en est ce compte vis-à-vis de la vérification d'adresse.
     *
     * Calculé ici, et non dans chaque contrôleur : la connexion et la lecture
     * du compte courant doivent renvoyer le même décompte, sinon le rappel
     * affiché change de chiffre au rechargement de la page.
     *
     * @return array{verifie: bool, restant: int, seuil: int}
     */
    public function etatDeVerification(): array
    {
        $seuil = (int) (Settings::get('registration.verification_grace') ?? 0);
        $verifie = $this->email_verified_at !== null;

        return [
            'verifie' => $verifie,
            'restant' => $verifie ? 0 : max(0, $seuil - (int) $this->login_count),
            'seuil' => $seuil,
        ];
    }

    /**
     * Wrong guesses allowed on one code before it is thrown away.
     */
    public const VERIFICATION_MAX_ATTEMPTS = 5;

    /**
     * Issue a new six digit code, keep only its hash, and return the code so
     * the caller can send it. The counter of wrong guesses starts again.
     */
    public function issueVerificationCode(): string
    {
        $code = (string) random_int(100000, 999999);

        $this->forceFill([
            'email_verification_code' => Hash::make($code),
            'email_verification_expires_at' => now()->addMinutes(15),
            'email_verification_attempts' => 0,
        ])->save();

        return $code;
    }

    /**
     * Check a code against the stored hash.
     *
     * Every wrong guess is counted on the account, not on the address it came
     * from, so changing IP buys nothing. At the limit the code is dropped and
     * a new one has to be requested.
     *
     * @return 'valid'|'invalid'|'expired'|'exhausted'|'none'
     */
    public function checkVerificationCode(string $code): string
    {
        if (! $this->email_verification_code || ! $this->email_verification_expires_at) {
            return 'none';
        }

        if ($this->email_verification_expires_at->isPast()) {
            return 'expired';
        }

        if ($this->email_verification_attempts >= self::VERIFICATION_MAX_ATTEMPTS) {
            return 'exhausted';
        }

        try {
            $matches = Hash::check($code, $this->email_verification_code);
        } catch (\RuntimeException) {
            // A code stored in clear before the hashing was introduced.
            $matches = false;
        }

        if ($matches) {
            return 'valid';
        }

        $attempts = $this->email_verification_attempts + 1;
        $this->forceFill(['email_verification_attempts' => $attempts])->save();

        if ($attempts >= self::VERIFICATION_MAX_ATTEMPTS) {
            $this->forceFill([
                'email_verification_code' => null,
                'email_verification_expires_at' => null,
            ])->save();

            return 'exhausted';
        }

        return 'invalid';
    }
}
