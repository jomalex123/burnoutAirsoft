<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/mail.php';
require_once __DIR__ . '/config/rate_limit.php';
require_once __DIR__ . '/config/registration_notifications.php';
require_once __DIR__ . '/config/registration_documents.php';
require_once __DIR__ . '/config/registration_roles.php';
require_once __DIR__ . '/config/hq_players.php';

function registro_param(string $key, string $source = 'get'): string
{
    $data = $source === 'post' ? $_POST : $_GET;

    return trim((string) ($data[$key] ?? ''));
}

function registro_event_time_to_label(string $timeSlot): string
{
    return [
        'M' => 'Mañana',
        'T' => 'Tarde',
        'N' => 'Noche',
    ][$timeSlot] ?? $timeSlot;
}

function registro_find_event(int $eventId): ?array
{
    $statement = burnout_pdo()->prepare(
        'SELECT
            e.id,
            e.event_date,
            e.title,
            e.time_slot,
            e.max_attendees,
            COALESCE(COUNT(ra.id), 0) AS attendee_count
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         LEFT JOIN registration_attendees ra ON ra.registration_id = r.id
         WHERE e.id = :id
         GROUP BY e.id, e.event_date, e.title, e.time_slot, e.max_attendees
         LIMIT 1'
    );
    $statement->execute(['id' => $eventId]);
    $event = $statement->fetch();

    if (!$event) {
        return null;
    }

    return [
        'id' => (int) $event['id'],
        'date' => (string) $event['event_date'],
        'title' => (string) $event['title'],
        'turn' => registro_event_time_to_label((string) $event['time_slot']),
        'max_attendees' => max(1, (int) $event['max_attendees']),
        'attendee_count' => (int) $event['attendee_count'],
    ];
}

function registro_find_event_for_update(PDO $pdo, int $eventId): ?array
{
    $statement = $pdo->prepare(
        'SELECT id, event_date, title, time_slot, max_attendees
         FROM events
         WHERE id = :id
         LIMIT 1
         FOR UPDATE'
    );
    $statement->execute(['id' => $eventId]);
    $event = $statement->fetch();

    if (!$event) {
        return null;
    }

    return [
        'id' => (int) $event['id'],
        'date' => (string) $event['event_date'],
        'title' => (string) $event['title'],
        'turn' => registro_event_time_to_label((string) $event['time_slot']),
        'max_attendees' => max(1, (int) $event['max_attendees']),
        'attendee_count' => registro_event_attendee_count($pdo, (int) $event['id']),
    ];
}

function registro_event_attendee_count(PDO $pdo, int $eventId): int
{
    $statement = $pdo->prepare(
        'SELECT COALESCE(COUNT(ra.id), 0)
         FROM registrations r
         INNER JOIN registration_attendees ra ON ra.registration_id = r.id
         WHERE r.event_id = :event_id'
    );
    $statement->execute(['event_id' => $eventId]);

    return (int) $statement->fetchColumn();
}

function registro_format_date(string $value): string
{
    $date = DateTime::createFromFormat('Y-m-d', $value);

    if (!$date || $date->format('Y-m-d') !== $value) {
        return strtoupper($value);
    }

    $weekdays = ['domingo', 'lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado'];
    $months = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    return strtoupper(sprintf(
        '%s %d de %s de %d',
        $weekdays[(int) $date->format('w')],
        (int) $date->format('j'),
        $months[(int) $date->format('n') - 1],
        (int) $date->format('Y')
    ));
}

function registro_format_short_date(string $value): string
{
    $date = DateTime::createFromFormat('Y-m-d', $value);

    if (!$date || $date->format('Y-m-d') !== $value) {
        return $value;
    }

    $months = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

    return sprintf('%d %s', (int) $date->format('j'), $months[(int) $date->format('n') - 1]);
}

function registro_format_turn(string $value): string
{
    $turn = registro_normalize_turn($value);

    return $turn === 'manana' ? 'MAÑANA' : strtoupper($turn);
}

function registro_timezone(): DateTimeZone
{
    return new DateTimeZone('Europe/Madrid');
}

function registro_event_registration_closed(array $event): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($event['date'] ?? ''), registro_timezone());

    if (!$date || $date->format('Y-m-d') !== (string) ($event['date'] ?? '')) {
        return false;
    }

    return new DateTimeImmutable('now', registro_timezone()) >= $date->modify('-24 hours');
}

