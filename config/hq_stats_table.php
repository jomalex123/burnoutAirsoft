<?php
declare(strict_types=1);

$statsFields = [
    'full_name' => 'Nombre', 'document_key' => 'DNI',
    'games_played' => 'P. Jugadas', 'rifleman' => 'Fusilero', 'marksman' => 'Tirador selecto',
    'support_count' => 'Apoyo', 'sniper' => 'Francotirador', 'shield' => 'Escudo',
];
?>
<div class="hq-card hq-settings-panel hq-player-stats" data-hq-stats>
  <div class="hq-settings-panel__heading">
    <h3 id="hqStatsTitle">GESTIONAR JUGADORES</h3>
    <button class="admin-filter-button" type="button" data-stats-filter>Filtrar</button>
  </div>
  <div class="admin-table-controls hq-catalog-controls">
    <span class="admin-table-count" role="status"></span>
    <select class="hq-catalog-page-size" aria-label="Jugadores por página">
      <option>5</option><option>10</option><option>15</option>
    </select>
  </div>
  <div class="admin-table-scroll" tabindex="0" role="region" aria-labelledby="hqStatsTitle">
    <table class="admin-table" aria-labelledby="hqStatsTitle">
      <thead><tr>
        <?php foreach ($statsFields as $field => $label): ?>
          <th scope="col"><button type="button" class="admin-sort-button" data-stats-sort="<?= $field ?>"><?= $label ?></button></th>
        <?php endforeach; ?>
        <th scope="col" aria-label="Acciones"></th>
      </tr></thead>
      <tbody></tbody>
    </table>
  </div>
  <nav class="admin-registrations-pagination hq-catalog-pagination" aria-label="Paginación de jugadores" hidden>
    <div class="admin-registration-pages"></div>
  </nav>
  <template data-stats-actions>
    <div class="hq-catalog-row-actions">
      <button type="button" data-action="skill" title="Habilidad" aria-pressed="false"><span aria-hidden="true">★</span></button>
      <button type="button" data-action="delete" title="Borrar jugador"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg></button>
    </div>
  </template>
  <?php foreach (['filter' => 'Filtrar jugadores', 'delete' => 'Borrar jugador'] as $mode => $title): ?>
    <div class="burnout-popup" data-stats-popup="<?= $mode ?>" aria-hidden="true">
      <div class="burnout-popup__overlay" data-stats-close></div>
      <div class="burnout-popup__dialog" role="dialog" aria-modal="true" aria-labelledby="hqStats-<?= $mode ?>">
        <div class="burnout-popup__header">
          <h2 id="hqStats-<?= $mode ?>"><?= $title ?></h2>
          <button type="button" class="burnout-popup__close" data-stats-close aria-label="Cerrar ventana"><span aria-hidden="true">&times;</span></button>
        </div>
        <form class="hq-form">
          <div class="burnout-popup__body">
            <?php if ($mode === 'delete'): ?>
              <p>¿Quieres borrar la ficha de <strong></strong>? Dejará de aparecer en el listado. Se conservarán sus inscripciones.</p>
            <?php else: ?>
              <div class="hq-form-row">
                <label>Nombre<input name="full_name" type="text" maxlength="160"></label>
                <label>DNI<input name="document_key" type="text" maxlength="40"></label>
                <label>Habilidad
                  <select name="skill">
                    <option value="">Todos</option>
                    <option value="1">Con estrella</option>
                    <option value="0">Sin estrella</option>
                  </select>
                </label>
              </div>
            <?php endif; ?>
            <p class="hq-feedback" role="alert"></p>
          </div>
          <div class="burnout-popup__actions burnout-popup__actions--split">
            <?php if ($mode === 'filter'): ?>
              <button type="reset" class="admin-danger-submit">Limpiar filtros</button>
              <button type="submit" class="admin-login-submit">Aplicar filtros</button>
            <?php else: ?>
              <button type="button" class="admin-back-link" data-stats-close>Cancelar</button>
              <button type="submit" class="admin-login-submit">Aceptar</button>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  <?php endforeach; ?>
</div>
