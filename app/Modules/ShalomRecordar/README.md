# Módulo Shalom Recordar

Área administrativa y API para sincronizar la información capturada por la extensión **Shalom Recordar Extension**.

## Datos almacenados

- Instalación de la extensión por `user_id` + `installation_uuid`.
- Versión de la extensión.
- Metadatos seguros del dispositivo/navegador si la extensión los envía.
- Registros sincronizados con `field`, `value`, `timestamp` y `record_id` opcional.

## Cifrado de claves

Los registros cuyo campo es `Clave` o empieza por `Clave ` guardan el valor cifrado con `APP_KEY`
(`Support/ClaveCipher`). DNI, OS y el resto siguen sin cifrar porque se buscan por valor. Si se pierde
`APP_KEY`, las claves no se pueden recuperar: el `.env` debe estar en las copias de seguridad.

En el panel salen ocultas. Pueden mostrarlas el dueño del registro (`shalom-recordar.view-own`) y quien
tenga `shalom-recordar.manage`; cada vez queda en la auditoría como `shalom_recordar_clave_revealed`.
La exportación a Excel de un lote, con esos mismos permisos, incluye las claves legibles.

## Autenticación

La sincronización utiliza `auth:sanctum` con tokens individuales por instalación. El flujo actual es:

- `POST /api/v1/shalom-recordar/auth/login` para autenticar con correo y contraseña y emitir un token de instalación;
- `shalom-recordar:sync` para sincronizar los datos de esa instalación;
- `shalom-recordar:read-own` para consultar estado o datos propios.

## Rutas

- `POST /api/v1/shalom-recordar/installation`
- `POST /api/v1/shalom-recordar/installations/register`
- `POST /api/v1/shalom-recordar/sync`
- `GET /api/v1/shalom-recordar/sync/status`

## Panel

- `/admin/shalom-recordar` (menú Shalom Recordar). Con solo `shalom-recordar.view-own`, el menú lleva directo a `/admin/shalom-recordar/users/{user}` del propio usuario
- `/admin/shalom-recordar/registros` (menú Agencias → Claves de paquetes): todo lo sincronizado, con búsqueda por orden o documento, tipo y fecha
- `/admin/shalom-recordar/users/{user}`: instalaciones y registros del usuario
- `/admin/shalom-recordar/installations/{installation}`: lotes en páginas de 10 días con registros como máximo, detalle de un lote o búsqueda en toda la instalación

En las vistas de usuario y de instalación, al buscar un DNI u OS los resultados se separan por fecha y cada uno sale con los 2 registros anteriores y los 2 posteriores de su misma instalación.

## Administración

Solo con `shalom-recordar.manage` (administrador) se puede eliminar o revocar; el dueño de una instalación consulta y exporta lo suyo:

- eliminar un lote individual;
- eliminar todas las sincronizaciones de una instalación;
- revocar el token de una instalación;
- eliminar una instalación completa sin borrar el usuario;
- eliminar todas las sincronizaciones de un usuario mediante acción explícita.
