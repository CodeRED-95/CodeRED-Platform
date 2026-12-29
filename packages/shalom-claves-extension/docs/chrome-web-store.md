# Chrome Web Store: envío de Recordatorios de Shalom 0.5.0

Todo lo que pide el panel, listo para copiar. Requisitos revisados el 28/12/2026 en developer.chrome.com.

> **Antes de enviar:** `https://platform.codered.lat/privacy/recordatorios-de-shalom` debe abrir en una ventana de
> incógnito. Si no responde, Google rechaza el envío ("Purple Nickel", como pasó con Shalom Recordar 2.9.8).

## Archivos

| Qué | Dónde |
| --- | --- |
| Paquete para subir | `release/shalom-claves-extension-0.5.0.zip` (se genera con `npm run package`) |
| Icono de la tienda, 128×128 | `icon128.png` |
| Capturas, 1280×800 | `docs/store/1-…`, `2-…` y `3-…` (datos inventados) |
| Imagen promocional pequeña, 440×280 | `docs/store/promo-440x280.png` |

La imagen de 1400×560 es opcional y no se incluye.

## Pasos

1. Entra en <https://chrome.google.com/webstore/devconsole> con la cuenta que publicó Registro de Actividad Shalom.
2. Pulsa **Nuevo elemento** y sube el ZIP. Es una extensión nueva: no la subas como versión de otra.
3. Rellena **Ficha de Play Store**, **Privacidad**, **Distribución** e **Instrucciones de prueba** con los textos de abajo.
4. Guarda el borrador, revisa la vista previa y pulsa **Enviar a revisión**.
5. Cuando la aprueben, instálala desde la tienda y quita la que cargaste a mano. Antes, sincroniza: las claves
   pendientes no pasan de una a otra. Tendrás que aceptar el aviso e iniciar sesión de nuevo.

## Ficha

**Nombre** (sale del manifiesto)

```
Recordatorios de Shalom
```

**Resumen** (sale del manifiesto; 99 de 132 caracteres)

```
Guarda con fecha y hora las claves de paquetes de tu agencia y las sincroniza con CodeRED Platform.
```

**Descripción**

```
Recordatorios de Shalom guarda la clave de 4 dígitos que tu agencia asigna a cada paquete en Shalom Control, para que puedas consultarla si el cliente la pide y nadie la recuerda.

CÓMO FUNCIONA
1. Abre la extensión, lee qué datos guarda y acéptalo.
2. Inicia sesión con tu cuenta de CodeRED Platform.
3. Trabaja con normalidad. Al confirmar la clave en la pantalla de impresión de guía, se guarda sola.

QUÉ GUARDA
• La clave, el número de orden, el documento del destinatario, el día y la hora.
• No guarda claves con dígitos iguales (7777) ni consecutivos (1234).

SINCRONIZACIÓN
• Cada día a las 8:00 (hora de Perú) o cuando pulses Sincronizar.
• Cada clave se borra del navegador cuando CodeRED Platform confirma que la recibió. Si algo falla, se conserva y se vuelve a enviar.
• Después puedes buscarla en CodeRED Platform por orden, documento o fecha.

PRIVACIDAD
• No lee ni guarda nada hasta que aceptas el aviso.
• Solo lee la pantalla de Shalom donde se confirma la clave.
• Las claves aparecen ocultas hasta que pulsas Mostrar.
• Los datos se guardan cifrados en el navegador y se envían por HTTPS.
• No se venden ni se usan para publicidad.

REQUISITOS
Necesitas acceso a Shalom Control y una cuenta de CodeRED Platform. Es una herramienta para personal de agencias.

No es un producto oficial de Shalom.
```

| Campo | Valor |
| --- | --- |
| Categoría | Herramientas (dentro de Productividad). Si el panel usa otro nombre, elige la más parecida. |
| Idioma | Español (Latinoamérica), o Español si no aparece |
| URL de la página principal | `https://platform.codered.lat` |
| URL de asistencia | `https://platform.codered.lat/support/recordatorios-de-shalom` |
| Contenido para adultos | No |

## Privacidad

**Propósito único**

```
Guardar la clave de 4 dígitos que una agencia asigna a cada paquete al confirmarla en Shalom Control, junto con su orden, el documento del destinatario y la hora, para que la agencia pueda consultarla después en su cuenta de CodeRED Platform.
```

**Justificación de `storage`**

```
Guarda en el navegador, cifradas, las claves que aún no se han sincronizado, el token de sesión y los datos de la cuenta. También guarda si el usuario aceptó el aviso de datos, el identificador de la instalación y la fecha de la última sincronización.
```

**Justificación de `alarms`**

```
Programa la sincronización automática diaria de las 8:00 (hora de Perú) y un reintento a los 30 minutos si falla. No se usa para nada más.
```

**Justificación de permisos de host** (un solo campo para los dos sitios)

