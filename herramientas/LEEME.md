# Extractor de balotarios del MTC

Genera `data/balotario.json` e `data/img/` a partir de los PDF oficiales que están en `../balotarios/`
(descargados de https://www.gob.pe/institucion/mtc/informes-publicaciones/1928110).

```
cd herramientas
npm install
npm run extraer
```

- `extract.mjs`: lee cada PDF (texto + posición), arma las filas de la tabla con las líneas de la tabla
  y recorta las imágenes de señales.
- `build.mjs`: quita duplicados entre categorías, corrige B-IIa con B-IIb/B-IIc y omite preguntas sin respuesta.
