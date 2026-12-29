<x-layouts.public>
    @section('pageTitle', 'Política de Privacidad - Recordatorios de Shalom')
    @section('canonical', route('public.recordatorios-de-shalom.privacy'))
    @section('metaDescription', 'Qué datos trata la extensión Recordatorios de Shalom, para qué se usan, dónde se guardan y cómo pedir su eliminación.')
    @section('ogTitle', 'Política de Privacidad - Recordatorios de Shalom')
    @section('ogDescription', 'Qué datos trata la extensión Recordatorios de Shalom, para qué se usan, dónde se guardan y cómo pedir su eliminación.')
    @section('ogUrl', route('public.recordatorios-de-shalom.privacy'))

    <div class="mx-auto w-full max-w-3xl px-5 py-10 leading-relaxed [&_a]:text-blue-400 [&_h2]:mb-2 [&_h2]:mt-8 [&_h2]:text-xl [&_h2]:font-semibold [&_h3]:mt-4 [&_h3]:font-semibold [&_li]:mt-1 [&_ol]:list-decimal [&_ol]:pl-6 [&_p]:mt-2 [&_ul]:mt-2 [&_ul]:list-disc [&_ul]:pl-6">
        <header class="text-center">
            <h1 class="text-3xl font-bold">Política de Privacidad de la extensión "Recordatorios de Shalom"</h1>
            <p class="text-sm text-gray-400">Última actualización: {{ $privacyUpdatedAt }}</p>
        </header>

        <section>
            <h2>1. Quiénes somos y qué hace la extensión</h2>
            <p>
                <strong>{{ $legalName }}</strong>, con operaciones en {{ $legalCountry }}, es responsable de la extensión de
                Google Chrome <strong>"Recordatorios de Shalom"</strong>. Está pensada para el personal de agencias que ya trabaja con
                el sistema Shalom Control y tiene una cuenta de {{ $legalName }}.
            </p>
            <p>
                Su única finalidad es <strong>guardar la clave de 4 dígitos que la agencia asigna a cada paquete</strong>,
                para poder consultarla si se olvida. No es un producto oficial de Shalom.
            </p>
        </section>

        <section>
            <h2>2. Consentimiento</h2>
            <p>
                Al abrirla por primera vez, la extensión explica qué guarda y para qué, y pide aceptarlo.
                <strong>Hasta entonces no lee ni guarda ninguna clave.</strong>
            </p>
        </section>

        <section>
            <h2>3. Qué datos trata</h2>
            <p>
                Al confirmar la clave en la pantalla de impresión de guía de <code>sysnewos.shalomcontrol.com</code>:
            </p>
            <ul>
                <li><strong>Clave del paquete</strong> (4 dígitos). No guarda las formadas por dígitos iguales o consecutivos.</li>
                <li><strong>Número de orden</strong> de servicio.</li>
                <li><strong>Número de documento del destinatario</strong> (DNI, Carné de Extranjería, RUC u otro).</li>
                <li><strong>Fecha y hora.</strong></li>
            </ul>
            <p>Para iniciar sesión y sincronizar:</p>
            <ul>
                <li><strong>Correo y contraseña</strong> de su cuenta de {{ $legalName }}. La contraseña se envía por HTTPS solo al iniciar sesión y la extensión <strong>no la guarda</strong>.</li>
                <li><strong>Nombre y correo</strong> de la cuenta, y un token de sesión que devuelve el servidor.</li>
                <li><strong>Identificador aleatorio de la instalación</strong> y versión de la extensión.</li>
                <li><strong>Registros técnicos del servidor</strong>, como la dirección IP, el navegador y la fecha de las peticiones.</li>
            </ul>
            <p>
                No recopila historial de navegación, contenido de otras páginas, ubicación, datos de salud ni datos de pago.
                No registra pulsaciones de teclado: lee la clave una sola vez, al confirmarla.
            </p>
        </section>

        <section>
            <h2>4. Para qué se usan</h2>
            <ul>
                <li>Consultar la clave de un paquete por orden, documento o fecha.</li>
                <li>Identificar su cuenta y sincronizar las claves con ella.</li>
                <li>Mantener la seguridad del servicio y resolver errores.</li>
            </ul>
            <p>No se usan para ningún otro fin.</p>
        </section>

        <section>
            <h2>5. Dónde se guardan y cómo se protegen</h2>
            <ul>
                <li>
                    <strong>En su navegador:</strong> las claves pendientes de sincronizar, el token y los datos de la cuenta,
                    cifrados con AES-256-GCM. Cada clave se borra del navegador cuando el servidor confirma que la recibió.
                    Quien use ese mismo perfil de Chrome puede ver las pendientes desde la extensión.
                </li>
                <li>
                    <strong>En los servidores de {{ $legalName }}:</strong> se envían por HTTPS cada día a las 8:00 (hora de
                    Perú) o al pulsar <em>Sincronizar</em>. La clave del paquete se guarda cifrada; el número de orden, el
                    documento y la fecha se guardan sin ese cifrado adicional para poder buscarlos.
                </li>
                <li>
                    <strong>Acceso:</strong> puede verlos el usuario que los sincronizó y el personal autorizado mediante
                    permisos. Las claves aparecen ocultas y cada vez que alguien muestra una queda registrado.
                </li>
            </ul>
        </section>

        <section>
            <h2>6. Con quién se comparten</h2>
            <ul>
                <li><strong>No vendemos ni cedemos los datos a terceros.</strong></li>
                <li>No se usan para publicidad, para crear perfiles, ni para determinar solvencia o conceder préstamos.</li>
                <li>
                    Solo pueden intervenir proveedores técnicos necesarios para operar el servicio, o las autoridades cuando
                    exista una obligación legal.
                </li>
            </ul>
        </section>

        <section>
            <h2>7. Uso limitado</h2>
            <p>
                El uso de la información que obtiene la extensión cumple la
                <a href="https://developer.chrome.com/docs/webstore/program-policies/limited-use" target="_blank" rel="noopener noreferrer">Política de Datos de Usuario de Chrome Web Store</a>,
                incluidos los requisitos de uso limitado.
            </p>
        </section>

        <section>
            <h2>8. Cuánto tiempo se conservan</h2>
            <p>
                En el navegador, hasta que se sincronizan o se desinstala la extensión. En el servidor se conservan mientras
                sean necesarios para consultar las claves; no se borran automáticamente. Puede pedir su eliminación en
                cualquier momento. Las copias de seguridad pueden conservarlos un tiempo adicional.
            </p>
        </section>

        <section>
            <h2>9. Sus derechos</h2>
            <p>
                Puede solicitar acceso, corrección o eliminación de sus datos, también si es el destinatario de un paquete,
                escribiendo a <!--email_off--><a href="mailto:{{ $supportEmail }}">{{ $supportEmail }}</a><!--/email_off-->. Atendemos las solicitudes conforme a la normativa de protección de datos
                personales de {{ $legalCountry }}.
            </p>
            <p>
                Para dejar de compartir datos, cierre sesión y desactive o desinstale la extensión. Cerrar sesión revoca el
                token, pero no borra las claves pendientes del navegador; desinstalarla sí.
            </p>
        </section>

        <section>
            <h2>10. Cambios en esta política</h2>
            <p>
                Los cambios se publican en esta página con su fecha. Si cambia qué datos se guardan o para qué, la extensión
                volverá a pedir su aceptación.
            </p>
        </section>

        <footer class="mt-8 text-center">
            <a href="{{ route('public.recordatorios-de-shalom.support') }}" class="text-blue-400 hover:underline">Ir a Soporte</a>
            |
            <a href="{{ config('app.url') }}" class="text-blue-400 hover:underline">Volver a {{ $legalName }}</a>
        </footer>
    </div>
</x-layouts.public>