function registro_event_capacity_remaining(array $event): int
{
    $maxAttendees = max(1, (int) ($event['max_attendees'] ?? 40));
    $attendeeCount = max(0, (int) ($event['attendee_count'] ?? 0));

    return max(0, $maxAttendees - $attendeeCount);
}

function registro_event_capacity_full(array $event): bool
{
    return registro_event_capacity_remaining($event) <= 0;
}

function registro_capacity_error_message(): string
{
    return 'La inscripción supera el máximo de aforo de la partida. Ponte en contacto por Instagram con @burnoutairsoft para confirmar la inscripción.';
}

function registro_capacity_label(array $event): string
{
    return sprintf(
        '%d/%d',
        max(0, (int) ($event['attendee_count'] ?? 0)),
        max(1, (int) ($event['max_attendees'] ?? 40))
    );
}

function registro_normalize_turn(string $value): string
{
    $turn = strtolower(trim($value));
    $turn = str_replace(['á', 'é', 'í', 'ó', 'ú', 'ñ'], ['a', 'e', 'i', 'o', 'u', 'n'], $turn);

    return $turn;
}

function registro_turn_hours(string $turn): array
{
    return [
        'manana' => ['open' => '8:00 AM', 'close' => '9:00 AM'],
        'm' => ['open' => '8:00 AM', 'close' => '9:00 AM'],
        'tarde' => ['open' => '15:00 PM', 'close' => '16:00 PM'],
        't' => ['open' => '15:00 PM', 'close' => '16:00 PM'],
        'noche' => ['open' => '20:00 h', 'close' => '21:00 h'],
        'n' => ['open' => '20:00 h', 'close' => '21:00 h'],
    ][registro_normalize_turn($turn)] ?? ['open' => '8:00 AM', 'close' => '9:00 AM'];
}

function registro_confirmation_schedule(string $turn): string
{
    return [
        'manana' => 'Recuerda que el horario de apertura de puertas será a las 8:00 AM y el cierre de ellas a las 9:00 AM.',
        'm' => 'Recuerda que el horario de apertura de puertas será a las 8:00 AM y el cierre de ellas a las 9:00 AM.',
        'tarde' => 'Recuerda que el horario de apertura de puertas será a las 15:00 PM y el cierre de ellas a las 16:00 PM.',
        't' => 'Recuerda que el horario de apertura de puertas será a las 15:00 PM y el cierre de ellas a las 16:00 PM.',
        'noche' => 'Recuerda que la hora de apertura será a las 20:00 h y la hora de cierre de puertas a las 21:00 h.',
        'n' => 'Recuerda que la hora de apertura será a las 20:00 h y la hora de cierre de puertas a las 21:00 h.',
    ][registro_normalize_turn($turn)] ?? 'Recuerda que el horario de apertura de puertas será a las 8:00 AM y el cierre de ellas a las 9:00 AM.';
}

function registro_replace_between_id(string $html, string $id, string $value): string
{
    $escaped = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    $pattern = sprintf('/(<[^>]+id="%s"[^>]*>)(.*?)(<\/[^>]+>)/s', preg_quote($id, '/'));

    return preg_replace($pattern, '$1' . $escaped . '$3', $html, 1) ?? $html;
}

function registro_set_input_value(string $html, string $id, string $value): string
{
    $escaped = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    $pattern = sprintf('/(<input\b[^>]*id="%s"[^>]*)(>)/i', preg_quote($id, '/'));

    return preg_replace_callback($pattern, static function (array $matches) use ($escaped): string {
        $input = preg_replace('/\svalue="[^"]*"/i', '', $matches[1]) ?? $matches[1];

        return $input . ' value="' . $escaped . '"' . $matches[2];
    }, $html, 1) ?? $html;
}

function registro_insert_anti_spam_fields(string $html, string $csrfToken): string
{
    $fields = sprintf(
        '<input type="hidden" name="csrf_token" value="%s">' . "\n" .
        '            <div class="registro-honeypot" aria-hidden="true" style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden;">' . "\n" .
        '              <label for="companyWebsite">Web</label>' . "\n" .
        '              <input id="companyWebsite" name="company_website" type="text" value="" autocomplete="off" tabindex="-1">' . "\n" .
        '            </div>',
        htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8')
    );

    return preg_replace(
        '/(<input id="eventId" name="event_id" type="hidden" value="[^"]*">)/',
        '$1' . "\n" . '            ' . $fields,
        $html,
        1
    ) ?? $html;
}

