<x-layouts.public>
    @section('pageTitle', 'Soporte - Recordatorios de Shalom')
    @section('canonical', route('public.recordatorios-de-shalom.support'))
    @section('metaDescription', 'Guía de uso y solución de problemas de la extensión Recordatorios de Shalom.')
    @section('ogTitle', 'Soporte - Recordatorios de Shalom')
    @section('ogDescription', 'Guía de uso y solución de problemas de la extensión Recordatorios de Shalom.')
    @section('ogUrl', route('public.recordatorios-de-shalom.support'))

    <div class="mx-auto w-full max-w-3xl px-5 py-10 leading-relaxed [&_a]:text-blue-400 [&_h2]:mb-2 [&_h2]:mt-8 [&_h2]:text-xl [&_h2]:font-semibold [&_h3]:mt-4 [&_h3]:font-semibold [&_li]:mt-1 [&_ol]:list-decimal [&_ol]:pl-6 [&_p]:mt-2 [&_ul]:mt-2 [&_ul]:list-disc [&_ul]:pl-6">
        <header class="text-center">
            <h1 class="text-3xl font-bold">Soporte de "Recordatorios de Shalom"</h1>
            <p>Guía de uso, solución de problemas y contacto.</p>
        </header>

        <section>
            <h2>1. Primeros pasos</h2>
            <ol>
                <li>Instale la extensión y ábrala desde la barra de Chrome.</li>
                <li>Lea el aviso de datos y pulse <strong>Acepto</strong>. Hasta entonces no se guarda nada.</li>
                <li>Inicie sesión con su cuenta de {{ $legalName }}.</li>
                <li>Recargue las pestañas de Shalom que ya tuviera abiertas y trabaje con normalidad.</li>
            </ol>
        </section>

        <section>
            <h2>2. Dónde ver las claves</h2>
            <p>
                Las que aún no se han sincronizado aparecen en la extensión. Las demás están en {{ $legalName }}, en
                <strong>Agencias → Claves de paquetes</strong>, donde puede buscarlas por orden, documento o fecha.
            </p>
        </section>

        <section>
            <h2>3. Problemas frecuentes</h2>

            <h3>El icono muestra un signo de exclamación</h3>
            <p>Falta aceptar el aviso de datos. Abra la extensión y pulse <strong>Acepto</strong>.</p>

            <h3>No se guardó una clave</h3>
            <p>
                Las claves con dígitos iguales (7777) o consecutivos (1234, 4321) no se guardan. Si no es el caso, recargue la
                pestaña de Shalom y compruebe que la extensión está activa.
            </p>

            <h3>No se sincroniza</h3>
            <p>
                Compruebe su conexión y que la sesión siga iniciada. Las claves se conservan en el navegador y se vuelven a
                enviar. Si Chrome estaba cerrado a las 8:00, se sincronizan al abrirlo.
            </p>
        </section>

        <section>
            <h2>4. Contacto</h2>
            <p>
                Escríbanos a <!--email_off--><a href="mailto:{{ $supportEmail }}">{{ $supportEmail }}</a><!--/email_off--> indicando la versión de la extensión y qué ocurrió.
                No envíe claves de paquetes ni su contraseña.
            </p>
        </section>

        <footer class="mt-8 text-center">
            <a href="{{ route('public.recordatorios-de-shalom.privacy') }}" class="text-blue-400 hover:underline">Política de Privacidad</a>
            |
            <a href="{{ config('app.url') }}" class="text-blue-400 hover:underline">Volver a {{ $legalName }}</a>
        </footer>
    </div>
</x-layouts.public>
