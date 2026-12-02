# ExamenVial

Simulador del examen de conocimientos (reglas de tránsito) para licencias de conducir en Perú.
PHP 8.2+ y MySQL, sin dependencias. Las preguntas salen de los balotarios oficiales del MTC.

## Desarrollo local (WAMP)

1. Copia `app/config.local.example.php` como `app/config.local.php` y ajusta los datos
   (en local puedes usar `'correo_modo' => 'log'` y comentar `url_base`).
2. Abre `instalar.php` para crear las tablas y el primer administrador.

## Publicar cambios

```
git add -A
git commit -m "Describe el cambio"
git push
```

El servidor se actualiza solo: GitHub llama al webhook `https://examenvial.site/api/desplegar.php`,
que ejecuta `git pull` (registro en `data/despliegue.log`). Requiere `deploy_secreto` en `app/config.local.php`
y el mismo secreto en GitHub > Settings > Webhooks. A mano, desde la Terminal de cPanel:

```
cd ~/public_html/wi-site/examenvial && git pull --ff-only origin main
```

Si un cambio agrega tablas o columnas, abre `https://examenvial.site/instalar.php` después de desplegar
(aplica las migraciones; no borra datos).

## Archivos que NO van al repositorio

- `app/config.local.php`: contraseñas de la base de datos y del correo. Se crea a mano en el servidor.
- `data/correos/`: correos de prueba guardados en modo `log`.