function registro_set_message(string $html, string $message, bool $success): string
{
    if ($message === '') {
        return $html;
    }

    $class = $success ? 'registro-message registro-message--success' : 'registro-message registro-message--error';
    $escaped = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

    return preg_replace(
        '/<div id="registroMessage" class="registro-message" hidden><\/div>/',
        '<div id="registroMessage" class="' . $class . '">' . $escaped . '</div>',
        $html,
        1
    ) ?? $html;
}

function registro_set_confirmation_texts(string $html, string $date, string $turn): string
{
    $html = registro_replace_between_id(
        $html,
        'registroConfirmationIntro',
        'Hemos recibido tu inscripción para la partida del ' . registro_format_short_date($date) . '.'
    );

    return registro_replace_between_id($html, 'registroConfirmationSchedule', registro_confirmation_schedule($turn));
}

function registro_set_confirmation_modal(string $html, bool $success): string
{
    if (!$success) {
        return $html;
    }

    $html = preg_replace(
        '/<section class="ms-section__block registro-form" id="registroFormSection">/',
        '<section class="ms-section__block registro-form is-hidden" id="registroFormSection" aria-hidden="true">',
        $html,
        1
    ) ?? $html;

    return preg_replace(
        '/<div class="registro-modal registro-confirmation-modal burnout-popup" id="registroConfirmationModal" aria-hidden="true">/',
        '<div class="registro-modal registro-confirmation-modal burnout-popup is-open" id="registroConfirmationModal" aria-hidden="false" data-registration-success="true">',
        $html,
        1
    ) ?? $html;
}

function registro_hide_form(string $html): string
{
    return preg_replace(
        '/<section class="ms-section__block registro-form" id="registroFormSection">/',
        '<section class="ms-section__block registro-form is-hidden" id="registroFormSection" aria-hidden="true">',
        $html,
        1
    ) ?? $html;
}

function registro_set_intro_message(string $html, string $message): string
{
    if ($message === '') {
        return $html;
    }

    $escaped = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

    return preg_replace(
        '/(<section class="ms-section__block registro-form\b)/',
        '<div class="ms-section__block registro-message registro-message--error" role="alert">' . $escaped . '</div>' . "\n\n        " . '$1',
        $html,
        1
    ) ?? $html;
}

function registro_set_closed_message(string $html, string $message = 'Inscripción cerrada'): string
{
    $escaped = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

    return preg_replace(
        '/<div id="registroClosedMessage" class="registro-closed-message" hidden>.*?<\/div>/s',
        '<div id="registroClosedMessage" class="registro-closed-message" role="alert">' . $escaped . '</div>',
        $html,
        1
    ) ?? $html;
}

function registro_disable_form_actions(string $html): string
{
    $html = preg_replace(
        '/<form id="registroForm" class="registro-form" method="post" action="registro.php" novalidate([^>]*)>/',
        '<form id="registroForm" class="registro-form" method="post" action="registro.php" novalidate$1 data-registration-closed="true">',
        $html,
        1
    ) ?? $html;

    $html = preg_replace(
        '/<button class="registro-submit" id="enviarRegistro" type="submit"[^>]*>/',
        '<button class="registro-submit" id="enviarRegistro" type="submit" disabled>',
        $html,
        1
    ) ?? $html;

    return preg_replace(
        '/<button class="registro-clear" type="reset">/',
        '<button class="registro-clear" type="reset" disabled>',
        $html,
        1
    ) ?? $html;
}

function registro_set_capacity_data(string $html, int $remaining, int $maxAttendees): string
{
    $pattern = '/<form id="registroForm" class="registro-form" method="post" action="registro.php" novalidate([^>]*)>/';
    $attributes = sprintf(
        ' data-capacity-remaining="%d" data-capacity-max="%d"',
        max(0, $remaining),
        max(1, $maxAttendees)
    );

    return preg_replace(
        $pattern,
        '<form id="registroForm" class="registro-form" method="post" action="registro.php" novalidate$1' . $attributes . '>',
        $html,
        1
    ) ?? $html;
}

function registro_clean_list(array $values): array
{
    return array_map(static function ($value): string {
        if (!is_string($value)) {
            throw new BurnoutUserException('Datos de asistentes no válidos.');
        }
        return trim($value);
    }, $values);
}

function registro_valid_dni_letter(string $number, string $letter): bool
{
    $letters = 'TRWAGMYFPDXBNJZSQVHLCKE';

    return $letters[((int) $number) % 23] === strtoupper($letter);
}

