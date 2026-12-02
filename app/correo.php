<?php
// Envío de correos sin dependencias: SMTP (STARTTLS o SSL con AUTH LOGIN) o modo "log" para pruebas.
declare(strict_types=1);

function url_base(): string
{
    global $CONFIG;
    if (!empty($CONFIG['url_base'])) return rtrim($CONFIG['url_base'], '/');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host  = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[a-z0-9.\-]+(:\d+)?$/i', $host)) $host = 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

function enviar_correo(string $para, string $asunto, string $texto, string $html): void
{
    global $CONFIG;
    if (!filter_var($para, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Correo no válido');

    // Documento HTML completo (los filtros de spam penalizan fragmentos sueltos)
    if (stripos($html, '<html') === false) {
        $html = '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width">'
              . '<title>' . e($asunto) . '</title></head><body style="margin:0;padding:24px;background:#f5f6fa">' . $html . '</body></html>';
    }
    $enc = fn(string $s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
    $dominio = substr(strrchr($CONFIG['correo_de'], '@') ?: '@localhost', 1);
    $limite  = 'b_' . bin2hex(random_bytes(12));
    $msg = implode("\r\n", [
        'Date: ' . date(DATE_RFC2822),
        'From: ' . $enc($CONFIG['correo_nombre']) . ' <' . $CONFIG['correo_de'] . '>',
        'To: <' . $para . '>',
        'Reply-To: <' . $CONFIG['correo_de'] . '>',
        'Subject: ' . $enc($asunto),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $dominio . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $limite . '"',
        '',
        '--' . $limite,
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        '',
        rtrim(chunk_split(base64_encode($texto), 76, "\r\n")),
        '--' . $limite,
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        '',
        rtrim(chunk_split(base64_encode($html), 76, "\r\n")),
        '--' . $limite . '--',
        '',
    ]);

    if ($CONFIG['correo_modo'] !== 'smtp') {
        // Modo pruebas: el correo se guarda en data/correos/ (carpeta protegida)
        $dir = __DIR__ . '/../data/correos';
        if (!is_dir($dir)) mkdir($dir, 0770, true);
        file_put_contents($dir . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.eml', "X-Para: $para\r\n" . $msg);
        return;
    }
    smtp_enviar($para, $msg);
}

function smtp_enviar(string $para, string $msg): void
{
    global $CONFIG;
    $ssl  = $CONFIG['smtp_seguridad'] === 'ssl';
    $dest = ($ssl ? 'ssl://' : 'tcp://') . $CONFIG['smtp_host'] . ':' . (int) $CONFIG['smtp_puerto'];
    $fp = @stream_socket_client($dest, $errno, $errstr, 15);
    if (!$fp) throw new RuntimeException("SMTP: no se pudo conectar a $dest ($errstr)");
    stream_set_timeout($fp, 20);

    $leer = function () use ($fp): string {
        $r = '';
        while (($l = fgets($fp, 1024)) !== false) {
            $r .= $l;
            if (strlen($l) < 4 || $l[3] === ' ') break;
        }
        return $r;
    };
    $cmd = function (?string $c, array $ok) use ($fp, $leer): string {
        if ($c !== null) fwrite($fp, $c . "\r\n");
        $r = $leer();
        if (!in_array((int) substr($r, 0, 3), $ok, true)) {
            // no registrar credenciales en el log: solo el verbo del comando
            $verbo = $c === null ? '(conexión)' : (preg_match('/^[A-Z]{4}/', $c) ? strtok($c, ' :') : '(credenciales)');
            throw new RuntimeException("SMTP: respuesta inesperada a $verbo: " . trim($r));
        }
        return $r;
    };

    try {
        $yo = parse_url(url_base(), PHP_URL_HOST) ?: 'localhost';
        $cmd(null, [220]);
        $cmd("EHLO $yo", [250]);
        if (!$ssl && $CONFIG['smtp_seguridad'] === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('SMTP: no se pudo iniciar TLS');
            }
            $cmd("EHLO $yo", [250]);
        }
        if ($CONFIG['smtp_usuario'] !== '') {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode($CONFIG['smtp_usuario']), [334]);
            fwrite($fp, base64_encode($CONFIG['smtp_clave']) . "\r\n");
            $r = $leer();
            if ((int) substr($r, 0, 3) !== 235) throw new RuntimeException('SMTP: usuario o clave incorrectos (' . trim($r) . ')');
        }
        $cmd('MAIL FROM:<' . $CONFIG['correo_de'] . '>', [250]);
        $cmd('RCPT TO:<' . $para . '>', [250, 251]);
        $cmd('DATA', [354]);
        // "dot-stuffing": una línea que empieza con punto se duplica
        fwrite($fp, preg_replace('/^\./m', '..', $msg) . "\r\n.\r\n");
        $cmd(null, [250]);
        @fwrite($fp, "QUIT\r\n");
    } finally {
        fclose($fp);
    }
}

// ---------- Verificación de correo ----------

/** Genera un enlace nuevo (invalida el anterior) y envía el correo. Devuelve false si el envío falló. */
function enviar_verificacion(int $uid): bool
{
    global $CONFIG;
    $st = db()->prepare('SELECT id, nombre, email FROM usuarios WHERE id = ?');
    $st->execute([$uid]);
    $u = $st->fetch();
    if (!$u) return false;

    $token = bin2hex(random_bytes(32));
    db()->prepare('UPDATE usuarios SET verif_token_hash = ?, verif_expira = NOW() + INTERVAL ? HOUR, verif_enviado_en = NOW() WHERE id = ?')
        ->execute([hash('sha256', $token), (int) $CONFIG['horas_enlace'], $uid]);

    $link   = url_base() . '/verificar.php?t=' . $token;
    $nombre = explode(' ', trim($u['nombre']))[0];
    $horas  = (int) $CONFIG['horas_enlace'];
    $texto  = "Hola $nombre:\n\nConfirma tu correo para activar tu cuenta de ExamenVial:\n$link\n\n"
            . "El enlace vence en $horas horas. Si no creaste esta cuenta, ignora este mensaje.";
    $html = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;color:#1a1f36">'
          . '<h2 style="color:#2f7a4a">Examen<b>Vial</b></h2>'
          . '<p>Hola ' . e($nombre) . ':</p><p>Confirma tu correo para activar tu cuenta y hacer tu práctica gratuita.</p>'
          . '<p style="text-align:center;margin:28px 0"><a href="' . e($link) . '" style="background:#2f7a4a;color:#fff;padding:12px 26px;border-radius:8px;text-decoration:none;font-weight:bold">Confirmar mi correo</a></p>'
          . '<p style="font-size:13px;color:#667">Si el botón no funciona, copia este enlace en tu navegador:<br>' . e($link) . '</p>'
          . '<p style="font-size:13px;color:#667">El enlace vence en ' . $horas . ' horas. Si no creaste esta cuenta, ignora este mensaje.</p></div>';
    try {
        enviar_correo($u['email'], 'Confirma tu correo – ExamenVial', $texto, $html);
        return true;
    } catch (Throwable $ex) {
        error_log('ExamenVial correo: ' . $ex->getMessage());
        return false;
    }
}
