<?php
declare(strict_types=1);

namespace Portal;

use DateTimeImmutable;
use RuntimeException;

final class InputError extends RuntimeException {}
final class Forbidden extends RuntimeException {}
final class Missing extends RuntimeException {}

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function dateInput(string $value): ?string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
        return null;
    }
    [$year, $month, $day] = array_map('intval', explode('-', $value));
    return checkdate($month, $day, $year) ? $value : null;
}

function monthInput(string $value): ?DateTimeImmutable
{
    return dateInput($value . '-01') ? new DateTimeImmutable($value . '-01') : null;
}

function amountInput(string $value): ?float
{
    if (!preg_match('/^\d{1,9}(?:[,.]\d{1,2})?$/D', trim($value))) {
        return null;
    }
    $amount = (float) str_replace(',', '.', $value);
    return $amount > 0 ? $amount : null;
}

function textInput(array $source, string $key, int $max, bool $required = true): string
{
    $value = trim(is_string($source[$key] ?? null) ? $source[$key] : '');
    if (($required && $value === '') || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $max) {
        throw new InputError('Vérifiez les champs du formulaire et la longueur des textes.');
    }
    return $value;
}

function field(array $source, string $key, string $default = ''): string
{
    return is_string($source[$key] ?? null) ? $source[$key] : $default;
}

function idInput(mixed $value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id) {
        throw new InputError('Sélectionnez un élément valide.');
    }
    return $id;
}

function recordId(mixed $value): int
{
    return is_array($value) ? (int) ($value[0] ?? 0) : (int) $value;
}

function recordName(mixed $value): string
{
    return is_array($value) ? (string) ($value[1] ?? '—') : '—';
}

function stateLabel(string $state): string
{
    return statusOptions()[$state] ?? 'Statut non renseigné';
}

function statusOptions(): array
{
    return [
        'draft' => 'Brouillon', 'submitted' => 'En attente', 'confirm' => 'En attente',
        'validate1' => 'Deuxième validation', 'validate' => 'Validé', 'approved' => 'Approuvée',
        'posted' => 'Comptabilisée', 'in_payment' => 'En paiement', 'paid' => 'Payée dans Odoo',
        'refuse' => 'Refusé', 'refused' => 'Refusée', 'cancel' => 'Annulé',
    ];
}

function stateTone(string $state): string
{
    return match ($state) {
        'validate', 'approved', 'paid' => 'green',
        'submitted', 'confirm', 'validate1', 'in_payment' => 'amber',
        'refuse', 'refused' => 'red',
        default => 'neutral',
    };
}

function uploadMime(string $name, string $bytes): ?string
{
    $allowed = [
        'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png', 'webp' => 'image/webp',
    ];
    $actual = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    return $actual && $actual === ($allowed[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? null) ? $actual : null;
}

function receipt(array $upload, bool $required): ?array
{
    $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
    if (!$required && $error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($error !== UPLOAD_ERR_OK || !is_string($upload['tmp_name'] ?? null)
        || !is_uploaded_file($upload['tmp_name']) || ($upload['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new InputError('Joignez un PDF ou une image JPG, PNG ou WebP de 5 Mo maximum.');
    }
    $bytes = file_get_contents($upload['tmp_name']);
    $rawName = str_replace('\\', '/', (string) $upload['name']);
    $name = preg_replace('/[\x00-\x1f\x7f]/', '', basename($rawName));
    $mime = $bytes !== false ? uploadMime($name, $bytes) : null;
    if (!$mime || strlen($name) > 200 || !mb_check_encoding($name, 'UTF-8')
        || (str_starts_with($mime, 'image/') && !@getimagesizefromstring($bytes))) {
        throw new InputError('Le contenu du justificatif doit correspondre à un PDF ou à une image JPG, PNG ou WebP.');
    }
    return ['name' => $name, 'type' => 'binary', 'mimetype' => $mime, 'datas' => base64_encode($bytes)];
}

function url(string $page, array $parameters = []): string
{
    return 'index.php?' . http_build_query(['page' => $page] + $parameters, '', '&', PHP_QUERY_RFC3986);
}

function redirect(string $page, array $parameters = []): never
{
    header('Location: ' . url($page, $parameters), true, 303);
    exit;
}

function csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function verifyCsrf(array $source): void
{
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], field($source, 'csrf'))) {
        throw new Forbidden('Votre formulaire a expiré. Actualisez la page et réessayez.');
    }
}

function decimal(float|int $value): string
{
    return number_format($value, floor($value) === (float) $value ? 0 : 2, ',', "\u{202f}");
}

function money(float|int $value, string $currency = 'MAD'): string
{
    return decimal($value) . "\u{202f}" . $currency;
}

function monthLabel(DateTimeImmutable $date): string
{
    $names = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
    return $names[(int) $date->format('n') - 1] . ' ' . $date->format('Y');
}

function dateLabel(mixed $date): string
{
    $day = is_string($date) ? dateInput(substr($date, 0, 10)) : null;
    if (!$day) {
        return '—';
    }
    $time = new DateTimeImmutable($day);
    $names = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    return $time->format('j') . ' ' . $names[(int) $time->format('n') - 1] . ' ' . $time->format('Y');
}

function rangeLabel(array $row): string
{
    $from = $row['request_date_from'] ?? $row['date_from'] ?? $row['date'] ?? false;
    $to = $row['request_date_to'] ?? $row['date_to'] ?? false;
    return dateLabel($from) . ($to && $to !== $from ? ' – ' . dateLabel($to) : '');
}
