<?php

declare(strict_types=1);

require_once __DIR__ . '/hq.php';
require_once __DIR__ . '/registration_team.php';
require_once __DIR__ . '/registration_roles.php';

function burnout_hq_player_weights(): array
{
    return ['Fusilero' => 1, 'Tirador Selecto' => 2, 'Francotirador' => 2, 'Apoyo' => 3, 'Escudo' => 2, 'Sin especificar' => 1];
}

function burnout_hq_team_players(int $eventId, string $team): array
{
    $query = burnout_pdo()->prepare(
        'SELECT a.id, a.full_name AS name, COALESCE(a.weapon_role, ?) AS role,
                COALESCE(r.team_name, ?) AS team_name, a.tactical_role
         FROM registrations r JOIN registration_attendees a ON a.registration_id = r.id AND a.event_id = r.event_id
         WHERE r.event_id = ? AND r.hq_team = ? AND a.hq_absent = 0
         ORDER BY CASE a.tactical_role
             WHEN \'TL\' THEN 0
             WHEN \'Segundo TL\' THEN 1
             WHEN \'Radio Operator\' THEN 2
             WHEN \'Ingeniero\' THEN 3
             WHEN \'Medico\' THEN 4
             ELSE 5 END, r.id, a.id'
    );
    $query->execute(['Sin especificar', '', $eventId, $team]);
    $players = $query->fetchAll();
    foreach ($players as &$player) {
        $player['id'] = (int) $player['id'];
        $player['team_name'] = burnout_registration_team_name($player['team_name']) ?? '';
    }
    unset($player);
    return ['team' => $team, 'count' => count($players), 'players' => $players];
}

