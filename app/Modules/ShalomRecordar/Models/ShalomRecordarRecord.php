<?php

declare(strict_types=1);

namespace App\Modules\ShalomRecordar\Models;

use App\Models\User;
use App\Modules\ShalomRecordar\Support\ClaveCipher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class ShalomRecordarRecord extends Model
{
    protected $table = 'shalom_recordar_records';

    protected $fillable = [
        'user_id',
        'installation_id',
        'installation_uuid',
        'external_record_id',
        'record_hash',
        'field',
        'value',
        'recorded_at',
        'sync_batch_id',
        'sync_cursor',
        'payload',
    ];

    protected $casts = [
        'recorded_at' => 'datetime',
        'payload' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Se cifra al guardar y no en un mutador: el resultado no depende del
        // orden en que se asignen `field` y `value`.
        static::saving(function (self $record): void {
            if ($record->isClave() && $record->isDirty('value')) {
                $record->attributes['value'] = ClaveCipher::encrypt((string) $record->attributes['value']);
                $record->payload = is_array($record->payload) ? array_diff_key($record->payload, ['value' => true]) : null;
            }
        });
    }

    /**
     * Texto legible del valor; null si la clave no se puede descifrar.
     *
     * @return Attribute<string|null, never>
     */
    protected function value(): Attribute
    {
        return new Attribute(get: fn (?string $stored): ?string => $this->isClave() ? ClaveCipher::decrypt((string) $stored) : $stored);
    }

    public function isClave(): bool
    {
        return ClaveCipher::isClaveField((string) ($this->attributes['field'] ?? ''));
    }

    /** Número de orden de `Clave OS 110000001 Dest. 12345678`. */
    public function orderNumber(): ?string
    {
        return preg_match('/^Clave OS (\d{8,9})\b/', (string) $this->field, $match) === 1 ? $match[1] : null;
    }

    public function recipientDocument(): ?string
    {
        return preg_match('/^Clave .*?Dest\. ([A-Z0-9]+)$/i', (string) $this->field, $match) === 1 ? $match[1] : null;
    }

    public function scopeClaves(Builder $query): void
    {
        $query->whereRaw(ClaveCipher::FIELD_SQL);
    }

    /** Busca en campo y valor. El valor cifrado se excluye: solo daría coincidencias falsas. */
    public function scopeMatching(Builder $query, string $term): void
    {
        $query->where(function (Builder $sub) use ($term): void {
            $sub->where('field', 'like', '%'.$term.'%')
                ->orWhere(fn (Builder $value) => $value
                    ->where('value', 'like', '%'.$term.'%')
                    ->whereRaw('not '.ClaveCipher::FIELD_SQL));
        });
    }

    /** Registros de un día (Y-m-d) en hora de Lima, que es la que muestra el panel. Una fecha no válida no filtra. */
    public function scopeOnDay(Builder $query, string $date): void
    {
        if (! Carbon::hasFormat($date, 'Y-m-d')) {
            return;
        }

        $day = Carbon::createFromFormat('!Y-m-d', $date, 'America/Lima');
        $query->where('recorded_at', '>=', $day->toIso8601String())
            ->where('recorded_at', '<', $day->copy()->addDay()->toIso8601String());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(ShalomRecordarInstallation::class, 'installation_id');
    }
}
