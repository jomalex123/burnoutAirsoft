<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/map_component.php';

header('Cache-Control: no-store');
$csrfToken = burnout_csrf_token();
?>
<!DOCTYPE html>
<html lang="es">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Mapa de equipo - Burnout Airsoft</title>
    <link rel="icon" href="images/resources/logoBurnout-4.png" type="image/png">
    <link rel="stylesheet" href="assets/css/plugins.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/map.css">
    <link rel="stylesheet" href="assets/css/mapa_equipo.css">
  </head>
  <body>
    <div class="ms-main-container">
      <main class="ms-container hq-player-map-page" data-hq-player-map data-hq-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <section class="ms-section__block" aria-label="Mapa de equipo">
          <p data-hq-player-map-status role="status">Comprobando el acceso al mapa…</p>
          <div data-hq-player-map-content hidden>
            <?php burnout_render_map('hq-player-map', editable: false, fullscreen: false); ?>
          </div>
        </section>
      </main>
    </div>
    <script src="assets/js/jquery-3.7.1.min.js"></script>
    <script src="assets/js/plugins.min.js"></script>
    <script src="assets/js/main.js"></script>
    <script src="assets/js/map.js"></script>
    <script src="assets/js/mapa_equipo.js"></script>
  </body>
</html>