function registro_is_valid_phone(string $phone): bool
{
    if (!preg_match('/^\+?[\d\s-]+$/', $phone)) {
        return false;
    }

    $digits = preg_replace('/\D+/', '', $phone) ?? '';

    return strlen($digits) >= 9;
}

function registro_is_valid_document(string $document): bool
{
    $value = burnout_normalize_document($document);

    if (preg_match('/^(\d{8})([A-Z])$/', $value, $matches)) {
        return registro_valid_dni_letter($matches[1], $matches[2]);
    }

    if (preg_match('/^([XYZ])(\d{7})([A-Z])$/', $value, $matches)) {
        $prefix = ['X' => '0', 'Y' => '1', 'Z' => '2'][$matches[1]];

        return registro_valid_dni_letter($prefix . $matches[2], $matches[3]);
    }

    return (bool) preg_match('/^(?:[A-Z]{3}\d{6}[A-Z]?|[A-Z]{2}\d{7})$/', $value);
}

function registro_assert_rate_limit(string $email): void
{
    $environment = getenv('BURNOUT_ENV') ?: (burnout_env_config()['default'] ?? 'local');
    if ($environment === 'local') {
        return;
    }

    $ipBlock = burnout_rate_limit_hit('public_registration_ip', burnout_client_ip(), 5, 60 * 60, 60 * 60);

    if ($ipBlock > 0) {
        throw new BurnoutUserException('Demasiados intentos de registro. Espera ' . max(1, (int) ceil($ipBlock / 60)) . ' minutos e inténtalo de nuevo.');
    }

    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $emailBlock = burnout_rate_limit_hit('public_registration_email', $email, 3, 60 * 60, 60 * 60);

        if ($emailBlock > 0) {
            throw new BurnoutUserException('Se han enviado demasiados registros con este correo. Espera ' . max(1, (int) ceil($emailBlock / 60)) . ' minutos e inténtalo de nuevo.');
        }
    }
}

function registro_email_event_title(array $registration): string
{
    $event = is_array($registration['event'] ?? null) ? $registration['event'] : [];
    $title = trim((string) ($event['title'] ?? ''));

    return $title !== '' ? $title : 'Burnout Airsoft';
}

function registro_email_event_label(array $registration): string
{
    $event = is_array($registration['event'] ?? null) ? $registration['event'] : [];
    $parts = [
        registro_email_event_title($registration),
        !empty($event['date']) ? registro_format_short_date((string) $event['date']) : '',
        trim((string) ($event['turn'] ?? '')),
    ];

    return implode(' - ', array_values(array_filter($parts, static function (string $part): bool {
        return trim($part) !== '';
    })));
}

function registro_build_confirmation_email(array $registration): string
{
    $attendees = $registration['attendees'] ?? [];
    $attendeeLines = array_map(static function (array $attendee): string {
        return (string) $attendee['name'];
    }, $attendees);
    $event = is_array($registration['event'] ?? null) ? $registration['event'] : [];
    $hours = registro_turn_hours((string) ($event['turn'] ?? ''));

    return sprintf(
        "Tu inscripción para el evento \"%s\" se ha registrado correctamente.\n\n" .
        "Recuerda que la hora de apertura será a las %s y la \n" .
        "hora de cierre de puertas a las %s\n\n" .
        "Resumen de los datos enviados:\n" .
        "• Número de asistentes: %d\n" .
        "• Lista de asistentes:\n%s\n\n" .
        "• Teléfono de contacto: %s\n" .
        "• Correo electrónico: %s\n" .
        "• Equipo: %s\n\n" .
        "Normativa:\n" .
        "https://drive.google.com/file/d/1ZwLOwiNFrWdmVO7XU9cix1nm4yUjLVK5/view?usp=sharing\n\n" .
        "Por favor, asegúrate de leer la normativa. Su incumplimiento podrá ser \n" .
        "sancionado por la organización, incluyendo la expulsión del terreno de \n" .
        "juego.\n\n" .
        "Gracias por tu inscripción.\n" .
        "Un saludo.",
        registro_email_event_label($registration),
        $hours['open'],
        $hours['close'],
        count($attendees),
        implode("\n", $attendeeLines),
        $registration['phone'],
        $registration['email'],
        $registration['team'] !== '' ? $registration['team'] : '-'
    );
}

function registro_send_confirmation_email(array $registration): void
{
    $subject = 'Confirmación de inscripción - ' . registro_email_event_title($registration);
    $body = registro_build_confirmation_email($registration);
    $notificationId = burnout_registration_notification_create(
        (int) $registration['id'],
        (string) $registration['email'],
        $subject,
        $body
    );

    burnout_registration_notification_send($notificationId);
}

