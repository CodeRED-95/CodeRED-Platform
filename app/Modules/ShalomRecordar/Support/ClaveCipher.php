<?php

declare(strict_types=1);

namespace App\Modules\ShalomRecordar\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Cifrado de las claves de paquetes guardadas en `shalom_recordar_records`.
 *
 * Usa APP_KEY: si se pierde o cambia sin declarar APP_PREVIOUS_KEYS, las claves
 * guardadas no se pueden recuperar.
 */
final class ClaveCipher
{
    public const PREFIX = 'enc:v1:';

    /** Condición SQL equivalente a isClaveField(). */
    public const FIELD_SQL = "(field = 'Clave' or field like 'Clave %')";

    public static function isClaveField(string $field): bool
    {
        return $field === 'Clave' || str_starts_with($field, 'Clave ');
    }

    public static function encrypt(string $plain): string
    {
        return self::PREFIX.Crypt::encryptString($plain);
    }

    /** Devuelve null si no se puede descifrar. Un valor sin prefijo es anterior al cifrado. */
    public static function decrypt(string $stored): ?string
    {
        if (! str_starts_with($stored, self::PREFIX)) {
            return $stored;
        }

        try {
            return Crypt::decryptString(substr($stored, strlen(self::PREFIX)));
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * El hash de deduplicación incluye la clave. Son solo 10 000 combinaciones y
     * el resto de datos está en la misma fila, así que un SHA-256 simple permitiría
     * deducirla: se protege con HMAC.
     */
    public static function protectHash(string $sha256): string
    {
        return hash_hmac('sha256', $sha256, 'shalom-recordar-clave|'.config('app.key'));
    }
}
