<?php

declare(strict_types=1);

require_once __DIR__ . '/hq.php';

const BURNOUT_STATS_COUNTS = ['games_played', 'rifleman', 'marksman', 'support_count', 'sniper', 'shield'];

// La clave original conserva el enlace con las inscripciones previas a una corrección.
function burnout_hq_stats_history(PDO $pdo): array
{
    $query = $pdo->prepare(<<<'SQL'
        SELECT t.*, a.full_name FROM (
            SELECT COALESCE(s.document_key, r.document_key) AS source_key, MAX(r.id) AS latest_id,
                   COUNT(e.id) AS games_played,
                   COUNT(CASE WHEN e.id IS NOT NULL AND r.weapon_role = 'Fusilero' THEN 1 END) AS rifleman,
                   COUNT(CASE WHEN e.id IS NOT NULL AND r.weapon_role = 'Tirador Selecto' THEN 1 END) AS marksman,
                   COUNT(CASE WHEN e.id IS NOT NULL AND r.weapon_role = 'Apoyo' THEN 1 END) AS support_count,
                   COUNT(CASE WHEN e.id IS NOT NULL AND r.weapon_role = 'Francotirador' THEN 1 END) AS sniper,
                   COUNT(CASE WHEN e.id IS NOT NULL AND r.weapon_role = 'Escudo' THEN 1 END) AS shield
            FROM registration_attendees r
            LEFT JOIN hq_player_stats s ON s.corrected_document = r.document_key
            LEFT JOIN events e ON e.id = r.event_id AND r.hq_absent = 0 AND e.event_date < ?
            WHERE r.document_key <> ''
            GROUP BY COALESCE(s.document_key, r.document_key)
        ) t JOIN registration_attendees a ON a.id = t.latest_id
        SQL);
    $query->execute([burnout_hq_today()]);
    return $query->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
}

function burnout_hq_stats_sync(PDO $pdo): void
{
    $stored = $pdo->query('SELECT * FROM hq_player_stats ORDER BY document_key FOR UPDATE')
        ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    $history = burnout_hq_stats_history($pdo);
    $insert = $pdo->prepare('INSERT INTO hq_player_stats
        (document_key, full_name, games_played, rifleman, marksman, support_count, sniper, shield)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $update = $pdo->prepare('UPDATE hq_player_stats SET full_name=?, games_played=?, rifleman=?,
        marksman=?, support_count=?, sniper=?, shield=?, revision=revision+1 WHERE document_key=?');
    foreach ($history + $stored as $key => $unused) {
        $old = $stored[$key] ?? null;
        if (!empty($old['is_deleted'])) continue;
        $source = $history[$key] ?? [];
        $name = !empty($old['name_edited']) ? $old['full_name'] : ($source['full_name'] ?? $old['full_name']);
        $offsets = json_decode($old['adjustments'] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
        $values = [$name];
        $changed = !$old || $name !== $old['full_name'];
        foreach (BURNOUT_STATS_COUNTS as $field) {
            $count = max(0, ($source[$field] ?? 0) + ($offsets[$field] ?? 0));
            $values[] = $count;
            $changed = $changed || (int) $old[$field] !== $count;
        }
        if (!$old) $insert->execute([$key, ...$values]);
        elseif ($changed) $update->execute([...$values, $key]);
    }
}

function burnout_hq_stats_change(PDO $pdo, array $input, bool $delete): void
{
    $key = burnout_hq_text($input, 'source_key', 40);
    $revision = burnout_hq_id($input, 'revision');
    $query = $pdo->prepare('SELECT * FROM hq_player_stats WHERE document_key=? AND is_deleted=0 FOR UPDATE');
    $query->execute([$key]);
    $row = $query->fetch();
    if (!$row || (int) $row['revision'] !== $revision) {
        http_response_code(409);
        throw new BurnoutUserException('La ficha ha cambiado. Vuelve a abrir Ajustes.');
    }
    if ($delete) {
        $pdo->prepare('UPDATE hq_player_stats SET is_deleted=1, revision=revision+1 WHERE document_key=?')->execute([$key]);
        return;
    }
    $skill = burnout_hq_choice($input, 'skill', ['0', '1']);
    $update = $pdo->prepare('UPDATE hq_player_stats SET skill=?, revision=revision+1 WHERE document_key=?');
    $update->execute([$skill, $key]);
}

function burnout_hq_player_stats(string $action = 'player_stats', array $input = []): array
{
    $pdo = burnout_pdo();
    $pdo->beginTransaction();
    try {
        burnout_hq_stats_sync($pdo);
        if ($action !== 'player_stats') burnout_hq_stats_change($pdo, $input, $action === 'player_stats_delete');
        $rows = $pdo->query('SELECT document_key AS source_key, revision, full_name,
            COALESCE(corrected_document, document_key) AS document_key, skill, games_played, rifleman,
            marksman, support_count, sniper, shield FROM hq_player_stats WHERE is_deleted=0
            ORDER BY full_name, document_key')->fetchAll();
        $pdo->commit();
        return $rows;
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}