```
https://platform.codered.lat/* es el servidor propio de la extensión: ahí inicia sesión el usuario y se envían las claves. Es el único servidor con el que se comunica.

https://sysnewos.shalomcontrol.com/* es la aplicación donde el personal confirma la clave del paquete. El script lee la clave solo al enviar el formulario de la ruta /service-order/print-preview, junto con el número de orden y el documento del destinatario de esa misma orden. Se declara todo el sitio porque la aplicación cambia de pantalla sin recargar la página: si se declarara solo esa ruta, el script no estaría cargado al llegar a ella. En las demás rutas no lee nada. Tampoco modifica la página.
```

**¿Usas código remoto?** No. Todo el código va en el paquete; del servidor solo se reciben datos JSON.

**URL de la política de privacidad**

```
https://platform.codered.lat/privacy/recordatorios-de-shalom
```

### Uso de datos: qué casillas marcar

| Categoría | ¿Marcar? | Por qué |
| --- | --- | --- |
| Información de identificación personal | **Sí** | Documento del destinatario; nombre y correo de la cuenta |
| Información de autenticación | **Sí** | Correo y contraseña al iniciar sesión, token y clave del paquete |
| Contenido del sitio web | **Sí** | Número de orden, documento y clave se leen de la página de Shalom |
| Actividad del usuario | No | No registra clics, desplazamiento ni pulsaciones; lee la clave una vez, al enviar el formulario |
| Salud, finanzas y pagos, comunicaciones personales, ubicación, historial web | No | No los trata |
| Otros datos del usuario (categoría que Google añade en enero de 2027) | **Sí**, si aparece | Texto de abajo |

Google puede ver el caso de forma distinta. Si pide marcar "Actividad del usuario", márcala: es preferible declarar de más.

```
Identificador aleatorio de la instalación y versión de la extensión, para asociar las claves a su cuenta y diagnosticar errores. El servidor registra datos técnicos de las peticiones, como la dirección IP.
```

### Certificaciones

Las tres se pueden marcar, porque coinciden con lo que hace el código y dice la política:

- No se venden ni transfieren datos a terceros fuera de los casos aprobados.
- No se usan para fines ajenos al propósito único.
- No se usan para determinar solvencia ni para préstamos.

## Distribución

| Campo | Valor recomendado |
| --- | --- |
| Pagos | Gratis, sin compras |
| Visibilidad | **No listada**: solo la instala quien tenga el enlace. Pasa la misma revisión que una pública. |
| Regiones | Perú |

## Instrucciones de prueba

La extensión pide cuenta, así que conviene dar una a los revisores. Créala en CodeRED Platform solo para esto, con el
rol más básico y sin datos reales, y desactívala al terminar la revisión. Escribe la contraseña directamente en el
panel, nunca en este archivo: el repositorio es público.

```
User: [test account email]
Password: [test account password]

1. Click the extension icon, read the data notice and click "Acepto" (Accept).
2. Sign in with the account above. The popup shows the sync status and any pending keys.
3. "Sincronizar" sends pending keys to the user's CodeRED Platform account and then removes them from the browser. With no pending keys it reports "No hay claves nuevas para sincronizar".
4. "Buscar claves en CodeRED Platform" opens the page where synced keys can be searched.

Keys are captured only when the user submits the package key form at https://sysnewos.shalomcontrol.com/service-order/print-preview. That site is a private system for Shalom agency staff and we cannot provide access to it. The screenshots show the extension with captured sample data.

The extension does nothing on that site until the data notice is accepted. It never fills in, submits or changes the page.
```

## Qué puede preguntar la revisión

- **Nombre e icono.** "Shalom" es una marca ajena y el icono es una S blanca sobre rojo. La ficha aclara que no es un
  producto oficial, pero Google o Shalom pueden pedir cambiarlos.
- **Documento del destinatario.** Es un dato personal de alguien que no usa la extensión. Está declarado en el aviso, la
  ficha y la política; tu agencia debe tener base para tratarlo según la ley peruana de datos personales.
- **Coherencia.** Si cambia qué guarda la extensión, actualiza a la vez el aviso (`CONSENT_VERSION`), la política, esta
  ficha y las casillas. Una diferencia entre ellas es motivo de suspensión.

## Fuentes

- [Campos de privacidad](https://developer.chrome.com/docs/webstore/cws-dashboard-privacy)
- [Datos del usuario: aviso, consentimiento y cifrado](https://developer.chrome.com/docs/webstore/program-policies/user-data-faq)
- [Cambios de política de 2026](https://developer.chrome.com/blog/cws-policy-updates-2026) y [cambios del panel en enero](https://developer.chrome.com/blog/cws-updates-dec-2026)
- [Imágenes](https://developer.chrome.com/docs/webstore/images), [distribución](https://developer.chrome.com/docs/webstore/cws-dashboard-distribution) e [instrucciones de prueba](https://developer.chrome.com/docs/webstore/cws-dashboard-test-instructions)
