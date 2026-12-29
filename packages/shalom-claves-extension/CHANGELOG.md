# Changelog

## 0.5.0 - 2026-12-28

- La extensión pasa a llamarse **Recordatorios de Shalom** (antes Claves Shalom). La carpeta y el paquete conservan su nombre.
- Aviso de datos dentro de la extensión: no lee ni guarda ninguna clave hasta aceptarlo. Al actualizar también hay que aceptarlo; mientras tanto el icono muestra `!`.
- Las claves pendientes, el token y los datos de la cuenta se guardan cifrados (AES-256-GCM) en el navegador.
- Icono de 128×128, como pide Chrome Web Store.

## 0.4.0 - 2026-12-28

- Al sincronizar, borra del navegador las claves que Platform confirma haber guardado. Si falla, se conservan.
- La sincronización de las 08:00 (Lima) se repite cada día y, si falla, se reintenta a los 30 minutos.
- Acceso directo a la vista de claves de Platform.

## 0.3.0 - 2026-12-28

- Guarda el número de orden y el documento del destinatario junto con la clave, y permite buscar por ellos.

## 0.2.0 - 2026-12-28

- Captura la clave al enviar el formulario de `print-preview`. Falta probarla con un envío real y asociar el número de orden.

## 0.1.0 - 2026-12-28

- Base de la extensión: cuentas, sincronización, historial con buscador y filtro de claves. Sin captura todavía.
