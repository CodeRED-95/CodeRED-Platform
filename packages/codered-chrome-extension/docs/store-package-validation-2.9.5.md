# Validación del ZIP de Chrome Web Store 2.9.5

Fecha: 2026-10-23. Paquete: `release/codered-chrome-store-2.9.5.zip`.
Este informe corresponde al buscador `codered-chrome-extension`, no al
sincronizador de agencias ni a Shalom Recordar.

## Resultado

- 123 pruebas aprobadas; TypeScript y ESLint sin errores.
- Compilación aislada desde las fuentes locales, incluida la selección nativa
  de agencias y la comprobación de productos agregados de la versión 2.9.5.
- `manifest.json` en la raíz del ZIP, Manifest V3 y worker de tipo módulo.
- Imports locales y transitivos presentes y con sintaxis válida.
- Worker extraído cargado en un proceso Node aislado con APIs Chrome simuladas:
  cuatro listeners registrados y ninguna llamada de red. Esta comprobación no
  sustituye la instalación ni la ejecución del worker en Chrome.
- 14 archivos de distribución, sin pruebas, `node_modules`, mapas de fuentes,
  claves privadas, archivos `.env`, `key` ni `update_url`.
- La huella de todos los archivos de `dist` coincide antes y después del
  empaquetado; no se interrumpió esa carpeta instalada.
- Tamaño: 53 522 bytes.
- SHA-256: `3a6493f1c79fbf335b36fad10502005b6e7752c0d292947edad453d7e78ed425`.

## Error comunicado y límites

«An unknown error occurred when fetching the script» con contexto desconocido
no permite identificar una causa concreta. No se encontraron scripts ausentes
ni errores de importación en el paquete revisado. El build habitual vacía `dist`
y podría coincidir con una carga de Chrome; se registra como hipótesis, no como
causa confirmada del aviso. El empaquetado Store usa una carpeta temporal para
evitar ese riesgo sin modificar el comportamiento funcional del buscador.

La documentación operativa se verificó contra los scripts y las
[instrucciones oficiales de preparación](https://developer.chrome.com/docs/webstore/prepare).
Las restricciones del worker se contrastaron con la
[documentación de service workers](https://developer.chrome.com/docs/extensions/develop/concepts/service-workers/basics).

También se ejecutó `composer verify` dentro del servicio Docker local `app`;
se detuvo en problemas de estilo preexistentes del backend, ajenos a este
empaquetado. No se modificó el backend ni las otras extensiones. El ZIP no se
subió a la tienda y su generación no implica aprobación de Chrome Web Store.
