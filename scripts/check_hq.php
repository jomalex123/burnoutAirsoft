<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ob_start();
require_once __DIR__ . '/../config/hq.php';

// Solo XAMPP local. Crea datos ficticios y los elimina al terminar.
$config = burnout_database_config();
$environment = getenv('BURNOUT_ENV') ?: (burnout_env_config()['default'] ?? 'local');
if ($environment !== 'local' || !in_array($config['host'], ['127.0.0.1', 'localhost'], true)) {
    exit("Esta comprobación solo se permite en la base local.\n");
}
$pdo = burnout_pdo();
if (in_array('--install-local', $argv, true)) {
    $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/2026_10_30_add_hq.sql'));
    $column = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hq_operations' AND COLUMN_NAME = 'event_id'")->fetchColumn();
    if (!$column) {
        $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/2026_10_30_link_hq_events.sql'));
    }
    $column = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hq_missions' AND COLUMN_NAME = 'catalog_id'")->fetchColumn();
    if (!$column) {
        $backup = tempnam(sys_get_temp_dir(), 'burnout-hq-before-catalog-');
        if ($backup === false) throw new RuntimeException('No se ha podido preparar la copia local de misiones.');
        $rows = $pdo->query('SELECT * FROM hq_missions')->fetchAll();
        $sql = $pdo->query('SHOW CREATE TABLE hq_missions')->fetch(PDO::FETCH_NUM)[1] . ";\n";
        foreach ($rows as $row) {
            $sql .= 'INSERT INTO hq_missions (`' . implode('`, `', array_keys($row)) . '`) VALUES (' . implode(', ', array_map(static fn ($value) => $value === null ? 'NULL' : $pdo->quote((string) $value), array_values($row))) . ");\n";
        }
        if (file_put_contents($backup, $sql) === false) throw new RuntimeException('No se ha podido guardar la copia local de misiones.');
        echo 'Copia local de hq_missions: ' . $backup . PHP_EOL;
        $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/2026_11_02_add_hq_mission_catalog.sql'));
    }
    $statusType = $pdo->query("SHOW COLUMNS FROM hq_missions LIKE 'status'")->fetch()['Type'];
    if (strpos($statusType, "'deleted'") === false) {
        $backup = tempnam(sys_get_temp_dir(), 'burnout-hq-before-deleted-');
        if ($backup === false) throw new RuntimeException('No se ha podido preparar la copia local de misiones.');
        $rows = $pdo->query('SELECT * FROM hq_missions')->fetchAll();
        $sql = $pdo->query('SHOW CREATE TABLE hq_missions')->fetch(PDO::FETCH_NUM)[1] . ";\n";
        foreach ($rows as $row) {
            $sql .= 'INSERT INTO hq_missions (`' . implode('`, `', array_keys($row)) . '`) VALUES (' . implode(', ', array_map(static fn ($value) => $value === null ? 'NULL' : $pdo->quote((string) $value), array_values($row))) . ");\n";
        }
        if (file_put_contents($backup, $sql) === false) throw new RuntimeException('No se ha podido guardar la copia local de misiones.');
        echo 'Copia local de hq_missions: ' . $backup . PHP_EOL;
        $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/2026_11_03_hq_deleted_missions.sql'));
    }
    $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/2026_11_03_add_hq_maps.sql'));
    $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/2026_11_18_hq_mission_maps.sql'));
    $column = $pdo->query("SHOW COLUMNS FROM hq_missions LIKE 'map_revealed'")->fetch();
    if (!$column) $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/2026_11_30_hq_mission_map_reveal.sql'));
    $column = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hq_missions' AND COLUMN_NAME = 'sort_order'")->fetchColumn();
    if (!$column) $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/2026_11_03_hq_mission_order.sql'));
    $column = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hq_mission_catalog' AND COLUMN_NAME = 'category'")->fetchColumn();
    if (!$column) $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/2026_11_03_hq_mission_classification.sql'));
    $table = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hq_mission_categories'")->fetchColumn();
    if (!$table) $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/2026_11_04_hq_mission_categories.sql'));
    echo "Migración HQ aplicada en local.\n";
}
$playerRegistrations = [];
$operations = [];
$events = [];
$sessions = [];
$adminId = 0;
$passed = 0;
$catalogCreated = [];
$catalogExisting = array_map('intval', $pdo->query('SELECT id FROM hq_mission_catalog')->fetchAll(PDO::FETCH_COLUMN));
function hq_check(bool $condition, string $message): void
{
    global $passed;
    if (!$condition) { throw new RuntimeException($message); }
    $passed++;
    echo 'OK · ' . $message . PHP_EOL;
}
function hq_event(string $date, string $slot = 'M'): int
{
    global $pdo, $events;
    $pdo->prepare('INSERT INTO events (title, event_date, time_slot, max_attendees) VALUES (?, ?, ?, ?)')->execute(['HQ TEST', $date, $slot, 40]);
    $id = (int) $pdo->lastInsertId();
    $events[] = $id;
    return $id;
}
function hq_session(?int $admin = null): array
{
    global $sessions;
    session_id(bin2hex(random_bytes(16)));
    burnout_start_session();
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('No se pueden crear sesiones de XAMPP. Ejecuta esta prueba con acceso a su directorio temporal.');
    }
    $_SESSION = ['csrf_token' => bin2hex(random_bytes(32))];
    if ($admin) { $_SESSION['admin_user_id'] = $admin; }
    $result = ['id' => session_id(), 'csrf' => $_SESSION['csrf_token']];
    $sessions[] = $result['id'];
    session_write_close();
    return $result;
}
function hq_request(array &$session, string $action, array $data = [], bool $post = false, bool $team = false): array
{
    global $catalogCreated, $catalogExisting;
    $data += ['action' => $action, 'view' => $team ? 'team' : 'admin'];
    if ($post) { $data += ['csrf_token' => $session['csrf']]; }
    $url = 'http://localhost/burnoutAirsoft/hq_api.php';
    $curl = curl_init($url . ($post ? '' : '?' . http_build_query($data)));
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
        CURLOPT_COOKIE => session_name() . '=' . $session['id'],
        CURLOPT_HEADERFUNCTION => function ($handle, string $header) use (&$session): int {
            if (preg_match('/^Set-Cookie: ' . preg_quote(session_name(), '/') . '=([^;]+)/i', $header, $matches)) {
                $session['id'] = $matches[1];
            }
            return strlen($header);
        }]);
    if ($post) { curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($data)); }
    $body = curl_exec($curl);
    if ($body === false) { throw new RuntimeException(curl_error($curl)); }
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    $result = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    if (!empty($result['catalog_id']) && !in_array((int) $result['catalog_id'], $catalogExisting, true)) $catalogCreated[] = (int) $result['catalog_id'];
    return [$status, $result];
}
function hq_page(array $session, string $page): DOMXPath
{
    $curl = curl_init('http://localhost/burnoutAirsoft/' . $page);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_COOKIE => session_name() . '=' . $session['id']]);
    $html = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    if ($status !== 200 || !is_string($html)) { throw new RuntimeException('No se ha podido cargar ' . $page); }
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    return new DOMXPath($document);
}
try {
    $rateIdentifier = 'audit-' . bin2hex(random_bytes(10));
    hq_check(burnout_rate_limit_hit('hq_audit_test', $rateIdentifier, 3, 60, 60) === 0, 'Primer intento permitido');
    hq_check(burnout_rate_limit_hit('hq_audit_test', $rateIdentifier, 3, 60, 60) === 0, 'Segundo intento permitido');
    hq_check(burnout_rate_limit_hit('hq_audit_test', $rateIdentifier, 3, 60, 60) > 0, 'Limita intentos de forma transaccional');
    burnout_rate_limit_clear('hq_audit_test', $rateIdentifier);
    $query = $pdo->prepare('INSERT INTO admin_users (username, password_hash, display_name) VALUES (?, ?, ?)');
    $query->execute(['hq_test_' . bin2hex(random_bytes(6)), password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'Prueba HQ']);
    $adminId = (int) $pdo->lastInsertId();
    $admin = hq_session($adminId);
    $alpha = hq_session();
    $bravo = hq_session();
    $mapAlpha = hq_session();
    $playerMapPage = hq_page($mapAlpha, 'mapa_equipo.php');
    hq_check($playerMapPage->query('//main//*[@data-burnout-map and @data-map-mode="readonly"]')->length === 1
        && $playerMapPage->query('//main//button[@data-map-action="zoom-in" or @data-map-action="zoom-out"]')->length === 2
        && $playerMapPage->query('//main//button | //main//canvas')->length === 2, 'Visor de jugadores con un mapa y solo los controles de zoom');
    [$status] = hq_request($mapAlpha, 'team_map', ['view' => 'map']);
    hq_check($status === 401, 'El visor exige un código válido');
    $page = hq_page($admin, 'admin_hq.php');
    hq_check($page->query('//main')->length === 1 && $page->query('//*[@data-map-panel]')->length === 5, 'Carga directa de HQ con un único main y cinco pestañas');
    hq_check($page->query('//*[@data-map-section="jugadores"]')->length === 1 && $page->query('//*[@data-hq-players-list]')->length === 2, 'Menú Jugadores con dos equipos');
    hq_check($page->query('//script[@src="assets/js/hq.js"]')->length === 1 && $page->query('//link[@href="assets/css/hq.css"]')->length === 1 && $page->query('//*[@data-hq-console]')->length === 1, 'El HTML incluye el contenedor y los recursos para navegación parcial');
    hq_check($page->query('//*[@data-burnout-map and @data-map-mode="edit"]')->length === 2 && $page->query('//link[@href="assets/css/map.css"]')->length === 1 && $page->query('//script[@src="assets/js/admin_mapainteractivo.js"]/preceding-sibling::script[@src="assets/js/map.js"]')->length === 1, 'Administración usa el componente y carga su núcleo antes del adaptador');
    $seenIds = [];
    foreach ($page->query('//*[@id]') as $element) {
        $elementId = $element->getAttribute('id');
        if (isset($seenIds[$elementId])) throw new RuntimeException('Identificador HTML duplicado en HQ.');
        $seenIds[$elementId] = true;
    }
    hq_check(true, 'HQ no tiene identificadores HTML duplicados');
    foreach ($page->query('//*[@role="dialog"]') as $dialog) {
        $labelId = $dialog->getAttribute('aria-labelledby');
        if ($labelId === '' || !isset($seenIds[$labelId])) throw new RuntimeException('Dialogo sin titulo accesible en HQ.');
    }
    hq_check(true, 'Los dialogos HQ referencian titulos existentes');
    $scriptRemoveActions = $page->query('//*[@data-hq-script-remove-popup]//*[contains(@class,"burnout-popup__actions--split")]/button');
    hq_check($scriptRemoveActions->length === 2
        && trim($scriptRemoveActions->item(0)->textContent) === 'Cancelar'
        && trim($scriptRemoveActions->item(1)->textContent) === 'Aceptar', 'La papelera del guion confirma con Cancelar y Aceptar en ese orden');
    hq_check($page->query('//*[@data-hq-catalog-editor-popup]//form[@data-hq-form="catalog_save"]')->length === 1 && $page->query('//*[@data-hq-catalog]//form')->length === 0, 'Editor unico dentro de su popup');
    hq_check($page->query('//*[@data-hq-catalog-browser="import"]//*[@data-hq-table-size]')->length === 0 && $page->query('//*[@data-hq-catalog-browser="manage"]//*[@data-hq-table-size]')->length === 1, 'Importar mantiene cinco filas fijas y Gestionar permite elegir');
    $page = hq_page($alpha, 'hq_equipo.php');
    hq_check($page->query('//main')->length === 1 && $page->query('//*[@data-hq-form="login"]')->length === 1 && $page->query('//*[@data-map-panel="ajustes"]')->length === 0, 'Carga de enlace sin herramientas administrativas');
    hq_check($page->query('//link[@href="assets/css/map.css"]')->length === 1 && $page->query('//script[@src="assets/js/hq.js"]/preceding-sibling::script[@src="assets/js/map.js"]')->length === 1, 'Enlace HQ carga el mismo CSS y núcleo compartido antes de HQ');
    hq_check($page->query('//details[contains(@class,"hq-team-roster") and not(@open)]')->length === 1, 'Jugadores plegado por defecto en el enlace');
    hq_check($page->query('//*[@data-hq-signal and @hidden]')->length === 1, 'Indicador de canal oculto en el enlace');
    hq_check($page->query('//*[@data-hq-role-choice]')->length === 5 && $page->query('//*[@data-hq-role-popup]//select')->length === 0, 'Popup con cinco iconos y sin selector');
    hq_check($page->query('//details[contains(@class,"hq-team-map-section")]/preceding-sibling::details[1][@data-map-panel="misiones"]')->length === 1, 'Mapa del enlace colocado debajo de Misiones');
    hq_check($page->query('//*[@data-burnout-map and @data-map-mode="readonly"]//*[@data-map-action]')->length === 3 && $page->query('//*[@data-burnout-map and @data-map-mode="readonly"]//canvas')->length === 0 && $page->query('//*[@data-burnout-map and @data-map-mode="readonly"]//*[@data-map-tool]')->length === 0, 'Componente de mapa en lectura con zoom y pantalla completa, sin editor');
    hq_check($page->query('//details[@data-map-panel="canales"]/summary/h2[text()="Canales"]')->length === 1, 'El enlace muestra Canales');
    [$status] = hq_request($alpha, 'list');
    hq_check($status === 401, 'Sin sesión administrativa no se enumeran partidas');
    $today = new DateTimeImmutable(burnout_hq_today(), new DateTimeZone('Europe/Madrid'));
    $pastEvent = hq_event($today->modify('-1 day')->format('Y-m-d'));
    $todayEvent = hq_event($today->format('Y-m-d'));
    $afternoonEvent = hq_event($today->format('Y-m-d'), 'T');
    $futureEvent = hq_event($today->modify('+1 day')->format('Y-m-d'));
    [$status, $listed] = hq_request($admin, 'list');
    $available = array_map('intval', array_column($listed['operations'], 'event_id'));
    hq_check(!in_array($pastEvent, $available, true) && in_array($todayEvent, $available, true) && in_array($futureEvent, $available, true), 'El selector común incluye hoy y futuro, excluyendo eventos pasados');
    $sameDay = array_values(array_filter($listed['operations'], static fn(array $event): bool => in_array((int) $event['event_id'], [$todayEvent, $afternoonEvent], true)));
    hq_check(count($sameDay) === 2 && $sameDay[0]['time_slot'] === 'M' && $sameDay[1]['time_slot'] === 'T', 'Los turnos del mismo día permanecen separados y ordenados');
    [$status] = hq_request($admin, 'select', ['event_id' => $pastEvent], true);
    hq_check($status === 422, 'El servidor rechaza seleccionar un evento pasado');
    [$status] = hq_request($admin, 'select', ['event_id' => 0], true);
    hq_check($status === 422, 'El servidor rechaza eventos inexistentes');
    [$status] = hq_request($admin, 'create', ['title' => 'Partida independiente'], true);
    hq_check($status === 422, 'El HQ ya no permite crear partidas independientes');
    [$status, $data] = hq_request($admin, 'select', ['event_id' => $todayEvent], true);
    $id = (int) ($data['operation_id'] ?? 0);
    if ($id) { $operations[] = $id; }
    hq_check($status === 200 && $id > 0, 'Selección de evento con operación HQ vinculada');
    [$status, $again] = hq_request($admin, 'select', ['event_id' => $todayEvent], true);
    hq_check((int) $again['operation_id'] === $id, 'Una única operación por evento al volver a seleccionarlo');
    $pdo->prepare('UPDATE events SET title = ? WHERE id = ?')->execute(['HQ TEST actualizado', $todayEvent]);
    [$status, $state] = hq_request($admin, 'state', ['operation_id' => $id, 'channel' => 'alpha']);
    hq_check($state['operation']['title'] === 'HQ TEST actualizado' && (int) $state['operation']['event_id'] === $todayEvent, 'Nombre y fecha se consultan desde el calendario');
    [$status] = hq_request($admin, 'settings', ['operation_id' => $id, 'csrf_token' => 'incorrecto'], true);
    hq_check($status === 403, 'Protección CSRF en acciones POST');
    foreach (['1 OR 1=1', ['1'], '-1', '1.5'] as $invalidId) {
        [$status] = hq_request($admin, 'state', ['operation_id' => $invalidId, 'channel' => 'alpha']);
        hq_check($status === 422, 'Rechaza identificadores no enteros antes de consultar SQL');
    }
    [$status] = hq_request($admin, 'state', ['operation_id' => $id, 'channel' => 'alpha', 'after' => ['1']]);
    hq_check($status === 422, 'Rechaza cursores mal formados');
    foreach (['alpha', 'bravo'] as $team) {
        [$status, $before] = hq_request($admin, 'access_view', ['operation_id' => $id, 'team' => $team]);
        hq_check($status === 200 && !$before['has_code'] && $before['code'] === null, 'Consultar no genera el código de ' . $team);
        [$status, $access] = hq_request($admin, 'access', ['operation_id' => $id, 'team' => $team], true);
        [$status, $view] = hq_request($admin, 'access_view', ['operation_id' => $id, 'team' => $team]);
        hq_check($status === 200 && $view['has_code'] && $view['code'] === $access['code'], 'Consulta el código vigente de ' . $team);
        $viewer = $team === 'alpha' ? $mapAlpha : hq_session();
        [$status, $mapLogin] = hq_request($viewer, 'login', ['view' => 'map', 'code' => $access['code']], true);
        hq_check($status === 200 && $mapLogin['team'] === $team, 'El visor acepta el código de ' . $team);
        [$status] = hq_request($viewer, 'team_map', ['view' => 'map']);
        hq_check($status === 200, 'El visor consulta su mapa sin identificar la partida en la URL');
        [$status] = hq_request($viewer, 'state', ['view' => 'map']);
        hq_check($status === 403, 'La API del visor se limita al mapa');
        [$status] = hq_request($viewer, 'state', ['operation_id' => $id], false, true);
        hq_check($status === 401, 'La sesión del visor no autoriza el enlace completo');
        if ($team === 'alpha') $mapAlpha = $viewer;
        $session = &$alpha;
        if ($team === 'bravo') { unset($session); $session = &$bravo; }
        [$status] = hq_request($session, 'login', ['operation_id' => $id, 'team' => $team, 'code' => $access['code']], true, true);
        hq_check($status === 200, 'Acceso de enlace ' . $team);
        [$status] = hq_request($session, 'access_view', ['operation_id' => $id, 'team' => $team], false, true);
        hq_check($status === 403, 'El enlace no puede consultar códigos');
        [$status, $codeLogin] = hq_request($session, 'login', ['code' => $access['code']], true, true);
        hq_check($status === 200 && (int) $codeLogin['operation_id'] === $id && $codeLogin['team'] === $team, 'Acceso solo con codigo identifica partida y equipo');
        [$status, $restored] = hq_request($session, 'state', ['channel' => $team], false, true);
        hq_check($status === 200 && (int) $restored['operation']['id'] === $id, 'Recupera la partida desde la sesion sin identificador');
        unset($session);
        foreach (['draft', 'active'] as $missionStatus) {
            [$status] = hq_request($admin, 'mission', ['operation_id' => $id, 'team' => $team, 'title' => $team . ' ' . $missionStatus, 'briefing' => '<script>prueba</script>', 'status' => $missionStatus], true);
            hq_check($status === 200, 'Misión ' . $team . ' ' . $missionStatus);
            if ($missionStatus === 'active') {
                $pendingId = $pdo->query('SELECT MAX(id) FROM hq_missions')->fetchColumn();
                hq_check($pdo->query('SELECT status FROM hq_missions WHERE id = ' . (int) $pendingId)->fetchColumn() === 'draft', 'Crear siempre deja la mision pendiente');
                [$status] = hq_request($admin, 'mission_status', ['operation_id' => $id, 'mission_id' => $pendingId, 'status' => 'active'], true);
                hq_check($status === 200, 'HQ inicia la mision pendiente');
                $otherId = $pdo->query('SELECT MAX(id) FROM hq_missions WHERE id < ' . (int) $pendingId)->fetchColumn();
                [$status] = hq_request($admin, 'mission_status', ['operation_id' => $id, 'mission_id' => $otherId, 'status' => 'active'], true);
                hq_check($status === 422, 'No permite dos misiones en curso por equipo');
            }
        }
    }
    // Jugadores: datos ficticios, siempre eliminados por finally.
    foreach ([$todayEvent, $todayEvent, $afternoonEvent] as $testEvent) {
        $pdo->prepare('INSERT INTO registrations (event_id, email, phone, accepted_rules) VALUES (?, ?, ?, 1)')->execute([$testEvent, 'hq-players@example.invalid', '600000000']);
        $registrationId = (int) $pdo->lastInsertId();
        $playerRegistrations[] = $registrationId;
        foreach (['Fusilero', 'Apoyo'] as $role) {
            $pdo->prepare('INSERT INTO registration_attendees (registration_id, event_id, full_name, document, weapon_role) VALUES (?, ?, ?, ?, ?)')->execute([$registrationId, $testEvent, 'Jugador ficticio', bin2hex(random_bytes(10)), $role]);
        }
    }
    $playersPayload = ['operation_id' => $id];
    [$status, $players] = hq_request($admin, 'players', $playersPayload);
    hq_check($status === 200 && count($players['groups']) === 2, 'Jugadores aislados por partida');
    hq_check($players['groups'][0]['points'] === 4 && $players['groups'][0]['team'] === 'alpha' && count($players['groups'][0]['players']) === 2, 'Roles, puntos y equipo inicial por inscripción');
    hq_check(!isset($players['groups'][0]['players'][0]['document']) && !isset($players['groups'][0]['email']), 'Jugadores no transmite documentos ni contactos');
    [$status] = hq_request($alpha, 'players', $playersPayload, false, true);
    hq_check($status === 403, 'El enlace no recibe jugadores');
    [$status, $teamState] = hq_request($alpha, 'state', $playersPayload + ['channel' => 'bravo'], false, true);
    hq_check($status === 200 && $teamState['roster']['team'] === 'alpha' && $teamState['roster']['count'] === 4, 'El enlace recibe solo su plantilla aunque manipule el canal');
    hq_check(array_keys($teamState['roster']['players'][0]) === ['id', 'name', 'role', 'team_name', 'tactical_role'], 'La plantilla del enlace incluye equipo y función, sin documentos ni contactos');
    $alphaPlayer = $teamState['roster']['players'][0]['id'];
    $absentId = $players['groups'][0]['players'][1]['id'];
    $absence = $playersPayload + ['registration_id' => $playerRegistrations[0], 'player_id' => $absentId];
    [$status] = hq_request($alpha, 'player_attendance', $absence + ['absent' => '1'], true, true);
    hq_check($status === 403, 'El enlace no puede cambiar la asistencia');
    [$status, $withAbsence] = hq_request($admin, 'player_attendance', $absence + ['absent' => '1'], true);
    hq_check($status === 200 && $withAbsence['groups'][0]['points'] === 1 && $withAbsence['groups'][0]['players'][1]['absent'] === true, 'La ausencia se guarda y descuenta los puntos');
    [$status, $withAbsence] = hq_request($admin, 'players_move', $playersPayload + ['registration_id' => $playerRegistrations[0], 'team' => 'bravo'], true);
    hq_check($status === 200 && $withAbsence['groups'][0]['team'] === 'bravo' && $withAbsence['groups'][0]['players'][1]['absent'] === true, 'La ausencia se traslada con su inscripción');
    [$status, $withoutAbsent] = hq_request($bravo, 'state', $playersPayload, false, true);
    hq_check($status === 200 && $withoutAbsent['roster']['count'] === 1 && !in_array($absentId, array_column($withoutAbsent['roster']['players'], 'id'), true), 'La plantilla del enlace excluye al ausente');
    [$status, $restored] = hq_request($admin, 'player_attendance', $absence + ['absent' => '0'], true);
    hq_check($status === 200 && $restored['groups'][0]['points'] === 4 && $restored['groups'][0]['players'][1]['absent'] === false, 'Habilitar devuelve al jugador y recupera sus puntos');
    hq_request($admin, 'players_move', $playersPayload + ['registration_id' => $playerRegistrations[0], 'team' => 'alpha'], true);
    foreach (['TL', 'Ingeniero', 'Radio Operator', 'Segundo TL', 'Medico', ''] as $function) {
        [$status, $roleResult] = hq_request($alpha, 'player_role', $playersPayload + ['player_id' => $alphaPlayer, 'tactical_role' => $function], true, true);
        hq_check($status === 200 && $roleResult['roster']['players'][0]['tactical_role'] === ($function === '' ? null : $function), 'El enlace asigna y retira su función: ' . ($function ?: 'ninguna'));
        hq_check($roleResult['roster']['players'][0]['role'] === 'Fusilero', 'La función no modifica el rol de arma');
    }
    $ownPlayers = array_column($roleResult['roster']['players'], 'id');
    foreach (['TL', 'Segundo TL', 'Ingeniero', 'Radio Operator'] as $uniqueRole) {
        hq_request($alpha, 'player_role', $playersPayload + ['player_id' => $ownPlayers[0], 'tactical_role' => $uniqueRole], true, true);
        [$status, $roleResult] = hq_request($alpha, 'player_role', $playersPayload + ['player_id' => $ownPlayers[1], 'tactical_role' => $uniqueRole], true, true);
        $assigned = array_values(array_filter($roleResult['roster']['players'], static fn(array $player): bool => $player['tactical_role'] === $uniqueRole));
        hq_check($status === 200 && count($assigned) === 1 && $assigned[0]['id'] === $ownPlayers[1], 'Reasignar función única retira la anterior: ' . $uniqueRole);
    }
    foreach (array_slice($ownPlayers, 0, 2) as $playerId) {
        [$status] = hq_request($alpha, 'player_role', $playersPayload + ['player_id' => $playerId, 'tactical_role' => 'Medico'], true, true);
        hq_check($status === 200, 'Permite hasta dos médicos');
    }
    [$status] = hq_request($alpha, 'player_role', $playersPayload + ['player_id' => $ownPlayers[2], 'tactical_role' => 'Medico'], true, true);
    hq_check($status === 422, 'Rechaza un tercer médico sin quitar los anteriores');
    [$status, $roleResult] = hq_request($alpha, 'state', $playersPayload + ['channel' => 'alpha'], false, true);
    hq_check(count(array_filter($roleResult['roster']['players'], static fn(array $player): bool => $player['tactical_role'] === 'Medico')) === 2, 'Los dos médicos se conservan tras rechazar el tercero');
    foreach ($ownPlayers as $playerId) hq_request($alpha, 'player_role', $playersPayload + ['player_id' => $playerId, 'tactical_role' => ''], true, true);
    foreach ([0 => 'Medico', 1 => 'Radio Operator', 2 => 'TL'] as $position => $assignedRole) {
        hq_request($alpha, 'player_role', $playersPayload + ['player_id' => $ownPlayers[$position], 'tactical_role' => $assignedRole], true, true);
    }
    [$status, $ordered] = hq_request($alpha, 'state', $playersPayload + ['channel' => 'alpha'], false, true);
    hq_check($status === 200 && array_column($ordered['roster']['players'], 'tactical_role') === ['TL', 'Radio Operator', 'Medico', null], 'Lista ordenada por función con los no asignados al final');
    foreach ($ownPlayers as $playerId) hq_request($alpha, 'player_role', $playersPayload + ['player_id' => $playerId, 'tactical_role' => ''], true, true);
    foreach ([['player_id' => ['1'], 'tactical_role' => 'TL'], ['player_id' => $alphaPlayer, 'tactical_role' => ['TL']], ['player_id' => $alphaPlayer, 'tactical_role' => 'Otro']] as $invalidRole) {
        [$status] = hq_request($alpha, 'player_role', $playersPayload + $invalidRole, true, true);
        hq_check($status === 422, 'Valida identificador y función en servidor');
    }
    [$status] = hq_request($bravo, 'player_role', $playersPayload + ['player_id' => $alphaPlayer, 'tactical_role' => 'TL', 'team' => 'alpha'], true, true);
    hq_check($status === 403, 'Bravo no modifica jugadores de Alpha aunque manipule el equipo');
    [$status] = hq_request($alpha, 'player_role', $playersPayload + ['player_id' => $alphaPlayer, 'tactical_role' => 'TL', 'csrf_token' => 'incorrecto'], true, true);
    hq_check($status === 403, 'CSRF protege funciones de jugadores');
    [$status] = hq_request($alpha, 'player_role', $playersPayload + ['player_id' => $alphaPlayer, 'tactical_role' => 'TL'], false, true);
    hq_check($status === 405, 'Cambiar función exige POST');
    [$status, $teamState] = hq_request($bravo, 'state', $playersPayload + ['channel' => 'alpha'], false, true);
    hq_check($status === 200 && $teamState['roster']['team'] === 'bravo' && $teamState['roster']['count'] === 0, 'Bravo no recibe los jugadores de Alpha');
    foreach (['players_move', 'players_balance'] as $playersAction) {
        [$status] = hq_request($alpha, $playersAction, $playersPayload, true, true);
        hq_check($status === 403, 'El enlace no modifica jugadores: ' . $playersAction);
        [$status] = hq_request($admin, $playersAction, $playersPayload + ['csrf_token' => 'incorrecto'], true);
        hq_check($status === 403, 'CSRF de jugadores: ' . $playersAction);
        [$status] = hq_request($admin, $playersAction, $playersPayload);
        hq_check($status === 405, 'Las mutaciones de jugadores exigen POST');
    }
    foreach ([['registration_id' => ['1'], 'team' => 'bravo'], ['registration_id' => $playerRegistrations[2], 'team' => 'bravo'], ['registration_id' => $playerRegistrations[0], 'team' => 'otro']] as $invalidMove) {
        [$status] = hq_request($admin, 'players_move', $playersPayload + $invalidMove, true);
        hq_check($status === 422, 'Rechaza traslado inválido o de otra partida');
    }
    [$status, $moved] = hq_request($admin, 'players_move', $playersPayload + ['registration_id' => $playerRegistrations[0], 'team' => 'bravo'], true);
    hq_check($status === 200 && $moved['groups'][0]['team'] === 'bravo' && count($moved['groups'][0]['players']) === 2, 'Traslado manual conserva la inscripción completa');
    [$status] = hq_request($alpha, 'player_role', $playersPayload + ['player_id' => $alphaPlayer, 'tactical_role' => 'TL'], true, true);
    hq_check($status === 403, 'El equipo anterior pierde permiso al trasladar al jugador');
    [$status, $roleResult] = hq_request($bravo, 'player_role', $playersPayload + ['player_id' => $alphaPlayer, 'tactical_role' => 'Ingeniero'], true, true);
    hq_check($status === 200 && $roleResult['roster']['players'][0]['tactical_role'] === 'Ingeniero', 'El nuevo equipo puede asignar la función');
    foreach ([&$alpha, &$bravo] as &$teamSession) {
        [$status, $teamState] = hq_request($teamSession, 'state', $playersPayload + ['channel' => 'alpha'], false, true);
        hq_check($status === 200 && $teamState['roster']['count'] === 2, 'El enlace actualiza su plantilla tras un traslado');
    }
    unset($teamSession);
    [$status, $balanced] = hq_request($admin, 'players_balance', $playersPayload, true);
    hq_check($status === 200 && $balanced['groups'][0]['team'] !== $balanced['groups'][1]['team'], 'Generador equilibra dos inscripciones de igual composición');
    [$status, $reloaded] = hq_request($admin, 'players', $playersPayload);
    hq_check($reloaded['groups'] === $balanced['groups'], 'El reparto persiste al volver a consultar');
    $query = $pdo->prepare('SELECT tactical_role FROM registration_attendees WHERE id = ?');
    $query->execute([$alphaPlayer]);
    hq_check($query->fetchColumn() === 'Ingeniero', 'Reequilibrar conserva la función asignada');
    $firstGroup = $balanced['groups'][0];
    $secondGroup = $balanced['groups'][1];
    $firstSession = $firstGroup['team'] === 'alpha' ? $alpha : $bravo;
    $secondSession = $secondGroup['team'] === 'alpha' ? $alpha : $bravo;
    hq_request($firstSession, 'player_role', $playersPayload + ['player_id' => $firstGroup['players'][0]['id'], 'tactical_role' => 'TL'], true, true);
    hq_request($secondSession, 'player_role', $playersPayload + ['player_id' => $secondGroup['players'][0]['id'], 'tactical_role' => 'TL'], true, true);
    hq_request($admin, 'players_move', $playersPayload + ['registration_id' => $firstGroup['id'], 'team' => $secondGroup['team']], true);
    [$status, $merged] = hq_request($secondSession, 'state', $playersPayload + ['channel' => 'alpha'], false, true);
    $leaders = array_values(array_filter($merged['roster']['players'], static fn(array $player): bool => $player['tactical_role'] === 'TL'));
    hq_check(count($leaders) === 1 && $leaders[0]['id'] === $secondGroup['players'][0]['id'], 'Trasladar conserva al TL del destino y retira el duplicado entrante');
    [$status, $balancedAgain] = hq_request($admin, 'players_balance', $playersPayload, true);
    foreach ($balancedAgain['groups'] as $group) {
        $doctorSession = $group['team'] === 'alpha' ? $alpha : $bravo;
        foreach ($group['players'] as $player) hq_request($doctorSession, 'player_role', $playersPayload + ['player_id' => $player['id'], 'tactical_role' => 'Medico'], true, true);
    }
    hq_request($admin, 'players_move', $playersPayload + ['registration_id' => $firstGroup['id'], 'team' => $secondGroup['team']], true);
    [$status, $merged] = hq_request($secondSession, 'state', $playersPayload + ['channel' => 'alpha'], false, true);
    hq_check(count(array_filter($merged['roster']['players'], static fn(array $player): bool => $player['tactical_role'] === 'Medico')) === 2, 'Trasladar grupos conserva como máximo dos médicos');
    $pdo->prepare("UPDATE hq_operations SET status = 'closed' WHERE id = ?")->execute([$id]);
    [$status] = hq_request($alpha, 'player_role', $playersPayload + ['player_id' => $alphaPlayer, 'tactical_role' => 'TL'], true, true);
    hq_check($status === 422, 'La partida cerrada bloquea funciones de jugadores');
    foreach (['players_move', 'players_balance'] as $playersAction) {
        [$status] = hq_request($admin, $playersAction, $playersPayload + ['registration_id' => $playerRegistrations[0], 'team' => 'alpha'], true);
        hq_check($status === 422, 'Partida cerrada rechaza cambios de jugadores');
    }
    $pdo->prepare("UPDATE hq_operations SET status = 'active' WHERE id = ?")->execute([$id]);
    $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';
    [$status] = hq_request($admin, 'map_save', ['operation_id' => $id, 'annotations' => $png], true);
    hq_check($status === 200, 'Guarda anotaciones del mapa');
    [$status, $mapData] = hq_request($admin, 'map', ['operation_id' => $id]);
    hq_check($status === 200 && $mapData['annotations'] === $png, 'Recupera las anotaciones persistidas');
    [$status] = hq_request($alpha, 'map', ['operation_id' => $id], false, true);
    hq_check($status === 403, 'El enlace no accede al mapa administrativo');
    [$status] = hq_request($admin, 'map_save', ['operation_id' => $id, 'annotations' => 'imagen invalida'], true);
    hq_check($status === 422, 'Rechaza anotaciones invalidas');
    [$status] = hq_request($admin, 'map_save', ['operation_id' => $id, 'annotations' => $png, 'csrf_token' => 'incorrecto'], true);
    hq_check($status === 403, 'CSRF protege el mapa');
    [$status] = hq_request($alpha, 'map_save', ['operation_id' => $id, 'annotations' => $png], true, true);
    hq_check($status === 403, 'El enlace no puede escribir el mapa');
    [$status] = hq_request($admin, 'map_save', ['operation_id' => $id, 'annotations' => ['invalido']], true);
    hq_check($status === 422, 'Rechaza mapas con tipo incorrecto');
    $oversize = base64_decode(substr($png, 22));
    $oversize = substr_replace($oversize, pack('N', 2001), 16, 4);
    [$status] = hq_request($admin, 'map_save', ['operation_id' => $id, 'annotations' => 'data:image/png;base64,' . base64_encode($oversize)], true);
    hq_check($status === 422, 'Rechaza dimensiones de imagen superiores al limite');
    [$status, $state] = hq_request($alpha, 'state', ['operation_id' => $id, 'channel' => 'bravo'], false, true);
    hq_check($status === 200 && $state['channel'] === 'alpha' && count($state['missions']) === 1 && $state['missions'][0]['team'] === 'alpha', 'Alpha no ve Bravo ni borradores aunque manipule el canal');
    $missionId = $state['missions'][0]['id'];
    hq_check(!array_intersect(['catalog_id', 'is_imported', 'category'], array_keys($state['missions'][0])), 'El enlace no recibe metadatos internos del catalogo');
    [$status] = hq_request($alpha, 'state', ['operation_id' => $id + 100000, 'channel' => 'alpha'], false, true);
    hq_check($status === 401, 'El enlace no accede a otras partidas');
    [$status] = hq_request($alpha, 'mission', ['operation_id' => $id], true, true);
    hq_check($status === 403, 'El enlace no crea misiones');
    [$status] = hq_request($bravo, 'ack', ['operation_id' => $id, 'mission_id' => $missionId], true, true);
    [$status, $state] = hq_request($alpha, 'state', ['operation_id' => $id, 'channel' => 'alpha'], false, true);
    hq_check($state['missions'][0]['acknowledged_at'] === null, 'Bravo no confirma misiones de Alpha');
    hq_request($alpha, 'ack', ['operation_id' => $id, 'mission_id' => $missionId], true, true);
    [$status, $state] = hq_request($alpha, 'state', ['operation_id' => $id, 'channel' => 'alpha'], false, true);
    hq_check($state['missions'][0]['acknowledged_at'] !== null, 'Confirmación de recepción persistente');
    [$status] = hq_request($alpha, 'mission_update', ['operation_id' => $id, 'mission_id' => $missionId, 'title' => 'No autorizado', 'briefing' => 'No autorizado'], true, true);
    hq_check($status === 403, 'El enlace no edita guiones');
    [$status] = hq_request($admin, 'mission_update', ['operation_id' => $id, 'mission_id' => $missionId, 'title' => 'Guion actualizado', 'briefing' => 'Objetivos actualizados'], true);
    hq_check($status === 200, 'HQ puede editar un guion existente');
    [$status, $state] = hq_request($alpha, 'state', ['operation_id' => $id, 'channel' => 'alpha'], false, true);
    hq_check(count($state['missions']) === 1 && (int) $state['missions'][0]['id'] === (int) $missionId && $state['missions'][0]['briefing'] === 'Objetivos actualizados' && $state['missions'][0]['status'] === 'active' && $state['missions'][0]['acknowledged_at'] === null, 'Editar conserva misión y estado y solicita confirmar la nueva versión');
    [$status] = hq_request($admin, 'mission_update', ['operation_id' => $id, 'mission_id' => $missionId + 100000, 'title' => 'No existe', 'briefing' => 'Prueba'], true);
    hq_check($status === 404, 'Editar rechaza misiones ajenas o inexistentes');
    hq_request($alpha, 'ack', ['operation_id' => $id, 'mission_id' => $missionId], true, true);
    [$status, $catalogState] = hq_request($admin, 'catalog');
    hq_check($status === 200 && count($catalogState['missions']) >= 45, 'Catálogo inicial con las 45 misiones y sus variantes');
    [$status] = hq_request($alpha, 'catalog', ['operation_id' => $id], false, true);
    hq_check($status === 403, 'El enlace no puede consultar el catálogo de HQ');
    $rojMission = [
        'catalog_id' => '',
        'title' => 'ASALTO A ROJ — ATAQUE',
        'category' => 'Ataque a posiciones',
        'briefing' => <<<'BRIEFING'
El fuerte ROJ ha sido ocupado por fuerzas hostiles, han tomado el control y nos estan bloqueando la entrada de vechiculos a la zona.

Vuestra misión es recuperar la fortificación a cualquier precio. Las fuerzas atacantes deberán superar la resistencia enemiga, conquistar el fuerte y asegurarlo levantando la bandera del equipo.
BRIEFING,
    ];
    $findMission = $pdo->prepare('SELECT id FROM hq_mission_catalog WHERE content_hash = ?');
    $findMission->execute([hash('sha256', $rojMission['title'] . "\n" . $rojMission['briefing'])]);
    if ($findMission->fetchColumn() !== false) {
        $rojMission['title'] .= ' TEST ' . bin2hex(random_bytes(5));
    }
    [$status] = hq_request($admin, 'catalog_save', array_replace($rojMission, ['catalog_id' => ['']]), true);
    hq_check($status === 422, 'Guardar misión rechaza un identificador con formato de array');
    [$status, $createdRojMission] = hq_request($admin, 'catalog_save', $rojMission, true);
    $rojMissionId = (int) ($createdRojMission['catalog_id'] ?? 0);
    hq_check($status === 200 && $rojMissionId > 0, 'Nueva misión guarda el caso ASALTO A ROJ con catalog_id vacío');
    $readMission = $pdo->prepare('SELECT title, category, briefing FROM hq_mission_catalog WHERE id = ?');
    $readMission->execute([$rojMissionId]);
    hq_check($readMission->fetch() === array_intersect_key($rojMission, array_flip(['title', 'category', 'briefing'])), 'Nueva misión conserva el título, la categoría y el guion multilínea');
    $testTitle = 'HQ CATALOGO TEST ' . bin2hex(random_bytes(5));
    [$status, $createdCatalog] = hq_request($admin, 'catalog_save', ['title' => $testTitle, 'briefing' => 'Guion de catálogo de prueba'], true);
    $catalogId = (int) $createdCatalog['catalog_id'];
    $catalogCreated[] = $catalogId;
    hq_check($status === 200 && $catalogId > 0, 'Ajustes crea una misión de catálogo sin depender de un evento');
    $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    $missionPng = 'data:image/png;base64,' . base64_encode("\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', 1600, 1131, 8, 6, 0, 0, 0)) . $chunk('IDAT', gzcompress(str_repeat("\0", (1600 * 4 + 1) * 1131))) . $chunk('IEND', ''));
    [$status, $emptyMap] = hq_request($admin, 'catalog_map', ['catalog_id' => $catalogId]);
    hq_check($status === 200 && $emptyMap['annotations'] === null, 'Misión nueva sin dibujo heredado');
    [$status] = hq_request($admin, 'catalog_map_save', ['catalog_id' => $catalogId, 'annotations' => $missionPng], true);
    hq_check($status === 200, 'Guarda mapa independiente de la misión');
    [$status, $storedMap] = hq_request($admin, 'catalog_map', ['catalog_id' => $catalogId]);
    hq_check($status === 200 && $storedMap['annotations'] === $missionPng, 'Recupera exactamente el PNG guardado');
    [$status] = hq_request($alpha, 'catalog_map', ['operation_id' => $id, 'catalog_id' => $catalogId], false, true);
    hq_check($status === 403, 'Enlace de equipo no recibe mapas del catálogo');
    [$status] = hq_request($alpha, 'catalog_map_save', ['operation_id' => $id, 'catalog_id' => $catalogId, 'annotations' => $missionPng], true, true);
    hq_check($status === 403, 'Enlace de equipo no escribe mapas del catálogo');
    [$status] = hq_request($admin, 'catalog_map_save', ['catalog_id' => $catalogId, 'annotations' => $missionPng, 'csrf_token' => 'incorrecto'], true);
    hq_check($status === 403, 'CSRF protege el mapa de misión');
    foreach ([['catalog_id' => ['1'], 'annotations' => $missionPng], ['catalog_id' => $catalogId, 'annotations' => $png], ['catalog_id' => $catalogId, 'annotations' => ['PNG']]] as $invalidMap) {
        [$status] = hq_request($admin, 'catalog_map_save', $invalidMap, true);
        hq_check($status === 422, 'Valida identificador, tipo y dimensiones del mapa de misión');
    }
    [$status, $draftCatalog] = hq_request($admin, 'catalog_save', ['title' => $testTitle . ' MAPA', 'briefing' => 'Nueva misión con mapa', 'annotations' => $missionPng], true);
    hq_check($status === 200, 'Crea misión nueva y mapa en la misma transacción');
    [$status, $draftMap] = hq_request($admin, 'catalog_map', ['catalog_id' => $draftCatalog['catalog_id']]);
    hq_check($status === 200 && $draftMap['annotations'] === $missionPng, 'Recupera el dibujo de una misión creada con mapa');
    [$status] = hq_request($admin, 'catalog_save', ['catalog_id' => $catalogId, 'title' => $testTitle, 'briefing' => 'Guion de catálogo editado', 'category' => $catalogState['categories'][0], 'mission_type' => 'Reconocimiento'], true);
    hq_check($status === 200, 'Ajustes edita un guion del catálogo');
    [$status, $classified] = hq_request($admin, 'catalog');
    $classifiedItem = array_values(array_filter($classified['missions'], static fn ($mission) => (int) $mission['id'] === $catalogId))[0];
    hq_check($status === 200 && $classifiedItem['category'] === $catalogState['categories'][0], 'El catalogo devuelve la categoria persistida');
    [$status] = hq_request($admin, 'catalog_save', ['catalog_id' => $catalogId, 'title' => $testTitle, 'briefing' => 'Guion de catalogo', 'category' => str_repeat('x', 81)], true);
    hq_check($status === 422, 'Valida el limite de categoria');
    [$status] = hq_request($admin, 'catalog_save', ['catalog_id' => $catalogId, 'title' => $testTitle, 'briefing' => 'Guion de catalogo', 'category' => ['no valido']], true);
    hq_check($status === 422, 'Rechaza categorias invalidas');
    [$status] = hq_request($admin, 'catalog_save', ['catalog_id' => $catalogId, 'title' => $testTitle, 'briefing' => 'Guion de catalogo', 'category' => 'NO EXISTE ' . bin2hex(random_bytes(8))], true);
    hq_check($status === 422, 'Rechaza categorias que no figuran en la tabla');
    [$status] = hq_request($admin, 'catalog_save', ['catalog_id' => $catalogId, 'title' => $testTitle, 'briefing' => ' ', 'csrf_token' => 'incorrecto'], true);
    hq_check($status === 403, 'CSRF protege la gestión del catálogo');
    [$status, $importResult] = hq_request($admin, 'mission', ['operation_id' => $id, 'team' => 'alpha', 'catalog_id' => $catalogId, 'title' => 'Manipulado', 'briefing' => 'Manipulado'], true);
    hq_check($status === 200, 'Importación de una misión desde el catálogo');
    [$status, $adminState] = hq_request($admin, 'state', ['operation_id' => $id, 'channel' => 'alpha']);
    $importedMission = array_values(array_filter($adminState['missions'], static fn ($mission) => $mission['title'] === $testTitle))[0];
    $mapMission = ['operation_id' => $id, 'mission_id' => $importedMission['id']];
    [$status, $preview] = hq_request($admin, 'mission_map_preview', $mapMission);
    hq_check($status === 200 && $preview['annotations'] === $missionPng, 'HQ puede previsualizar el mapa de una misión pendiente');
    [$status] = hq_request($alpha, 'mission_map_preview', $mapMission, false, true);
    hq_check($status === 403, 'El enlace no puede usar la previsualización administrativa');
    $updatedPng = 'data:image/png;base64,' . base64_encode("\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', 1600, 1131, 8, 6, 0, 0, 0)) . $chunk('IDAT', gzcompress(str_repeat("\0" . str_repeat("\xff", 1600 * 4), 1131))) . $chunk('IEND', ''));
    $mapUpdate = $mapMission + ['annotations' => $updatedPng];
    [$status] = hq_request($alpha, 'mission_map_save', $mapUpdate, true, true);
    hq_check($status === 403, 'El enlace no puede guardar el mapa del guion');
    [$status] = hq_request($admin, 'mission_map_save', $mapUpdate + ['csrf_token' => 'incorrecto'], true);
    hq_check($status === 403, 'Guardar el mapa desde el guion requiere CSRF');
    [$status] = hq_request($admin, 'mission_map_save', $mapUpdate, true);
    [$previewStatus, $preview] = hq_request($admin, 'mission_map_preview', $mapMission);
    hq_check($status === 200 && $previewStatus === 200 && $preview['annotations'] === $updatedPng, 'Gestionar guion guarda el nuevo dibujo de la misión asignada');
    $missionPng = $updatedPng;
    [$status] = hq_request($admin, 'mission_map_reveal', $mapMission, true);
    hq_check($status === 422, 'HQ no comparte el mapa de una misión pendiente');
    hq_check($importResult['mission_id'] === (int) $importedMission['id'] && $importedMission['category'] === $catalogState['categories'][0] && $importedMission['team'] === 'alpha' && $importedMission['status'] === 'draft', 'La importación directa devuelve la misión pendiente y su categoría se muestra en el guion');
    $previousActive = array_values(array_filter($adminState['missions'], static fn ($mission) => $mission['team'] === 'alpha' && $mission['status'] === 'active'));
    foreach ($previousActive as $activeMission) hq_request($admin, 'mission_status', ['operation_id' => $id, 'mission_id' => $activeMission['id'], 'status' => 'reset'], true);
    hq_request($admin, 'mission_status', ['operation_id' => $id, 'mission_id' => $importedMission['id'], 'status' => 'active'], true);
    [$status, $lockedMap] = hq_request($alpha, 'team_map', ['operation_id' => $id], false, true);
    [$stateStatus, $lockedState] = hq_request($alpha, 'state', ['operation_id' => $id], false, true);
    hq_check($status === 200 && $stateStatus === 200 && $lockedMap['mission_map'] === null && $lockedState['mission_map'] === null, 'La misión en curso empieza con el dibujo bloqueado');
    [$status] = hq_request($alpha, 'mission_map_reveal', $mapMission, true, true);
    hq_check($status === 403, 'El enlace no puede compartir su propio mapa');
    [$status] = hq_request($admin, 'mission_map_reveal', $mapMission + ['csrf_token' => 'incorrecto'], true);
    hq_check($status === 403, 'Compartir el mapa requiere CSRF');
    [$status] = hq_request($admin, 'mission_map_reveal', $mapMission, true);
    hq_check($status === 200, 'HQ comparte el mapa de la misión en curso');
    [$mapStatus, $teamMap] = hq_request($alpha, 'team_map', ['operation_id' => $id, 'team' => 'bravo', 'catalog_id' => $draftCatalog['catalog_id']], false, true);
    hq_check($mapStatus === 200 && $teamMap['mission_map']['mission_id'] === (int) $importedMission['id'] && $teamMap['mission_map']['annotations'] === $missionPng, 'El enlace recibe el mapa de su misión activa e ignora identificadores manipulados');
    [$status, $playerMap] = hq_request($mapAlpha, 'team_map', ['view' => 'map']);
    hq_check($status === 200 && $playerMap['mission_map']['annotations'] === $missionPng, 'El visor recibe el mapa compartido con su equipo');
    [$mapStatus, $teamMapState] = hq_request($alpha, 'state', ['operation_id' => $id], false, true);
    hq_check($mapStatus === 200 && $teamMapState['mission_map']['version'] === hash('sha256', base64_decode(substr($missionPng, 22))) && !array_key_exists('annotations', $teamMapState['mission_map']), 'El sondeo solo incluye identidad y versión del mapa propio');
    [$mapStatus, $otherMap] = hq_request($bravo, 'team_map', ['operation_id' => $id, 'team' => 'alpha', 'mission_id' => $importedMission['id']], false, true);
    hq_check($mapStatus === 200 && ($otherMap['mission_map']['mission_id'] ?? null) !== (int) $importedMission['id'] && ($otherMap['mission_map']['annotations'] ?? null) === null, 'Bravo no recibe el mapa de Alpha');
    [$mapStatus] = hq_request($alpha, 'team_map', ['operation_id' => $id], true, true);
    hq_check($mapStatus === 405, 'El mapa de enlace solo permite lectura');
    hq_request($admin, 'mission_status', ['operation_id' => $id, 'mission_id' => $importedMission['id'], 'status' => 'reset'], true);
    [$mapStatus, $noMap] = hq_request($alpha, 'team_map', ['operation_id' => $id], false, true);
    hq_check($mapStatus === 200 && $noMap['mission_map'] === null, 'Sin misión activa desaparece el mapa de misión');
    hq_request($admin, 'mission_status', $mapMission + ['status' => 'active'], true);
    [$mapStatus, $noMap] = hq_request($alpha, 'team_map', ['operation_id' => $id], false, true);
    hq_check($mapStatus === 200 && $noMap['mission_map'] === null, 'Al reiniciar y volver a iniciar, el dibujo requiere compartir de nuevo');
    hq_request($admin, 'mission_status', $mapMission + ['status' => 'reset'], true);
    foreach ($previousActive as $activeMission) {
        hq_request($admin, 'mission_status', ['operation_id' => $id, 'mission_id' => $activeMission['id'], 'status' => 'active'], true);
        if ($activeMission['acknowledged_at'] !== null) hq_request($alpha, 'ack', ['operation_id' => $id, 'mission_id' => $activeMission['id']], true, true);
    }
    hq_check($importedMission['title'] === $testTitle && $importedMission['briefing'] === 'Guion de catálogo editado' && (int) $importedMission['is_imported'] === 1, 'La importación usa el texto del servidor e ignora campos manipulados');
    [$status] = hq_request($admin, 'mission_update', ['operation_id' => $id, 'mission_id' => $importedMission['id'], 'title' => 'Manipulado', 'briefing' => 'Manipulado'], true);
    hq_check($status === 422, 'Una misión importada no se convierte en manual ni permite cambiar su texto');
    [$status] = hq_request($admin, 'catalog_remove', ['catalog_id' => $catalogId], true);
    hq_check($status === 200, 'Ajustes retira una misión del catálogo');
    $inactive = $pdo->prepare('SELECT is_available FROM hq_mission_catalog WHERE id = ?');
    $inactive->execute([$catalogId]);
    hq_check((int) $inactive->fetchColumn() === 0, 'Borrar desactiva la entrada sin eliminarla de la base');
    [$status, $adminState] = hq_request($admin, 'state', ['operation_id' => $id, 'channel' => 'alpha']);
    $assigned = array_values(array_filter($adminState['missions'], static fn ($mission) => (int) $mission['id'] === (int) $importedMission['id']))[0];
    hq_check($assigned['briefing'] === 'Guion de catálogo editado', 'Retirar del catálogo conserva el guion asignado');
    [$status] = hq_request($admin, 'mission', ['operation_id' => $id, 'team' => 'alpha', 'status' => 'draft', 'catalog_id' => $catalogId], true);
    hq_check($status === 404, 'No se importan misiones retiradas');
    $replacement = $catalogState['missions'][0];
    [$status] = hq_request($admin, 'mission_update', ['operation_id' => $id, 'mission_id' => $importedMission['id'], 'catalog_id' => $replacement['id']], true);
    hq_check($status === 200, 'Un guion importado se puede sustituir por otra misión del catálogo');
    [$status, $adminState] = hq_request($admin, 'state', ['operation_id' => $id, 'channel' => 'alpha']);
    $assigned = array_values(array_filter($adminState['missions'], static fn ($mission) => (int) $mission['id'] === (int) $importedMission['id']))[0];
    hq_check($assigned['title'] === $replacement['title'] && $assigned['status'] === 'draft', 'Sustituir conserva el estado y actualiza el título y la descripción');
    hq_check(count(array_filter($catalogState['missions'], static fn ($item) => $item['briefing'] === 'Objetivos actualizados')) > 0, 'Las misiones manuales y sus guiones editados se añaden al catálogo');
    hq_request($alpha, 'message', ['operation_id' => $id, 'team' => 'bravo', 'body' => 'Recibido HQ'], true, true);
    hq_request($admin, 'message', ['operation_id' => $id, 'team' => 'alpha', 'body' => 'Adelante Alpha'], true);
    [$status, $state] = hq_request($alpha, 'state', ['operation_id' => $id, 'channel' => 'bravo'], false, true);
    hq_check(count($state['messages']) === 2 && $state['messages'][0]['sender'] === 'alpha' && $state['messages'][1]['sender'] === 'hq', 'Chat bidireccional con remitente controlado en servidor');
    [$status, $state] = hq_request($bravo, 'state', ['operation_id' => $id, 'channel' => 'alpha'], false, true);
    hq_check(count($state['messages']) === 0, 'Aislamiento de los chats');
    [$status, $state] = hq_request($admin, 'state', ['operation_id' => $id, 'channel' => 'alpha'], false);
    $last = end($state['messages'])['id'];
    [$status, $state] = hq_request($admin, 'state', ['operation_id' => $id, 'channel' => 'alpha', 'after' => $last]);
    hq_check(count($state['messages']) === 0, 'Consulta incremental sin mensajes duplicados');
    [$status] = hq_request($admin, 'message', ['operation_id' => $id, 'team' => 'alpha', 'body' => str_repeat('á', 1501)], true);
    hq_check($status === 422, 'Límite de mensajes con texto UTF-8');
    hq_request($admin, 'mission_status', ['operation_id' => $id, 'mission_id' => $missionId, 'status' => 'completed'], true);
    [$status, $state] = hq_request($alpha, 'state', ['operation_id' => $id, 'channel' => 'alpha'], false, true);
    hq_check($state['missions'][0]['status'] === 'completed' && $state['missions'][0]['acknowledged_at'] !== null, 'HQ cierra una misión conservando la confirmación de recepción');
    $pdo->prepare("UPDATE hq_missions SET status = 'active' WHERE id = ?")->execute([$missionId]);
    [$status] = hq_request($admin, 'mission_status', ['operation_id' => $id, 'mission_id' => $missionId, 'status' => 'delete'], true);
    $query = $pdo->prepare('SELECT status FROM hq_missions WHERE id = ?');
    $query->execute([$missionId]);
    hq_check($status === 422 && $query->fetchColumn() === 'active', 'El panel Misiones no puede eliminar mediante un cambio de estado');
    [$status] = hq_request($alpha, 'mission_status', ['operation_id' => $id, 'mission_id' => $missionId, 'status' => 'reset'], true, true);
    hq_check($status === 403, 'El enlace no puede reiniciar misiones');
    foreach (['active', 'completed', 'failed', 'deleted'] as $resetFrom) {
        $pdo->prepare('UPDATE hq_missions SET status = ?, acknowledged_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$resetFrom, $missionId]);
        [$status] = hq_request($admin, 'mission_status', ['operation_id' => $id, 'mission_id' => $missionId, 'status' => 'reset'], true);
        $query = $pdo->prepare('SELECT status, acknowledged_at FROM hq_missions WHERE id = ?');
        $query->execute([$missionId]);
        $resetMission = $query->fetch();
        hq_check($status === 200 && $resetMission['status'] === 'draft' && $resetMission['acknowledged_at'] === null, 'Reiniciar desde ' . $resetFrom . ' vuelve a pendiente sin recepcion');
    }
    $scriptMission = ['operation_id' => $id, 'team' => 'bravo', 'catalog_id' => '', 'title' => $testTitle . ' BRAVO', 'briefing' => 'Guion de Bravo', 'category' => 'Ataque a posiciones'];
    [$status] = hq_request($admin, 'mission', array_replace($scriptMission, ['category' => ['inválida']]), true);
    hq_check($status === 422, 'El guion rechaza categorías con formato inválido');
    [$status, $scriptCatalog] = hq_request($admin, 'mission', $scriptMission, true);
    hq_check($status === 200 && !empty($scriptCatalog['catalog_id']), 'El guion añade una misión manual de Bravo con categoría');
    $query = $pdo->prepare('SELECT c.category, m.team, m.status FROM hq_mission_catalog c JOIN hq_missions m ON m.catalog_id = c.id WHERE c.id = ? AND m.operation_id = ?');
    $query->execute([$scriptCatalog['catalog_id'], $id]);
    hq_check($query->fetch() === ['category' => 'Ataque a posiciones', 'team' => 'bravo', 'status' => 'draft'], 'El alta conserva la categoría y queda pendiente en el equipo elegido');
    [$status] = hq_request($admin, 'mission', array_replace($scriptMission, ['team' => 'alpha', 'title' => $testTitle . ' ALPHA']), true);
    hq_check($status === 200, 'También se pueden añadir misiones a Alpha');
    [$status, $ordered] = hq_request($admin, 'state', ['operation_id' => $id, 'channel' => 'alpha']);
    $visible = array_values(array_filter($ordered['missions'], static fn ($mission) => $mission['status'] !== 'deleted' && $mission['team'] === 'alpha'));
    $bravoPositions = array_keys(array_column($ordered['missions'], 'team'), 'bravo', true);
    $moveId = (int) $visible[count($visible) - 1]['id'];
    $beforeId = (int) $visible[count($visible) - 2]['id'];
    [$status] = hq_request($admin, 'mission_move', ['operation_id' => $id, 'mission_id' => $moveId, 'team' => 'alpha', 'direction' => 'up'], true);
    [$unused, $ordered] = hq_request($admin, 'state', ['operation_id' => $id, 'channel' => 'alpha']);
    $ids = array_map('intval', array_column($ordered['missions'], 'id'));
    hq_check($status === 200 && array_search($moveId, $ids, true) < array_search($beforeId, $ids, true), 'Subir persiste el orden del guion');
    hq_check(array_keys(array_column($ordered['missions'], 'team'), 'bravo', true) === $bravoPositions, 'Ordenar Alpha respeta las posiciones de Bravo');
    [$status] = hq_request($admin, 'mission_move', ['operation_id' => $id, 'mission_id' => $moveId, 'direction' => 'down'], true);
    [$unused, $ordered] = hq_request($admin, 'state', ['operation_id' => $id, 'channel' => 'alpha']);
    $ids = array_map('intval', array_column($ordered['missions'], 'id'));
    hq_check($status === 200 && array_search($moveId, $ids, true) > array_search($beforeId, $ids, true), 'Bajar persiste el orden del guion');
    [$status] = hq_request($alpha, 'mission_move', ['operation_id' => $id, 'mission_id' => $moveId, 'direction' => 'up'], true, true);
    hq_check($status === 403, 'El enlace no puede ordenar el guion');
    [$status] = hq_request($admin, 'mission_move', ['operation_id' => $id, 'mission_id' => $moveId, 'direction' => 'up', 'csrf_token' => 'incorrecto'], true);
    hq_check($status === 403, 'CSRF protege el orden del guion');
    [$status] = hq_request($admin, 'mission_move', ['operation_id' => $id, 'mission_id' => $moveId + 100000, 'direction' => 'up'], true);
    hq_check($status === 404, 'No se ordenan misiones ajenas al guion');
    [$status] = hq_request($admin, 'mission_remove', ['operation_id' => $id, 'mission_id' => $moveId, 'team' => 'bravo'], true);
    hq_check($status === 404, 'La papelera rechaza una misión fuera del equipo elegido');
    $pdo->prepare("UPDATE hq_missions SET status = 'completed' WHERE id = ?")->execute([$moveId]);
    [$status, $beforeRemoval] = hq_request($alpha, 'state', ['operation_id' => $id], false, true);
    hq_check($status === 200 && in_array($moveId, array_map('intval', array_column($beforeRemoval['missions'], 'id')), true), 'La misión transmitida aparece antes de retirarla');
    $query = $pdo->prepare('SELECT catalog_id FROM hq_missions WHERE id = ?');
    $query->execute([$moveId]);
    $removedCatalogId = $query->fetchColumn();
    [$status] = hq_request($admin, 'mission_remove', ['operation_id' => $id, 'mission_id' => $moveId, 'team' => 'alpha'], true);
    $query = $pdo->prepare('SELECT COUNT(*) FROM hq_missions WHERE id = ?');
    $query->execute([$moveId]);
    hq_check($status === 200 && (int) $query->fetchColumn() === 0, 'La papelera elimina la fila asignada del guion');
    $query = $pdo->prepare('SELECT COUNT(*) FROM hq_mission_catalog WHERE id = ?');
    $query->execute([$removedCatalogId]);
    hq_check($removedCatalogId && (int) $query->fetchColumn() === 1, 'Eliminar una asignación conserva su entrada de catálogo');
    [$status, $adminAfterRemoval] = hq_request($admin, 'state', ['operation_id' => $id, 'channel' => 'alpha']);
    hq_check($status === 200 && !in_array($moveId, array_map('intval', array_column($adminAfterRemoval['missions'], 'id')), true), 'Misiones de administración omite la misión retirada');
    [$status, $teamAfterRemoval] = hq_request($alpha, 'state', ['operation_id' => $id], false, true);
    hq_check($status === 200 && !in_array($moveId, array_map('intval', array_column($teamAfterRemoval['missions'], 'id')), true), 'El enlace de equipo omite la misión retirada');
    hq_request($admin, 'access', ['operation_id' => $id, 'team' => 'alpha'], true);
    [$status] = hq_request($alpha, 'state', ['operation_id' => $id, 'channel' => 'alpha'], false, true);
    hq_check($status === 401, 'Renovar código revoca la sesión anterior');
    [$status] = hq_request($mapAlpha, 'team_map', ['view' => 'map']);
    hq_check($status === 401, 'Renovar código también revoca el visor');
    [$status] = hq_request($alpha, 'player_role', ['operation_id' => $id, 'player_id' => $alphaPlayer, 'tactical_role' => 'TL'], true, true);
    hq_check($status === 401, 'Una sesión revocada no modifica funciones');
    hq_request($admin, 'settings', ['operation_id' => $id, 'title' => 'No cambiar el calendario', 'operation_date' => '2000-01-01', 'status' => 'closed'], true);
    [$status] = hq_request($bravo, 'message', ['operation_id' => $id, 'body' => 'No debe enviarse'], true, true);
    hq_check($status === 422, 'Cerrar la partida bloquea transmisiones');
    foreach (['mission_remove', 'mission_move'] as $closedAction) {
        [$status] = hq_request($admin, $closedAction, ['operation_id' => $id, 'mission_id' => $missionId, 'direction' => 'up'], true);
        hq_check($status === 422, 'Cerrar bloquea cambios del guion: ' . $closedAction);
    }
    [$status, $state] = hq_request($admin, 'state', ['operation_id' => $id, 'channel' => 'alpha']);
    hq_check($state['operation']['title'] === 'HQ TEST actualizado' && $state['operation']['operation_date'] === $today->format('Y-m-d'), 'Ajustes HQ no modifica el nombre ni la fecha del evento');
    $pdo->prepare('UPDATE events SET event_date = ? WHERE id = ?')->execute([$today->modify('-1 day')->format('Y-m-d'), $todayEvent]);
    [$status] = hq_request($bravo, 'state', ['operation_id' => $id, 'channel' => 'bravo'], false, true);
    hq_check($status === 410, 'Una partida que pasa al pasado deja de estar disponible para el enlace');
    [$status, $listed] = hq_request($admin, 'list');
    hq_check(!in_array($todayEvent, array_map('intval', array_column($listed['operations'], 'event_id')), true), 'La lista retira eventos cuya fecha ha cambiado al pasado');
    [$status, $future] = hq_request($admin, 'select', ['event_id' => $futureEvent], true);
    $futureId = (int) $future['operation_id'];
    $operations[] = $futureId;
    [$status, $otherMap] = hq_request($admin, 'map', ['operation_id' => $futureId]);
    hq_check($status === 200 && $otherMap['annotations'] === null, 'Cada partida tiene un mapa independiente');
    $pdo->prepare('DELETE FROM events WHERE id = ?')->execute([$futureEvent]);
    [$status] = hq_request($admin, 'state', ['operation_id' => $futureId, 'channel' => 'alpha']);
    hq_check($status === 410, 'Eliminar un evento retira su operación del HQ');
    $query = $pdo->prepare('SELECT event_id FROM hq_operations WHERE id = ?');
    $query->execute([$futureId]);
    hq_check($query->fetch()['event_id'] === null, 'Eliminar el evento conserva los datos HQ sin asignarlos a otro evento');
    echo $passed . " comprobaciones superadas.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'FALLO: ' . $exception->getMessage() . PHP_EOL);
    $failed = true;
} finally {
    if (isset($rateIdentifier)) burnout_rate_limit_clear('hq_audit_test', $rateIdentifier);
    foreach ($operations as $id) {
        $pdo->prepare('DELETE FROM hq_operations WHERE id = ?')->execute([$id]);
        foreach (['alpha', 'bravo', 'hq-' . $adminId] as $sender) {
            $pdo->prepare('DELETE FROM rate_limits WHERE scope = ? AND identifier_hash = ?')->execute(['hq_message', burnout_rate_limit_hash($id . '|' . $sender . '|127.0.0.1')]);
            $pdo->prepare('DELETE FROM rate_limits WHERE scope = ? AND identifier_hash = ?')->execute(['hq_message', burnout_rate_limit_hash($id . '|' . $sender . '|::1')]);
        }
    }
    foreach ($playerRegistrations as $registrationId) {
        $pdo->prepare('DELETE FROM registrations WHERE id = ?')->execute([$registrationId]);
    }
    foreach ($events as $eventId) {
        $pdo->prepare('DELETE FROM events WHERE id = ?')->execute([$eventId]);
    }
    foreach (array_unique($catalogCreated) as $catalogId) {
        $pdo->prepare('DELETE FROM hq_mission_catalog WHERE id = ?')->execute([$catalogId]);
    }
    if ($adminId) { $pdo->prepare('DELETE FROM admin_users WHERE id = ?')->execute([$adminId]); }
    foreach (array_unique(array_merge($sessions, [$admin['id'] ?? '', $alpha['id'] ?? '', $bravo['id'] ?? ''])) as $sessionId) {
        if ($sessionId === '') continue;
        session_id($sessionId);
        session_start();
        session_destroy();
    }
}
exit(!empty($failed) ? 1 : 0);
