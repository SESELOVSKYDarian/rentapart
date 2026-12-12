<?php
declare(strict_types=1);

/*
 * Avisos por correo de las reservas.
 * Usa la función mail() de PHP, que funciona en la mayoría de los hostings compartidos.
 * Están apagados hasta que se active 'mail.enabled' en config/config.php.
 * Si un correo no sale, la reserva igual queda registrada: el error solo se anota en el log.
 */

function mail_enabled(): bool
{
    return (bool)cfg('mail.enabled', false) && filter_var((string)cfg('mail.from', ''), FILTER_VALIDATE_EMAIL) !== false;
}

/** Quita saltos de línea y caracteres de control para que nada se cuele en las cabeceras. */
function mail_clean_header(string $value): string
{
    return trim(preg_replace('/[\r\n\x00-\x1F\x7F]+/', ' ', $value));
}

function send_mail(string $to, string $subject, string $body, string $replyTo = ''): bool
{
    if (!mail_enabled() || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
        return false;
    }
    $from = (string)cfg('mail.from');
    $fromName = mail_clean_header((string)cfg('mail.from_name', 'rentapart'));
    $headers = [
        'From'                      => ($fromName !== '' ? mb_encode_mimeheader($fromName, 'UTF-8') . ' ' : '') . '<' . $from . '>',
        'MIME-Version'              => '1.0',
        'Content-Type'              => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => '8bit',
        'X-Mailer'                  => 'rentapart',
    ];
    if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL) !== false) {
        $headers['Reply-To'] = $replyTo;
    }
    $plainSubject = mail_clean_header($subject);
    $subject = mb_encode_mimeheader($plainSubject, 'UTF-8');
    $body = str_replace(["\r\n", "\r"], "\n", $body);
    try {
        $ok = mail($to, $subject, $body, $headers, '-f' . $from);
    } catch (Throwable $e) {
        $ok = false;
    }
    if (!$ok) {
        error_log('rentapart: no se pudo enviar el correo a ' . $to . ' (' . $plainSubject . ')');
    }
    return $ok;
}

/** Datos completos de una reserva para armar los correos (con la propiedad y su agente). */
function reservation_mail_data(string $code): ?array
{
    $r = q('SELECT r.*, p.name AS property_name, p.district, p.city, u.name AS agent_name, u.email AS agent_email
            FROM reservations r JOIN properties p ON p.id = r.property_id JOIN users u ON u.id = p.agent_id
            WHERE r.code = ?', [$code])->fetch();
    return $r ?: null;
}

function reservation_mail_summary(array $r): string
{
    $place = trim($r['district'] . ', ' . $r['city'], ', ');
    return "Código de reserva: {$r['code']}\n"
        . "Propiedad: {$r['property_name']}" . ($place !== '' ? " ({$place})" : '') . "\n"
        . 'Entrada: ' . date_label($r['check_in']) . "\n"
        . 'Salida: ' . date_label($r['check_out']) . "\n"
        . 'Noches: ' . (int)$r['nights'] . "\n"
        . 'Huéspedes: ' . (int)$r['guests'] . "\n"
        . 'Total: ' . money($r['total']) . "\n";
}

function mail_signature(): string
{
    $s = settings_all();
    $lines = ["\n--\nrentapart"];
    if ($s['contact_email'] !== '') {
        $lines[] = $s['contact_email'];
    }
    if ($s['contact_whatsapp'] !== '') {
        $lines[] = 'WhatsApp: +' . $s['contact_whatsapp'];
    }
    return implode("\n", $lines) . "\n";
}

/** Al crear una solicitud: aviso al huésped y al agente. Devuelve true si salió el correo al huésped. */
function notify_reservation_created(string $code): bool
{
    if (!mail_enabled()) {
        return false;
    }
    $r = reservation_mail_data($code);
    if ($r === null) {
        return false;
    }
    $summary = reservation_mail_summary($r);
    $contact = (string)settings_all()['contact_email'];

    $guestOk = send_mail(
        $r['guest_email'],
        'Recibimos tu solicitud de reserva ' . $r['code'],
        "Hola, {$r['guest_name']}:\n\n"
        . "Recibimos tu solicitud. Todavía no está confirmada: el anfitrión la revisa y te escribimos apenas la confirme.\n"
        . "No se realizó ningún cobro.\n\n"
        . $summary . mail_signature(),
        $contact
    );

    $agentBody = "Hay una nueva solicitud de reserva para revisar.\n\n"
        . $summary
        . "\nHuésped: {$r['guest_name']}\nCorreo: {$r['guest_email']}\nTeléfono: {$r['guest_phone']}\n\n"
        . 'Confirmala o cancelala desde el panel: ' . panel_url('admin/reservations.php?status=pending') . "\n";
    send_mail($r['agent_email'], 'Nueva solicitud: ' . $r['property_name'] . ' (' . date_label($r['check_in']) . ')', $agentBody, $r['guest_email']);

    $copy = (string)cfg('mail.admin_copy', '');
    if ($copy !== '' && mb_strtolower($copy) !== mb_strtolower($r['agent_email'])) {
        send_mail($copy, 'Nueva solicitud: ' . $r['property_name'] . ' (' . date_label($r['check_in']) . ')', $agentBody, $r['guest_email']);
    }
    return $guestOk;
}

/** Cuando el agente confirma o cancela: aviso al huésped. */
function notify_reservation_status(int $reservationId): void
{
    if (!mail_enabled()) {
        return;
    }
    $code = (string)q('SELECT code FROM reservations WHERE id = ?', [$reservationId])->fetchColumn();
    $r = $code !== '' ? reservation_mail_data($code) : null;
    if ($r === null || !in_array($r['status'], ['confirmed', 'cancelled'], true)) {
        return;
    }
    $contact = (string)settings_all()['contact_email'];
    $replyTo = $contact !== '' ? $contact : $r['agent_email'];
    if ($r['status'] === 'confirmed') {
        send_mail($r['guest_email'], 'Tu reserva está confirmada: ' . $r['code'],
            "Hola, {$r['guest_name']}:\n\n¡Tu reserva está confirmada! Te esperamos.\n\n"
            . reservation_mail_summary($r)
            . "\nSi tenés alguna consulta, respondé este correo." . mail_signature(), $replyTo);
    } else {
        send_mail($r['guest_email'], 'Tu solicitud de reserva fue cancelada: ' . $r['code'],
            "Hola, {$r['guest_name']}:\n\nTu solicitud de reserva fue cancelada y las fechas quedaron libres.\n"
            . "Si creés que es un error o querés buscar otras fechas, respondé este correo.\n\n"
            . reservation_mail_summary($r) . mail_signature(), $replyTo);
    }
}

/** URL absoluta al panel (para los correos). Usa 'app.url' si está configurada. */
function panel_url(string $path): string
{
    $root = rtrim((string)cfg('app.url', ''), '/');
    if ($root === '') {
        $host = preg_replace('/[^A-Za-z0-9.:\-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $root = (cfg('app.https', false) ? 'https://' : 'http://') . $host . rtrim((string)cfg('app.base_url', ''), '/');
    }
    return $root . '/' . ltrim($path, '/');
}