function registro_assert_anti_spam(): void
{
    if (!burnout_check_csrf($_POST['csrf_token'] ?? null)) {
        throw new BurnoutUserException('Sesion caducada. Recarga la pagina e intentalo de nuevo.');
    }

    if (trim((string) ($_POST['company_website'] ?? '')) !== '') {
        throw new BurnoutUserException('No se ha podido procesar el registro.');
    }
}

function registro_save_submission(): array
{
    $eventId = filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT);

    if ($eventId === false || $eventId === null) {
        throw new BurnoutUserException('No se ha recibido el ID de la partida.');
    }

    $event = registro_find_event((int) $eventId);

    if (!$event) {
        throw new BurnoutUserException('La partida seleccionada no existe.');
    }

    if (registro_event_registration_closed($event)) {
        throw new BurnoutUserException('La inscripción está cerrada. No se admiten registros durante las 24 horas previas al evento.');
    }

    $email = registro_param('email', 'post');
    $phone = registro_param('telefono', 'post');
    $team = burnout_registration_team_name(registro_param('equipo', 'post'));
    $acceptedRules = isset($_POST['normativaAceptada']);
    $attendeeNames = registro_clean_list(is_array($_POST['attendee_name'] ?? null) ? $_POST['attendee_name'] : []);
    $attendeeDocuments = registro_clean_list(is_array($_POST['attendee_document'] ?? null) ? $_POST['attendee_document'] : []);
    $attendeeDocuments = burnout_registration_documents($attendeeDocuments);

    registro_assert_rate_limit($email);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new BurnoutUserException('Introduce una dirección electrónica válida.');
    }

    if (!registro_is_valid_phone($phone)) {
        throw new BurnoutUserException('Introduce un teléfono de contacto válido con al menos 9 números.');
    }

    if (!$acceptedRules) {
        throw new BurnoutUserException('Debes aceptar la normativa para completar el registro.');
    }

    if (!$attendeeNames || count($attendeeNames) !== count($attendeeDocuments)) {
        throw new BurnoutUserException('Completa el nombre y documento de todos los asistentes.');
    }

    if (count($attendeeNames) > 10) {
        throw new BurnoutUserException('No se pueden registrar más de 10 asistentes en el mismo formulario.');
    }

    $attendeeRoles = burnout_validate_registration_roles($_POST['attendee_role'] ?? null, count($attendeeNames));

    foreach ($attendeeNames as $index => $name) {
        $document = $attendeeDocuments[$index] ?? '';

        if ($name === '' || $document === '') {
            throw new BurnoutUserException('El nombre completo y documento son obligatorios para cada asistente.');
        }

        if (!registro_is_valid_document($document)) {
            throw new BurnoutUserException('Introduce un DNI, NIE o pasaporte válido para cada asistente.');
        }
    }

    $pdo = burnout_pdo();
    $pdo->beginTransaction();

    try {
        $lockedEvent = registro_find_event_for_update($pdo, (int) $eventId);

        if (!$lockedEvent) {
            throw new BurnoutUserException('La partida seleccionada no existe.');
        }

        if (registro_event_registration_closed($lockedEvent)) {
            throw new BurnoutUserException('La inscripción está cerrada. No se admiten registros durante las 24 horas previas al evento.');
        }

        burnout_assert_documents_available($pdo, (int) $eventId, $attendeeDocuments);

        if (count($attendeeNames) > registro_event_capacity_remaining($lockedEvent)) {
            throw new BurnoutUserException(registro_capacity_error_message());
        }

        $event = $lockedEvent;

        $registration = $pdo->prepare(
            'INSERT INTO registrations (event_id, email, phone, team_name, accepted_rules)
             VALUES (:event_id, :email, :phone, :team_name, 1)'
        );
        $registration->execute([
            'event_id' => $eventId,
            'email' => $email,
            'phone' => $phone,
            'team_name' => $team,
        ]);

        $registrationId = (int) $pdo->lastInsertId();
        $attendee = $pdo->prepare(
            'INSERT INTO registration_attendees (registration_id, event_id, full_name, document, weapon_role)
             VALUES (:registration_id, :event_id, :full_name, :document, :weapon_role)'
        );

        foreach ($attendeeNames as $index => $name) {
            $attendee->execute([
                'registration_id' => $registrationId,
                'event_id' => $eventId,
                'full_name' => $name,
                'document' => $attendeeDocuments[$index],
                'weapon_role' => $attendeeRoles[$index],
            ]);
        }

        $groups = burnout_hq_players($event['id']);
        burnout_hq_apply_player_assignments($event['id'], $groups, burnout_hq_balance_players($groups));

        $pdo->commit();

        return [
            'id' => $registrationId,
            'email' => $email,
            'phone' => $phone,
            'team' => $team ?? 'Sin equipo',
            'event' => $event,
            'attendees' => array_map(static function (string $name, string $document): array {
                return [
                    'name' => $name,
                    'document' => $document,
                ];
            }, $attendeeNames, $attendeeDocuments),
        ];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

$message = '';
$messageSuccess = false;
$submittedEvent = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        registro_assert_anti_spam();
        $registration = registro_save_submission();
        $submittedEvent = $registration['event'] ?? null;

        try {
            registro_send_confirmation_email($registration);
        } catch (Throwable $emailException) {
            error_log('No se ha podido enviar el correo de confirmacion del registro ' . $registration['id'] . ': ' . $emailException->getMessage());
        }

        $message = sprintf('Registro guardado correctamente. Número de registro: %d.', $registration['id']);
        $messageSuccess = true;
        $_POST = [];
    } catch (Throwable $exception) {
        $message = burnout_error_message($exception, 'completar la inscripción');
    }
}

