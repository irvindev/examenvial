<?php
// Cabecera y pie compartidos por login, registro, instalación y administración.

function cabecera(string $titulo, ?array $u = null): void
{ ?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($titulo) ?> – ExamenVial</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= asset('css/styles.css') ?>">
</head>
<body>
  <header class="topbar">
    <div class="container topbar__inner">
      <a href="index.php" class="brand"><span class="brand__logo">E</span><span>Examen<strong>Vial</strong></span></a>
      <?php if ($u): ?>
        <nav class="nav nav--user">
          <a href="index.php">Simulador</a>
          <?php if ($u['rol'] === 'admin'): ?><a href="admin.php">Usuarios</a><?php endif; ?>
          <span class="user-chip"><?= e($u['nombre']) ?></span>
          <form method="post" action="logout.php" class="inline"><?= csrf_campo() ?><button class="link-btn">Salir</button></form>
        </nav>
      <?php endif; ?>
    </div>
  </header>
  <main>
<?php }

function pie(): void
{ ?>
  </main>
  <footer class="footer">
    <div class="container footer__inner">
      <div><strong>ExamenVial</strong><p>Simulador para practicar el examen de conocimientos de la licencia de conducir.</p></div>
      <p class="disclaimer">Sitio independiente con fines educativos. No pertenece al Ministerio de Transportes y Comunicaciones ni lo representa.</p>
    </div>
  </footer>
</body>
</html>
<?php }

function mostrar_flash(): void
{
    $f = flash();
    if ($f) echo '<div class="alert alert--' . e($f['tipo']) . '">' . e($f['msg']) . '</div>';
}