function burnout_hq_set_player_role(int $operationId, string $team, array $session, array $input): array
{
    $playerId = burnout_hq_id($input, 'player_id');
    $role = burnout_hq_choice($input, 'tactical_role', ['', 'TL', 'Ingeniero', 'Radio Operator', 'Segundo TL', 'Medico']);
    $pdo = burnout_pdo();
    $pdo->beginTransaction();
    try {
        $operation = burnout_hq_operation($operationId, true);
        if ($operation['status'] !== 'active') throw new BurnoutUserException('La partida está cerrada.');
        $query = $pdo->prepare('SELECT code_hash FROM hq_access WHERE operation_id = ? AND team = ? FOR UPDATE');
        $query->execute([$operationId, $team]);
        $hash = $query->fetchColumn();
        if (!is_string($hash) || !hash_equals($hash, (string) ($session['version'] ?? ''))) {
            http_response_code(401);
            throw new BurnoutUserException('Accede de nuevo con el código de tu equipo.');
        }
        $query = $pdo->prepare('SELECT a.id FROM registration_attendees a JOIN registrations r ON r.id = a.registration_id AND r.event_id = a.event_id WHERE a.id = ? AND r.event_id = ? AND r.hq_team = ? AND a.hq_absent = 0 FOR UPDATE');
        $query->execute([$playerId, $operation['event_id'], $team]);
        if (!$query->fetchColumn()) {
            http_response_code(403);
            throw new BurnoutUserException('El jugador ya no pertenece a tu equipo.');
        }
        if ($role !== '') {
            $query = $pdo->prepare('SELECT a.id FROM registration_attendees a JOIN registrations r ON r.id = a.registration_id AND r.event_id = a.event_id WHERE r.event_id = ? AND r.hq_team = ? AND a.tactical_role = ? AND a.id <> ? ORDER BY a.id FOR UPDATE');
            $query->execute([$operation['event_id'], $team, $role, $playerId]);
            $assigned = $query->fetchAll(PDO::FETCH_COLUMN);
            if ($role === 'Medico' && count($assigned) >= 2) {
                throw new BurnoutUserException('El equipo ya tiene dos médicos. Retira la función de uno antes de asignar otro.');
            }
            if ($role !== 'Medico') {
                $clear = $pdo->prepare('UPDATE registration_attendees SET tactical_role = NULL WHERE id = ?');
                foreach ($assigned as $assignedId) $clear->execute([$assignedId]);
            }
        }
        $query = $pdo->prepare('UPDATE registration_attendees SET tactical_role = ? WHERE id = ?');
        $query->execute([$role === '' ? null : $role, $playerId]);
        $roster = burnout_hq_team_players((int) $operation['event_id'], $team);
        $pdo->commit();
        return $roster;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

// Se usa dentro de la transacción de reparto, con el evento bloqueado.
// Al unir equipos se conservan primero las funciones de quienes ya estaban allí.
function burnout_hq_limit_player_roles(int $eventId, array $movedRegistrations): void
{
    $pdo = burnout_pdo();
    $query = $pdo->prepare('SELECT a.id, a.registration_id, a.tactical_role, r.hq_team FROM registration_attendees a JOIN registrations r ON r.id = a.registration_id AND r.event_id = a.event_id WHERE r.event_id = ? AND a.tactical_role IS NOT NULL ORDER BY a.id FOR UPDATE');
    $query->execute([$eventId]);
    $rows = $query->fetchAll();
    usort($rows, static function (array $a, array $b) use ($movedRegistrations): int {
        return ((int) in_array((int) $a['registration_id'], $movedRegistrations, true) <=> (int) in_array((int) $b['registration_id'], $movedRegistrations, true)) ?: ((int) $a['id'] <=> (int) $b['id']);
    });
    $counts = [];
    $clear = $pdo->prepare('UPDATE registration_attendees SET tactical_role = NULL WHERE id = ?');
    foreach ($rows as $row) {
        $key = $row['hq_team'] . ':' . $row['tactical_role'];
        $counts[$key] = ($counts[$key] ?? 0) + 1;
        if ($counts[$key] > ($row['tactical_role'] === 'Medico' ? 2 : 1)) $clear->execute([$row['id']]);
    }
}

function burnout_hq_player_mmr(int $games, bool $star): float
{
    return 1.0 + ($games > 3 ? 0.25 : 0) + ($star ? 0.25 : 0);
}

function burnout_hq_players(int $eventId): array
{
    // Leer el historial vigente sin depender de la última sincronización de Ajustes.
    $query = burnout_pdo()->prepare(
        'SELECT r.id AS registration_id, r.team_name, r.hq_team, a.id, a.full_name, a.weapon_role, a.hq_absent,
                s.skill, s.adjustments, s.is_deleted, history.games_played
         FROM registrations r JOIN registration_attendees a ON a.registration_id = r.id AND a.event_id = r.event_id
         LEFT JOIN hq_player_stats alias_stats ON alias_stats.corrected_document = a.document_key
         LEFT JOIN hq_player_stats s ON s.document_key = COALESCE(alias_stats.document_key, a.document_key)
         LEFT JOIN (
             SELECT COALESCE(previous.document_key, past.document_key) AS source_key, COUNT(*) AS games_played
             FROM registration_attendees past JOIN events e ON e.id = past.event_id
             LEFT JOIN hq_player_stats previous ON previous.corrected_document = past.document_key
             WHERE past.hq_absent = 0 AND e.event_date < ? AND past.event_id <> ?
             GROUP BY COALESCE(previous.document_key, past.document_key)
         ) history ON history.source_key = COALESCE(s.document_key, a.document_key)
         WHERE r.event_id = ? ORDER BY r.id, a.id'
    );
    $query->execute([burnout_hq_today(), $eventId, $eventId]);
    $groups = [];
    $weights = burnout_hq_player_weights();
    foreach ($query->fetchAll() as $row) {
        $id = (int) $row['registration_id'];
        if (!isset($groups[$id])) {
            $groups[$id] = ['id' => $id, 'name' => burnout_registration_team_name($row['team_name']) ?? '', 'team' => $row['hq_team'], 'points' => 0, 'players' => []];
        }
        $role = $row['weapon_role'] ?? 'Sin especificar';
        $absent = (bool) $row['hq_absent'];
        $points = $absent ? 0 : ($weights[$role] ?? 1);
        $adjustments = json_decode($row['adjustments'] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
        $games = (int) $row['games_played'] + ($adjustments['games_played'] ?? 0);
        $mmr = $row['is_deleted'] ? 1.0 : burnout_hq_player_mmr($games, (bool) $row['skill']);
        $groups[$id]['points'] += $points;
        $groups[$id]['players'][] = ['id' => (int) $row['id'], 'name' => $row['full_name'], 'role' => $role,
            'points' => $points, 'mmr' => $absent ? 0 : $mmr, 'absent' => $absent];
    }
    $query = burnout_pdo()->prepare(
        'SELECT id, full_name, weapon_role, team FROM hq_staff_players WHERE event_id = ? ORDER BY id'
    );
    $query->execute([$eventId]);
    foreach ($query->fetchAll() as $row) {
        $id = -(int) $row['id'];
        $role = $row['weapon_role'];
        $points = $weights[$role];
        $groups[$id] = [
            'id' => $id,
            'name' => 'STAFF',
            'team' => $row['team'],
            'staff' => true,
            'points' => $points,
            'players' => [['id' => $id, 'name' => $row['full_name'], 'role' => $role, 'points' => $points, 'mmr' => 1]],
        ];
    }
    return array_values($groups);
}

// Vector: puntos, personas, MMR en cuartos y cantidades por rol.
function burnout_hq_group_vector(array $group): array
{
    $roles = array_keys(burnout_hq_player_weights());
    $vector = array_fill(0, count($roles) + 3, 0);
    foreach ($group['players'] as $player) {
        if (!empty($player['absent'])) continue;
        $role = array_search($player['role'], $roles, true);
        if ($role === false) $role = count($roles) - 1;
        $vector[0] += burnout_hq_player_weights()[$roles[$role]];
        $vector[1]++;
        $vector[2] += (int) round(4 * ($player['mmr'] ?? 1));
        $vector[$role + 3]++;
    }
    return $vector;
}

function burnout_hq_balance_score(array $difference): int
{
    // Escala común de 4 para comparar cuartos de MMR sin redondear las diferencias.
    $score = 16 * $difference[0] ** 2 + 4 * $difference[1] ** 2 + $difference[2] ** 2;
    foreach (array_values(burnout_hq_player_weights()) as $index => $weight) {
        $score += 4 * ($weight * $difference[$index + 3]) ** 2;
    }
    return $score;
}

function burnout_hq_vector_add(array $a, array $b, int $factor): array
{
    foreach ($a as $index => $value) $a[$index] = $value + $factor * $b[$index];
    return $a;
}

function burnout_hq_balance_groups(array $registrations): array
{
    $registrations = array_values($registrations);
    $parents = array_keys($registrations);
    $names = [];
    $prefixes = [];
    foreach ($registrations as $index => $registration) {
        $name = burnout_registration_team_name($registration['name'] ?? null);
        if ($name === null) continue;
        $name = str_replace(['.', ',', '*'], '', $name);
        $name = function_exists('mb_strtolower')
            ? mb_strtolower($name, 'UTF-8')
            : strtolower(strtr($name, ['Á' => 'á', 'É' => 'é', 'Í' => 'í', 'Ó' => 'ó', 'Ú' => 'ú', 'Ü' => 'ü', 'Ñ' => 'ñ']));
        $words = preg_split('/[\s\p{Z}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
        if (!$words) continue;

        $key = implode('', $words);
        $parents[$index] = $names[$key] ??= $index;
        array_pop($words);
        $prefix = '';
        foreach ($words as $word) {
            $prefix .= $word;
            if (preg_match('/^.{4}/us', $prefix) === 1) {
                $prefixes[$index][] = $prefix;
            }
        }
    }

    // Un prefijo solo cuenta si también se registró como nombre completo.
    foreach ($prefixes as $index => $candidates) {
        foreach ($candidates as $prefix) {
            if (!isset($names[$prefix])) continue;
            $source = $index;
            while ($parents[$source] !== $source) $source = $parents[$source];
            $target = $names[$prefix];
            while ($parents[$target] !== $target) $target = $parents[$target];
            $parents[$source] = $target;
        }
    }

    $groups = [];
    foreach ($registrations as $index => $registration) {
        $root = $index;
        while ($parents[$root] !== $root) $root = $parents[$root];
        $groups[$root] ??= ['id' => $registration['id'], 'players' => [], 'registration_ids' => []];
        $groups[$root]['registration_ids'][] = $registration['id'];
        foreach ($registration['players'] as $player) {
            $groups[$root]['players'][] = $player;
        }
    }
    return $groups;
}

function burnout_hq_balance_players(array $registrations): array
{
    $registrations = array_filter($registrations, static function (array $group): bool {
        return empty($group['staff']);
    });
    if (!$registrations) return [];
    $groups = burnout_hq_balance_groups($registrations);
    $vectors = array_map('burnout_hq_group_vector', $groups);
    $vectors = array_filter($vectors, static fn (array $vector): bool => $vector[1] > 0);
    if (!$vectors) return [];
    $best = [];
    $bestScore = PHP_INT_MAX;
    // Varias construcciones deterministas evitan depender del orden de inscripción.
    for ($seed = 0; $seed < 16; $seed++) {
        $order = array_keys($vectors);
        usort($order, static function (int $a, int $b) use ($seed, $groups, $vectors): int {
            if ($seed === 0) return $vectors[$b][0] <=> $vectors[$a][0] ?: $groups[$a]['id'] <=> $groups[$b]['id'];
            return strcmp(hash('sha256', $seed . ':' . $groups[$a]['id']), hash('sha256', $seed . ':' . $groups[$b]['id']));
        });
        $difference = array_fill(0, count(reset($vectors)), 0);
        $sides = [];
        foreach ($order as $index) {
            $alpha = burnout_hq_vector_add($difference, $vectors[$index], 1);
            $bravo = burnout_hq_vector_add($difference, $vectors[$index], -1);
            $side = burnout_hq_balance_score($alpha) <= burnout_hq_balance_score($bravo) ? 1 : -1;
            $sides[$index] = $side;
            $difference = $side === 1 ? $alpha : $bravo;
        }
        $score = burnout_hq_balance_score($difference);
        if ($score < $bestScore) { $bestScore = $score; $best = $sides; $bestDifference = $difference; }
    }
    // Mejorar el reparto moviendo o intercambiando grupos completos; trabajo acotado.
    for ($pass = 0; $pass < 8 && $bestScore > 0; $pass++) {
        $change = null;
        $nextScore = $bestScore;
        foreach ($vectors as $i => $vector) {
            $candidate = burnout_hq_vector_add($bestDifference, $vector, -2 * $best[$i]);
            $score = burnout_hq_balance_score($candidate);
            if ($score < $nextScore) { $nextScore = $score; $change = [$i]; $nextDifference = $candidate; }
        }
        $checked = 0;
        foreach ($vectors as $i => $vector) {
            foreach ($vectors as $j => $other) {
                if ($j <= $i || $best[$i] === $best[$j]) continue;
                if (++$checked > 30000) break 2;
                $candidate = burnout_hq_vector_add(burnout_hq_vector_add($bestDifference, $vector, -2 * $best[$i]), $other, -2 * $best[$j]);
                $score = burnout_hq_balance_score($candidate);
                if ($score < $nextScore) { $nextScore = $score; $change = [$i, $j]; $nextDifference = $candidate; }
            }
        }
        if ($change === null) break;
        foreach ($change as $index) $best[$index] *= -1;
        $bestScore = $nextScore;
        $bestDifference = $nextDifference;
    }
    $assignments = [];
    foreach ($groups as $index => $group) {
        if (!isset($best[$index])) continue;
        foreach ($group['registration_ids'] as $id) {
            $assignments[$id] = $best[$index] === 1 ? 'alpha' : 'bravo';
        }
    }
    return $assignments;
}

// El llamador mantiene bloqueado el evento hasta confirmar la transacción.
function burnout_hq_apply_player_assignments(int $eventId, array $groups, array $assignments): void
{
    $pdo = burnout_pdo();
    $sql = 'UPDATE registrations SET hq_team = ? WHERE id = ? AND event_id = ?';
    $query = $pdo->prepare($sql);
    $retried = false;
    $movedRegistrations = [];
    foreach ($groups as $group) {
        if (isset($assignments[$group['id']]) && $assignments[$group['id']] !== $group['team']) {
            $movedRegistrations[] = $group['id'];
        }
    }
    foreach ($assignments as $id => $team) {
        $params = [$team, $id, $eventId];
        try {
            $query->execute($params);
        } catch (PDOException $exception) {
            if ($retried || (int) ($exception->errorInfo[1] ?? 0) !== 1615) {
                throw $exception;
            }
            $retried = true;
            // Evitar la sentencia preparada invalidada en el servidor sin cambiar el resto de consultas.
            $previousMode = $pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES);
            $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
            try {
                $query = $pdo->prepare($sql);
            } finally {
                $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, $previousMode);
            }
            $query->execute($params);
        }
    }
    burnout_hq_limit_player_roles($eventId, $movedRegistrations);
}

// El llamador mantiene bloqueado el evento hasta confirmar la transacción.
function burnout_hq_rebalance_players(int $eventId): void
{
    $groups = burnout_hq_players($eventId);
    burnout_hq_apply_player_assignments($eventId, $groups, burnout_hq_balance_players($groups));
}

function burnout_hq_mutate_players(int $operationId, array $input, string $action): array
{
    $pdo = burnout_pdo();
    $pdo->beginTransaction();
    try {
        $operation = burnout_hq_operation($operationId, true);
        if ($operation['status'] !== 'active') throw new BurnoutUserException('La partida está cerrada.');
        // El bloqueo del evento también serializa altas y borrados de inscripciones.
        $query = $pdo->prepare('SELECT id FROM events WHERE id = ? FOR UPDATE');
        $query->execute([$operation['event_id']]);
        $query = $pdo->prepare('SELECT id FROM registrations WHERE event_id = ? ORDER BY id FOR UPDATE');
        $query->execute([$operation['event_id']]);
        $eventId = (int) $operation['event_id'];
        if ($action === 'staff_add') {
            $name = burnout_hq_text($input, 'nombre', 180);
            $role = burnout_hq_choice($input, 'weapon_role', burnout_registration_roles());
            $team = burnout_hq_choice($input, 'team', ['alpha', 'bravo']);
            $query = $pdo->prepare('INSERT INTO hq_staff_players (event_id, full_name, weapon_role, team) VALUES (?, ?, ?, ?)');
            $query->execute([$eventId, $name, $role, $team]);
        } elseif ($action === 'players_balance') {
            burnout_hq_rebalance_players($eventId);
        } elseif ($action === 'player_attendance') {
            $playerId = burnout_hq_id($input, 'player_id');
            $registrationId = burnout_hq_id($input, 'registration_id');
            $absent = burnout_hq_choice($input, 'absent', ['0', '1']) === '1' ? 1 : 0;
            $query = $pdo->prepare('SELECT id FROM registration_attendees WHERE id = ? AND registration_id = ? AND event_id = ? FOR UPDATE');
            $query->execute([$playerId, $registrationId, $eventId]);
            if (!$query->fetchColumn()) {
                http_response_code(404);
                throw new BurnoutUserException('El jugador ya no pertenece a esta inscripción de la partida.');
            }
            $query = $pdo->prepare('UPDATE registration_attendees SET hq_absent = ?, tactical_role = IF(? = 1, NULL, tactical_role) WHERE id = ?');
            $query->execute([$absent, $absent, $playerId]);
        } else {
            $team = burnout_hq_choice($input, 'team', ['alpha', 'bravo']);
            if (isset($input['staff_id'])) {
                $staffId = burnout_hq_id($input, 'staff_id');
                $query = $pdo->prepare('UPDATE hq_staff_players SET team = ? WHERE id = ? AND event_id = ?');
                $query->execute([$team, $staffId, $eventId]);
                if (!$query->rowCount()) {
                    throw new BurnoutUserException('El jugador de staff ya no está disponible para ese traslado.');
                }
            } else {
                $registrationId = burnout_hq_id($input, 'registration_id');
                $groups = burnout_hq_players($eventId);
                if (!in_array($registrationId, array_column($groups, 'id'), true)) {
                    throw new BurnoutUserException('La inscripción ya no pertenece a esta partida.');
                }
                burnout_hq_apply_player_assignments($eventId, $groups, [$registrationId => $team]);
            }
        }
        $groups = burnout_hq_players($eventId);
        $pdo->commit();
        return $groups;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}
