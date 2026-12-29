# Recordatorios de Shalom

Registro privado de las claves de 4 dígitos que la agencia asigna a sus paquetes en
`https://sysnewos.shalomcontrol.com/service-order/print-preview`, para encontrarlas después por documento del destinatario, orden o fecha.

## Estado (0.5.0)

Captura al enviar el formulario "¡Clave de Seguridad!" (botón **Confirmar** o Enter), que Shalom pide después
de **Imprimir guía**. Se guarda al enviar, sin comprobar si Shalom aceptó la clave. La captura se
comprobó con un envío real el 2026-12-28, igual que su llegada cifrada a Platform.

El número de orden y el documento del destinatario se leen del almacén interno de Shalom (`page.js`), porque
no aparecen en esa pantalla. Si Shalom lo cambia, la clave se guarda igual, sin esos datos.

## Aviso de datos

No lee ni guarda nada hasta que se acepta el aviso del popup, y el icono muestra `!` mientras falte. Si cambia qué
se guarda o para qué, hay que subir `CONSENT_VERSION` en `sync.js` y volver a pedirlo.

## Reglas

- Solo claves de 4 dígitos, escritas igual las dos veces. Conserva los ceros iniciales.
- Nunca guarda dígitos iguales (`7777`) ni consecutivos hacia arriba o abajo (`1234`, `4321`).
- Guarda clave, número de orden, documento del destinatario, día y hora. `7890` no se considera consecutiva.

## Cuentas y sincronización

Usa las cuentas y la API de Shalom Recordar (`/api/v1/shalom-recordar`), con su propia instalación y token:
sincroniza sola cada día a las 08:00 de Lima, o al pulsar **Sincronizar**. Si Chrome está cerrado a esa hora,
lo hace al abrirlo; si falla, reintenta a los 30 minutos. En el panel aparece como `Clave OS <orden> Dest. <documento>`.
Cada clave se borra del navegador cuando Platform confirma que la guardó; si no la confirma, se conserva.
Desde entonces se busca en Platform, en **Agencias → Claves de paquetes**.

Platform guarda las claves cifradas y las muestra solo con permiso. En el navegador, las pendientes, el token
y la cuenta van cifrados con AES-256-GCM y una clave no exportable, pero quien use ese perfil de Chrome puede ver
las pendientes desde la extensión. Si Chrome borrara esa clave (disco lleno), las pendientes no se podrían recuperar.

## Chrome Web Store

Textos, declaraciones, imágenes y pasos de envío: `docs/chrome-web-store.md`.

## Comandos

`npm install`, `npm run lint`, `npm run typecheck`, `npm test`, `npm run build:extension`, `npm run package`.
