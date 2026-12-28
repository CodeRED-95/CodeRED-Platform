<?php

declare(strict_types=1);

use App\Modules\ShalomRecordar\Support\ClaveCipher;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cifra las claves ya sincronizadas y quita la copia que quedaba en `payload`.
 *
 * No borra registros. Se puede repetir: solo toca los que aún no están cifrados.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shalom_recordar_records')) {
            return;
        }

        DB::table('shalom_recordar_records')
            ->select(['id', 'value', 'record_hash'])
            ->whereRaw(ClaveCipher::FIELD_SQL)
            ->where('value', 'not like', ClaveCipher::PREFIX.'%')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('shalom_recordar_records')->where('id', $row->id)->update([
                        'value' => ClaveCipher::encrypt((string) $row->value),
                        'record_hash' => ClaveCipher::protectHash((string) $row->record_hash),
                        'payload' => DB::raw("payload - 'value'"),
                    ]);
                }
            });
    }

    /** El hash original no se puede recuperar; solo se devuelve el texto de la clave. */
    public function down(): void
    {
        if (! Schema::hasTable('shalom_recordar_records')) {
            return;
        }

        DB::table('shalom_recordar_records')
            ->select(['id', 'value'])
            ->where('value', 'like', ClaveCipher::PREFIX.'%')
            ->whereRaw(ClaveCipher::FIELD_SQL)
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $plain = ClaveCipher::decrypt((string) $row->value);
                    if ($plain !== null) {
                        DB::table('shalom_recordar_records')->where('id', $row->id)->update(['value' => $plain]);
                    }
                }
            });
    }
};
