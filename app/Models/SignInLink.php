<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A one-time link for a parent to choose their password. The school sends
 * it on WhatsApp when a child is admitted, or again later (it also works
 * as "forgot my password" for parents without email). A new link replaces
 * any older unused one.
 *
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $used_at
 */
class SignInLink extends Model
{
    use BelongsToSchool;

    public const DAYS_VALID = 14;

    protected $guarded = ['id'];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public static function issue(User $user, int $schoolId, ?int $createdBy = null): self
    {
        self::withoutSchoolScope()
            ->where('user_id', $user->id)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->update(['expires_at' => now()]);

        $token = Str::random(48);

        return self::withoutSchoolScope()->create([
            'school_id' => $schoolId,
            'user_id' => $user->id,
            'created_by' => $createdBy,
            'token' => $token,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(self::DAYS_VALID),
        ]);
    }

    /** Find a link from its token, across schools (the parent isn't signed in). */
    public static function findByToken(string $token): ?self
    {
        return self::withoutSchoolScope()->where('token_hash', hash('sha256', $token))->first();
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture();
    }

    public function url(): string
    {
        return route('sign-in-links.show', $this->token);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
