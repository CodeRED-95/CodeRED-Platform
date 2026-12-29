<?php

namespace App\Models;

use Database\Factories\ApiTokenFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\PersonalAccessToken;

class ApiToken extends PersonalAccessToken
{
    /** @use HasFactory<ApiTokenFactory> */
    use HasFactory;

    protected $table = 'personal_access_tokens';

    protected $fillable = ['name', 'description', 'token', 'abilities', 'expires_at', 'revoked_at', 'created_by'];

    protected function casts(): array
    {
        return ['abilities' => 'json', 'last_used_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /**
     * Sanctum acepta el token con y sin el prefijo `id|`. La revocación se
     * comprueba aquí para que valga en ambos formatos.
     */
    public static function findToken($token): ?static
    {
        $found = parent::findToken($token);

        return $found instanceof static && $found->revoked_at === null ? $found : null;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function requestLogs(): HasMany
    {
        return $this->hasMany(ApiRequestLog::class, 'token_id');
    }
}
