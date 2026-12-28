# Claves Shalom

Registro privado de las claves de 4 dígitos que la agencia asigna a sus paquetes en
`https://sysnewos.shalomcontrol.com/service-order/print-preview`, para encontrarlas después por documento del destinatario, orden o fecha.

## Estado (0.3.0)

Captura al enviar el formulario "¡Clave de Seguridad!" (botón **Confirmar** o Enter), que Shalom pide después
de **Imprimir guía**. Se guarda al enviar, sin comprobar si Shalom aceptó la clave. La captura se
comprobó con un envío real el 2026-12-28; la sincronización con el servidor aún no.

El número de orden y el documento del destinatario se leen del almacén interno de Shalom (`page.js`), porque
no aparecen en esa pantalla. Si Shalom lo cambia, la clave se guarda igual, sin esos datos.

## Reglas

- Solo claves de 4 dígitos, escritas igual las dos veces. Conserva los ceros iniciales.
- Nunca guarda dígitos iguales (`7777`) ni consecutivos hacia arriba o abajo (`1234`, `4321`).
- Guarda clave, número de orden, documento del destinatario, día y hora. `7890` no se considera consecutiva.

## Cuentas y sincronización

Usa las cuentas y la API de Shalom Recordar (`/api/v1/shalom-recordar`), con su propia instalación y token:
sincroniza a las 08:00 de Lima o al pulsar **Sincronizar**. En el panel aparece como `Clave OS <orden> Dest. <documento>`.
El historial local se conserva después de sincronizar (hasta 5000 claves).

Platform guarda las claves cifradas y las muestra solo con permiso. En el navegador quedan sin cifrar:
quien use ese perfil de Chrome puede verlas.

## Comandos

`npm install`, `npm run lint`, `npm run typecheck`, `npm test`, `npm run build:extension`, `npm run package`.
