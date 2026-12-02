<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/acceso.php';
$yo = requiere_login();

$accesoTotal = tiene_acceso_total($yo);
$restantes   = $accesoTotal ? null : usos_gratis_restantes($yo);
$pago        = datos_pago($yo);
$stats       = estadisticas();
// Datos para la app: categorías (sin contenido de preguntas), estado del usuario y pago
$datosApp = [
    'categorias' => categorias_meta(),
    'stats'      => $stats,
    'usuario'    => [
        'id' => (int) $yo['id'], 'acceso_total' => $accesoTotal, 'usos_gratis_restantes' => $restantes,
        'admin' => $yo['rol'] === 'admin', 'vencido' => acceso_vencido($yo),
        'hasta' => fecha_larga($yo['acceso_hasta']), 'dias' => dias_restantes($yo['acceso_hasta']),
    ],
    'pago'       => $pago,
    'csrf'       => csrf_token(),
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>ExamenVial – - Simulador del Examen de Conocimientos 2026</title>
  <meta name="description" content="Practica gratis el examen de reglas de tránsito para todas las categorías de licencia de conducir en Perú.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= asset('css/styles.css') ?>">
</head>
<body>

  <header class="topbar">
    <div class="container topbar__inner">
      <a href="#" class="brand" data-go="inicio">
        <span class="brand__logo">E</span>
        <span>Examen<strong>Vial</strong></span>
      </a>
      <nav class="nav">
        <a href="#" data-go="inicio">Inicio</a>
        <a href="#" data-go="progreso">Mi progreso</a>
        <a href="#" data-go="config" data-mode="examen">Simulacro</a>
        <a href="#" data-go="config" data-mode="practica">Práctica</a>
        <a href="#" data-go="estudio">Banco de preguntas</a>
        <a href="#" data-go="senales">Señales</a>
      </nav>
      <div class="nav nav--user">
        <?php if ($yo['rol'] === 'admin'): ?><a href="admin.php">Usuarios</a><?php endif; ?>
        <span class="user-chip"><?= e($yo['nombre']) ?></span>
        <form method="post" action="logout.php" class="inline"><?= csrf_campo() ?><button class="link-btn">Salir</button></form>
      </div>
    </div>
  </header>

  <main>
    <!-- ============ INICIO ============ -->
    <section id="view-inicio" class="view active">
      <div class="hero">
        <div class="container hero__inner">
          <div class="hero__text">
            <span class="pill">Actualizado 2026 · Clase A y Clase B</span>
            <h1>Prepárate para tu <span class="hl">examen de reglas de tránsito</span></h1>
            <p>Practica con las <span id="total-preguntas"><?= $stats['preguntas'] ?></span> preguntas de los balotarios oficiales del MTC para las 9 categorías de licencia, con el mismo formato del examen de conocimientos.</p>
            <div class="hero__cta">
              <button class="btn btn--primary btn--lg" data-go="config" data-mode="examen">Iniciar simulacro</button>
              <button class="btn btn--ghost btn--lg" data-go="config" data-mode="practica">Modo práctica</button>
            </div>
            <ul class="hero__stats">
              <li><strong id="stat-preguntas"><?= $stats['preguntas'] ?></strong><span>preguntas oficiales</span></li>
              <li><strong>9</strong><span>categorías</span></li>
              <li><strong id="stat-imagenes"><?= $stats['imagenes'] ?></strong><span>señales y gráficos</span></li>
            </ul>
          </div>
          <div class="hero__card">
            <div class="mock">
              <div class="mock__head"><span>Pregunta 12 de 40</span><span class="mock__time">⏱ 31:20</span></div>
              <div class="mock__bar"><i style="width:30%"></i></div>
              <p class="mock__q">Ante una luz amarilla del semáforo, el conductor debe:</p>
              <div class="mock__opt">a) Acelerar para cruzar</div>
              <div class="mock__opt mock__opt--ok">b) Detenerse antes de la línea de parada</div>
              <div class="mock__opt">c) Tocar la bocina</div>
              <div class="mock__opt">d) Cambiar de carril</div>
            </div>
          </div>
        </div>
      </div>

      <div class="container">
        <div id="estado-acceso" class="acceso-banner"></div>
        <h2 class="section-title">¿Cómo quieres estudiar?</h2>
        <div class="cards">
          <article class="card" data-go="config" data-mode="examen">
            <div class="card__icon">📝</div>
            <h3>Simulacro de examen</h3>
            <p>Preguntas al azar con tiempo límite. Al final ves tu nota y repasas tus errores.</p>
            <span class="card__link">Empezar →</span>
          </article>
          <article class="card" data-go="config" data-mode="practica">
            <div class="card__icon">🎯</div>
            <h3>Modo práctica</h3>
            <p>Sin tiempo. Cada respuesta se corrige al momento y se explica.</p>
            <span class="card__link">Practicar →</span>
          </article>
          <article class="card" data-go="progreso">
            <div class="card__icon">📈</div>
            <h3>Mi progreso</h3>
            <p>Tu probabilidad de aprobar, tus notas y los temas que te conviene repasar.</p>
            <span class="card__link">Ver progreso →</span>
          </article>
          <article class="card" data-go="estudio">
            <div class="card__icon">📚</div>
            <h3>Banco de preguntas</h3>
            <p>Todas las preguntas con su respuesta correcta. Puedes buscar por palabra clave.</p>
            <span class="card__link">Ver banco →</span>
          </article>
          <article class="card" data-go="senales">
            <div class="card__icon">🚦</div>
            <h3>Señales de tránsito</h3>
            <p>Reglamentarias, preventivas e informativas: cómo reconocer cada tipo.</p>
            <span class="card__link">Aprender →</span>
          </article>
        </div>

        <h2 class="section-title">Elige tu categoría</h2>
        <div class="cats" id="cats-home"></div>

        <div class="info">
          <div>
            <h2 class="section-title">Sobre el examen de conocimientos</h2>
            <ul class="checklist">
              <li>Es el primer paso para obtener, recategorizar o revalidar tu licencia de conducir.</li>
              <li>Se rinde en computadora y evalúa reglas de tránsito, señales y conducción segura.</li>
              <li><strong>A-I:</strong> 40 preguntas tomadas del balotario de 200 preguntas generales.</li>
              <li><strong>A-II y A-III:</strong> 20 preguntas de materias generales y 20 de materias específicas de la categoría.</li>
              <li><strong>B-IIa y B-IIb:</strong> 20 preguntas. <strong>B-IIc:</strong> 20 generales y 20 específicas.</li>
              <li>Todas las preguntas de este simulador provienen de los balotarios publicados por el MTC.</li>
              <li>Si lo apruebas, pasas al examen de manejo.</li>
            </ul>
          </div>
          <div class="tips">
            <h3>💡 Consejos</h3>
            <p>Haz al menos 5 simulacros completos antes del examen. Repasa las preguntas que fallas y procura sacar 38 o más con regularidad.</p>
            <div id="historial"></div>
          </div>
        </div>
      </div>
    </section>

    <!-- ============ CONFIG ============ -->
    <section id="view-config" class="view">
      <div class="container narrow">
        <div class="panel">
          <h2 id="config-title">Simulacro de examen</h2>
          <p id="config-desc" class="muted"></p>
          <div class="field">
            <span>Categoría de licencia</span>
            <div class="cat-pick" id="cat-pick"></div>
            <p class="cat-desc" id="cat-desc"></p>
          </div>
          <label class="field">
            <span>Número de preguntas</span>
            <select id="cfg-num">
              <option value="oficial" selected>Formato oficial</option>
              <option value="10">10 preguntas</option>
              <option value="20">20 preguntas</option>
              <option value="todas">Todo el balotario de la categoría</option>
            </select>
          </label>
          <p class="cfg-nota" id="cfg-nota"></p>
          <button class="btn btn--primary btn--lg btn--block" id="btn-start">Comenzar</button>
          <p class="cfg-error" id="cfg-error" role="alert"></p>
        </div>
      </div>
    </section>

    <!-- ============ EXAMEN ============ -->
    <section id="view-examen" class="view">
      <div class="container narrow">
        <div class="exam-head">
          <span><span class="cat-tag" id="exam-cat">A-I</span> <span id="exam-progress">Pregunta 1 de 40</span></span>
          <span id="exam-timer" class="timer">40:00</span>
        </div>
        <div class="bar"><i id="exam-bar"></i></div>

        <div class="panel question">
          <div id="q-img" class="q-img"></div>
          <span class="tema tema--q" id="q-tema"></span>
          <h2 id="q-text"></h2>
          <div id="q-options" class="options"></div>
          <div id="q-feedback" class="feedback"></div>
        </div>

        <div class="exam-nav">
          <button class="btn btn--ghost" id="btn-prev">← Anterior</button>
          <button class="btn btn--primary" id="btn-next">Siguiente →</button>
        </div>

        <div class="grid-nav" id="grid-nav"></div>
        <div class="center"><button class="btn btn--danger" id="btn-finish">Terminar examen</button></div>
      </div>
    </section>

    <!-- ============ RESULTADO ============ -->
    <section id="view-resultado" class="view">
      <div class="container narrow">
        <div class="panel result">
          <div id="res-badge" class="res-badge"></div>
          <h2 id="res-title"></h2>
          <p id="res-score" class="res-score"></p>
          <p id="res-detail" class="muted"></p>
          <div class="hero__cta center">
            <button class="btn btn--primary" id="btn-retry">Nuevo simulacro</button>
            <button class="btn btn--ghost" data-go="progreso">Ver mi progreso</button>
            <button class="btn btn--ghost" data-go="inicio">Volver al inicio</button>
          </div>
        </div>
        <h3 class="section-title">Revisión de respuestas</h3>
        <div id="res-review"></div>
      </div>
    </section>

    <!-- ============ MI PROGRESO ============ -->
    <section id="view-progreso" class="view">
      <div class="container">
        <div class="prog-head">
          <div>
            <h2 class="section-title">Mi progreso</h2>
            <p class="muted">Se calcula con las preguntas que respondes en simulacros y prácticas.</p>
          </div>
          <label class="field prog-cat"><span>Categoría</span><select id="prog-cat"></select></label>
        </div>
        <p class="cfg-error" id="prog-error" role="alert"></p>
        <div id="prog-contenido"><p class="muted">Cargando tu progreso…</p></div>
      </div>
    </section>

    <!-- ============ ESTUDIO ============ -->
    <section id="view-estudio" class="view">
      <div class="container narrow">
        <h2 class="section-title">Banco de preguntas</h2>
        <div class="study-tools">
          <input type="search" id="search" class="search" placeholder="Buscar: velocidad, semáforo, alcohol…">
          <select id="study-cat" class="search"></select>
          <select id="study-parte" class="search">
            <option value="">Todas las materias</option>
            <option value="0">Materias generales</option>
            <option value="1">Materias específicas</option>
          </select>
        </div>
        <p class="muted" id="study-count"></p>
        <div id="study-list"></div>
      </div>
    </section>

    <!-- ============ SEÑALES ============ -->
    <section id="view-senales" class="view">
      <div class="container">
        <h2 class="section-title">Señales de tránsito</h2>
        <p class="muted">Las señales verticales se agrupan en tres tipos. Fíjate en la forma y el color: así se reconocen de lejos.</p>
        <div class="signs" id="signs"></div>
      </div>
    </section>
  </main>

  <footer class="footer">
    <div class="container footer__inner">
      <div>
        <strong>ExamenVial</strong>
        <p>Simulador gratuito para practicar el examen de conocimientos de la licencia de conducir. Preguntas tomadas de los <a href="https://www.gob.pe/institucion/mtc/informes-publicaciones/1928110-examen-de-conocimientos-para-postulantes-a-licencias-de-conducir" target="_blank" rel="noopener" style="text-decoration:underline">balotarios oficiales del MTC</a>.</p>
      </div>
      <p class="disclaimer">Sitio independiente con fines educativos. No pertenece al Ministerio de Transportes y Comunicaciones ni lo representa. Consulta el reglamento vigente en las fuentes oficiales.</p>
    </div>
  </footer>

  <!-- ============ POPUP DE PAGO ============ -->
  <div class="modal" id="modal-pago" role="dialog" aria-modal="true" aria-labelledby="pago-titulo" hidden>
    <div class="modal__box">
      <button class="modal__close" data-cerrar aria-label="Cerrar">×</button>
      <div class="modal__icon">🔒</div>
      <h2 id="pago-titulo">Ya usaste tu práctica gratuita</h2>
      <p class="muted" id="pago-motivo">Para seguir practicando necesitas habilitar tu cuenta.</p>

      <div class="pago-precio">
        <span>Acceso completo</span>
        <strong>S/ <?= e((string) $pago['precio']) ?></strong>
        <small>por <?= $pago['meses'] === 1 ? '1 mes' : $pago['meses'] . ' meses' ?> · pago por Yape</small>
      </div>

      <ul class="pago-beneficios">
        <li>Simulacros y prácticas ilimitados en las 9 categorías durante <?= $pago['meses'] === 1 ? '1 mes' : $pago['meses'] . ' meses' ?></li>
        <li>Banco completo de preguntas con respuestas y fundamento legal</li>
        <li>Repaso de tus preguntas falladas</li>
      </ul>

      <ol class="pago-pasos">
        <li>Yapea <strong>S/ <?= e((string) $pago['precio']) ?></strong> al número <strong class="yape-num"><?= e(trim(chunk_split($pago['yape_numero'], 3, ' '))) ?></strong><?php if ($pago['yape_titular']): ?> (a nombre de <strong><?= e($pago['yape_titular']) ?></strong>)<?php endif; ?>.</li>
        <li>Toma una <strong>captura</strong> de la constancia de Yape.</li>
        <li>Envíala por WhatsApp con el botón de abajo. Te habilitaremos la cuenta <strong><?= e($yo['email']) ?></strong>.</li>
      </ol>

      <a class="btn btn--wa btn--lg btn--block" href="<?= e($pago['wa_link']) ?>" target="_blank" rel="noopener">
        <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2c-1.5 0-3-.4-4.3-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.8 11.9 11.9 0 0 0 4.6 4c1.7.7 2.4.8 3.2.7.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3Z"/></svg>
        Enviar captura por WhatsApp
      </a>
      <p class="modal__nota">Una vez verificado el pago, tu acceso se activa por <?= $pago['meses'] === 1 ? '1 mes' : $pago['meses'] . ' meses' ?> y solo tienes que recargar la página. Si renuevas antes de que venza, el tiempo se suma.</p>
    </div>
  </div>

  <!-- ============ CONFIRMAR PRÁCTICA GRATUITA ============ -->
  <div class="modal" id="modal-gratis" role="dialog" aria-modal="true" aria-labelledby="gratis-titulo" hidden>
    <div class="modal__box">
      <button class="modal__close" data-cerrar aria-label="Cerrar">×</button>
      <div class="modal__icon">🎁</div>
      <h2 id="gratis-titulo">Vas a usar tu práctica gratuita</h2>
      <p class="muted">Tu cuenta incluye <strong>un</strong> simulacro o práctica gratis. Se descuenta al empezar, aunque no lo termines. Después, el acceso completo cuesta S/ <?= e((string) $pago['precio']) ?> al mes por Yape.</p>
      <div class="modal__acciones">
        <button class="btn btn--ghost" data-cerrar>Ahora no</button>
        <button class="btn btn--primary" id="btn-confirmar-gratis">Empezar</button>
      </div>
    </div>
  </div>

  <script id="datos-app" type="application/json"><?= json_encode($datosApp, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
  <script src="<?= asset('js/senales.js') ?>"></script>
  <script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
