<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * Páginas legales de la extensión "Recordatorios de Shalom". Chrome Web Store exige que la
 * de privacidad responda 200 sin autenticación, y que coincida con lo que hace el
 * código: si cambia qué guarda la extensión, hay que actualizarla también.
 */
class RecordatoriosShalomLegalController extends Controller
{
    public function privacy(): View
    {
        return view('public.recordatorios-de-shalom.privacy', [
            'legalName' => config('codered.legal_name'),
            'legalCountry' => config('codered.legal_country'),
            'supportEmail' => config('codered.support_email'),
            'privacyUpdatedAt' => config('codered.recordatorios_shalom_privacy_updated_at'),
        ]);
    }

    public function support(): View
    {
        return view('public.recordatorios-de-shalom.support', [
            'legalName' => config('codered.legal_name'),
            'supportEmail' => config('codered.support_email'),
        ]);
    }
}