$event = $submittedEvent;
$eventId = $event ? (int) $event['id'] : filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT);

if (!$event && ($eventId === false || $eventId === null)) {
    $eventId = filter_input(INPUT_GET, 'event_id', FILTER_VALIDATE_INT);
}

if (!$event && ($eventId === false || $eventId === null)) {
    $eventId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
}

if (!$event) {
    try {
        $event = $eventId ? registro_find_event((int) $eventId) : null;
    } catch (Throwable $exception) {
        $event = null;
        // Si la inscripción ya se guardó, conservar su confirmación.
        if (!$messageSuccess) {
            http_response_code(500);
            $message = burnout_error_message($exception, 'cargar la partida');
        } else {
            error_log($exception->getMessage());
        }
    }
}
$hasEvent = is_array($event);
$title = $hasEvent ? (string) $event['title'] : 'Selecciona una partida';
$date = $hasEvent ? (string) $event['date'] : '';
$turn = $hasEvent ? (string) $event['turn'] : '';
$registrationClosed = $hasEvent && registro_event_registration_closed($event);
$capacityFull = $hasEvent && registro_event_capacity_full($event);
$capacityRemaining = $hasEvent ? registro_event_capacity_remaining($event) : 0;
$maxAttendees = $hasEvent ? max(1, (int) ($event['max_attendees'] ?? 40)) : 40;

$html = file_get_contents(__DIR__ . '/registro.html');

if ($html === false) {
    http_response_code(500);
    echo 'Error al cargar el formulario de inscripción. Contacte con un administrador.';
    exit;
}

$html = registro_replace_between_id($html, 'registroEventoTitulo', $hasEvent ? 'INSCRIPCIÓN ' . $title : $title);
$html = registro_replace_between_id($html, 'registroEventoFecha', $hasEvent ? registro_format_date($date) : 'No seleccionada');
$html = registro_replace_between_id($html, 'registroEventoTurno', $hasEvent ? registro_format_turn($turn) : 'No seleccionado');
$html = registro_set_input_value($html, 'eventId', $hasEvent ? (string) $event['id'] : '');
$html = registro_insert_anti_spam_fields($html, burnout_csrf_token());
$html = registro_set_capacity_data($html, $capacityRemaining, $maxAttendees);
$html = $messageSuccess ? $html : registro_set_message($html, $message, false);
$html = $messageSuccess ? registro_set_confirmation_texts($html, $date, $turn) : $html;
$html = registro_set_confirmation_modal($html, $messageSuccess);

if (!$hasEvent && !$messageSuccess) {
    $html = registro_set_intro_message($html, 'No se ha seleccionado ninguna partida. Vuelve al calendario y abre el registro desde una partida disponible.');
    $html = registro_hide_form($html);
}

if (($registrationClosed || $capacityFull) && !$messageSuccess) {
    $html = registro_set_closed_message($html, $capacityFull ? 'Inscripción cerrada: aforo completo. Ponte en contacto por Instagram con @burnoutairsoft para confirmar la inscripción.' : 'Inscripción cerrada');
    $html = registro_hide_form($html);
}

$html = preg_replace('/<title>.*?<\/title>/s', '<title>Inscripción - ' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title>', $html, 1) ?? $html;

echo $html;
