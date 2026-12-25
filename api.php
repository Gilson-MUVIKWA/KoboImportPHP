<?php
session_start();
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/src/helpers.php';

use KoboImport\KoboClient;
use KoboImport\ExcelReader;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function out($data, int $status = 200): never {
    json_response($data, $status);
}

function get_client_from_request(): KoboClient {
    $server = $_POST['server'] ?? ($_SESSION['kobo_server'] ?? '');
    $token = trim((string)($_POST['token'] ?? ($_SESSION['kobo_token'] ?? '')));
    if ($server === '' || $token === '') {
        throw new RuntimeException('Connexion Kobo requise. Renseignez le serveur et le token.');
    }
    return new KoboClient((string)$server, $token);
}

function get_mapping(): array {
    $raw = $_POST['mapping'] ?? '{}';
    $mapping = is_string($raw) ? json_decode($raw, true) : $raw;
    if (!is_array($mapping)) {
        throw new RuntimeException('Mapping invalide.');
    }
    $clean = [];
    foreach ($mapping as $koboField => $excelColumn) {
        if (!is_string($koboField) || $koboField === '') continue;
        if (!is_string($excelColumn)) continue;
        $excelColumn = trim($excelColumn);
        if ($excelColumn === '') continue;
        $clean[$koboField] = $excelColumn;
    }
    return $clean;
}

function get_schema_questions(string $uid): array {
    $cache = $_SESSION['schema_cache'] ?? null;
    if (is_array($cache) && ($cache['uid'] ?? '') === $uid && is_array($cache['questions'] ?? null)) {
        return $cache['questions'];
    }
    return [];
}

function get_schema_choices(string $uid): array {
    $cache = $_SESSION['schema_cache'] ?? null;
    if (is_array($cache) && ($cache['uid'] ?? '') === $uid && is_array($cache['choices'] ?? null)) {
        return $cache['choices'];
    }
    return [];
}

function get_schema_version(string $uid): ?string {
    $cache = $_SESSION['schema_cache'] ?? null;
    if (is_array($cache) && ($cache['uid'] ?? '') === $uid && !empty($cache['version_id'])) {
        return (string)$cache['version_id'];
    }
    return null;
}

function flatten_questions(array $survey, array $choices = []): array {
    $choiceLists = [];
    foreach ($choices as $c) {
        if (!is_array($c)) continue;
        $list = $c['list_name'] ?? null;
        $name = $c['name'] ?? null;
        if (!is_string($list) || $list === '' || !is_string($name) || $name === '') continue;
        $label = $c['label'];
        if (is_array($label)) $label = reset($label);
        $choiceLists[$list][] = ['name' => $name, 'label' => is_scalar($label) ? (string)$label : $name];
    }

    $questions = [];
    $groupStack = [];
    $repeatStack = [];
    foreach ($survey as $q) {
        if (!is_array($q)) continue;
        $type = (string)($q['type'] ?? '');
        $name = (string)($q['name'] ?? ($q['$autoname'] ?? ''));
        if ($type === 'begin_group') {
            if ($name !== '') $groupStack[] = $name;
            continue;
        }
        if ($type === 'end_group') {
            if (!empty($groupStack)) array_pop($groupStack);
            continue;
        }
        if ($type === 'begin_repeat') {
            if ($name !== '') { $groupStack[] = $name; $repeatStack[] = $name; }
            continue;
        }
        if ($type === 'end_repeat') {
            if (!empty($groupStack)) array_pop($groupStack);
            if (!empty($repeatStack)) array_pop($repeatStack);
            continue;
        }
        if ($name === '') continue;
        if (in_array($type, ['note', 'calculate', 'acknowledge'], true)) continue;

        $path = $groupStack ? (implode('/', $groupStack) . '/' . $name) : $name;
        $label = $q['label'] ?? $name;
        if (is_array($label)) $label = reset($label);
        if (!is_scalar($label)) $label = $name;
        $required = $q['required'] ?? false;
        $requiredBool = ($required === true || $required === 'true' || $required === 'True' || $required === 'true()');
        $selectList = $q['select_from_list_name'] ?? ($q['list_name'] ?? null);
        $qChoices = (is_string($selectList) && isset($choiceLists[$selectList])) ? $choiceLists[$selectList] : [];
        $inRepeat = !empty($repeatStack);

        $questions[] = [
            'name' => $name,
            'path' => $path,
            'label' => (string)$label,
            'type' => $type,
            'required' => $requiredBool,
            'choices' => $qChoices,
            'in_repeat' => $inRepeat,
        ];
    }
    return $questions;
}

function is_media_type(string $type): bool {
    return in_array($type, ['image', 'audio', 'video', 'file', 'background-audio'], true);
}

function normalize_submission_value(array $question, $value) {
    $type = $question['type'] ?? 'text';
    if (is_string($value)) {
        $value = trim($value);
    }
    if ($value === '' || $value === null) return null;

    // Media fields: keep the raw path/filename; actual file resolution happens later.
    if (is_media_type($type)) {
        $s = trim((string)$value);
        return $s === '' ? null : $s;
    }

    // Select multiple: accept ; , or space separated, normalize to space-separated names
    if ($type === 'select_multiple') {
        if (is_array($value)) $parts = $value;
        else $parts = preg_split('/[;,\|]+/', (string)$value);
        $clean = [];
        foreach ($parts as $p) {
            $p = trim((string)$p);
            if ($p === '') continue;
            // also allow space-separated inside tokens
            foreach (preg_split('/\s+/', $p) as $p2) {
                $p2 = trim($p2);
                if ($p2 !== '') $clean[] = $p2;
            }
        }
        $clean = array_values(array_unique($clean));
        return $clean ? implode(' ', $clean) : null;
    }

    if (in_array($type, ['integer'], true)) {
        if (is_int($value)) return $value;
        $s = str_replace([' ', ','], ['', '.'], (string)$value);
        if (is_numeric($s)) return (int)round((float)$s);
        return (string)$value;
    }
    if (in_array($type, ['decimal', 'range'], true)) {
        if (is_int($value) || is_float($value)) return $value;
        $s = str_replace([' ', ','], ['', '.'], (string)$value);
        if (is_numeric($s)) return (float)$s;
        return (string)$value;
    }
    if (in_array($type, ['date'], true)) {
        $s = (string)$value;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return $s;
        $ts = strtotime($s);
        if ($ts !== false) return date('Y-m-d', $ts);
        return $s;
    }
    if (in_array($type, ['datetime', 'start', 'end'], true)) {
        $s = (string)$value;
        $ts = strtotime($s);
        if ($ts !== false) return date('c', $ts);
        return $s;
    }
    if (in_array($type, ['time'], true)) {
        $s = (string)$value;
        $ts = strtotime($s);
        if ($ts !== false) return date('H:i:s', $ts);
        return $s;
    }
    if (in_array($type, ['geopoint'], true)) {
        // Accept "lat lon alt acc" or "lat,lon" or "lat;lon"
        $s = str_replace([',', ';'], ' ', (string)$value);
        $s = trim(preg_replace('/\s+/', ' ', $s));
        return $s;
    }

    // select_one and text and others: return as string
    if (is_bool($value)) return $value ? '1' : '0';
    if (is_int($value) || is_float($value)) return $value;
    return (string)$value;
}

function resolve_media_file(string $value, string $mediaBaseDir = ''): array {
    $raw = trim($value);
    if ($raw === '') throw new RuntimeException('Chemin média vide.');

    // Normalize slashes for Windows paths
    $candidates = [];
    $isAbsolute = preg_match('/^[A-Za-z]:[\\\\\\/]/', $raw) || str_starts_with($raw, '\\\\') || str_starts_with($raw, '/');
    if ($isAbsolute) {
        $candidates[] = $raw;
    } else {
        if ($mediaBaseDir !== '') {
            $candidates[] = rtrim($mediaBaseDir, "\\/") . DIRECTORY_SEPARATOR . $raw;
        }
        $candidates[] = $raw; // relative to cwd as last resort
    }

    foreach ($candidates as $candidate) {
        $real = is_file($candidate) ? $candidate : null;
        if ($real === null) continue;
        $ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
        $allowed = ['jpg','jpeg','png','gif','webp','bmp','tif','tiff','mp3','wav','ogg','m4a','mp4','3gp','pdf','csv','txt','xlsx','xls','doc','docx','zip'];
        // allow any existing file, but warn by extension? no, keep permissive
        $basename = basename($real);
        // Kobo expects filename; sanitize to avoid weird chars
        $safeName = preg_replace('/[^A-Za-z0-9._\-]/', '_', $basename);
        if ($safeName === '' || $safeName === '_' ) $safeName = 'media_' . uniqid() . ($ext ? '.' . $ext : '');
        $mime = @mime_content_type($real) ?: 'application/octet-stream';
        return ['path' => $real, 'filename' => $safeName, 'mime' => $mime];
    }

    $hint = $mediaBaseDir !== '' ? " (dossier média: {$mediaBaseDir})" : " (aucun dossier média configuré)";
    throw new RuntimeException("Fichier média introuvable: {$raw}{$hint}");
}

function build_submission(array $mapping, array $questionsByPath, array $row, ?string $versionId, string $mediaBaseDir = ''): array {
    $submission = [];
    $attachments = [];
    foreach ($mapping as $koboField => $excelColumn) {
        if (!array_key_exists($excelColumn, $row)) continue;
        $value = $row[$excelColumn];
        $question = $questionsByPath[$koboField] ?? ['type' => 'text', 'path' => $koboField, 'name' => $koboField];
        $normalized = normalize_submission_value($question, $value);
        if ($normalized === null) continue;

        $type = $question['type'] ?? 'text';
        if (is_media_type($type)) {
            $media = resolve_media_file((string)$normalized, $mediaBaseDir);
            // The XML/JSON value must be the filename; the actual file is uploaded as attachment.
            $normalized = $media['filename'];
            $attachments[] = [
                'field' => $question['path'] ?? $koboField,
                'path' => $media['path'],
                'filename' => $media['filename'],
                'mime' => $media['mime'],
            ];
        }

        set_nested_value($submission, $question['path'] ?? $koboField, $normalized);
    }
    if ($versionId) {
        $submission['__version__'] = $versionId;
    }
    return ['submission' => $submission, 'attachments' => $attachments];
}

function set_nested_value(array &$target, string $path, $value): void {
    $parts = array_values(array_filter(explode('/', $path), fn($p) => $p !== ''));
    if (empty($parts)) return;
    $ref = &$target;
    $last = array_pop($parts);
    foreach ($parts as $p) {
        if (!isset($ref[$p]) || !is_array($ref[$p])) $ref[$p] = [];
        $ref = &$ref[$p];
    }
    $ref[$last] = $value;
}

function validate_mapping(array $mapping, array $questions): array {
    $errors = [];
    $known = [];
    foreach ($questions as $q) { $known[$q['path']] = true; $known[$q['name']] = true; }
    foreach ($mapping as $kobo => $col) {
        if (!isset($known[$kobo])) {
            $errors[] = "Champ Kobo inconnu dans le mapping: {$kobo}";
        }
    }
    return $errors;
}

try {
    ensure_post();
    check_csrf();

    $action = '';
    foreach (['connect','schema','preview','import','disconnect','validate'] as $a) {
        if (isset($_POST[$a])) { $action = $a; break; }
    }
    if ($action === '') out(['ok' => false, 'error' => 'Action inconnue.'], 400);

    $server = (string)($_POST['server'] ?? ($_SESSION['kobo_server'] ?? 'https://kf.kobotoolbox.org'));
    $token = trim((string)($_POST['token'] ?? ($_SESSION['kobo_token'] ?? '')));

    if ($action === 'disconnect') {
        unset($_SESSION['kobo_token'], $_SESSION['kobo_server'], $_SESSION['excel_data'], $_SESSION['excel_meta'], $_SESSION['schema_cache']);
        out(['ok' => true]);
    }

    if ($action === 'connect') {
        $client = new KoboClient($server, $token);
        $me = $client->testConnection();
        // Only store credentials after successful authentication
        $_SESSION['kobo_server'] = $server;
        $_SESSION['kobo_token'] = $token;
        $projects = $client->getProjects();
        $list = array_map(function ($p) {
            $name = $p['name'] ?? '';
            if ($name === '' && isset($p['settings']['form_title'])) $name = $p['settings']['form_title'];
            if ($name === '' && isset($p['settings']['name'])) $name = $p['settings']['name'];
            return [
                'uid' => $p['uid'] ?? '',
                'name' => $name !== '' ? $name : '(Projet sans titre)',
                'asset_type' => $p['asset_type'] ?? '',
                'deployment_status' => $p['deployment_status'] ?? ($p['deployment__active'] ?? null),
                'date_modified' => $p['date_modified'] ?? null,
                'owner__username' => $p['owner__username'] ?? null,
                'has_deployment' => !empty($p['has_deployment']) || !empty($p['deployment__active']),
            ];
        }, $projects);
        out(['ok' => true, 'user' => $me, 'projects' => $list, 'server' => $server]);
    }

    if ($action === 'preview') {
        if (empty($_FILES['excel']) || !is_array($_FILES['excel'])) {
            throw new RuntimeException('Aucun fichier reçu.');
        }
        $file = $_FILES['excel'];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $code = (int)($file['error'] ?? 0);
            $map = [
                UPLOAD_ERR_INI_SIZE => 'Fichier trop volumineux (limite serveur PHP).',
                UPLOAD_ERR_FORM_SIZE => 'Fichier trop volumineux.',
                UPLOAD_ERR_PARTIAL => 'Téléversement incomplet.',
                UPLOAD_ERR_NO_FILE => 'Aucun fichier sélectionné.',
            ];
            throw new RuntimeException($map[$code] ?? 'Erreur de téléversement (code ' . $code . ').');
        }
        $tmp = $file['tmp_name'] ?? '';
        if (!is_string($tmp) || $tmp === '' || !is_uploaded_file($tmp)) {
            throw new RuntimeException('Fichier téléversé invalide.');
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0) throw new RuntimeException('Le fichier est vide.');
        if ($size > 15 * 1024 * 1024) throw new RuntimeException('Fichier trop volumineux (max 15 Mo).');

        $originalName = (string)($file['name'] ?? 'import.xlsx');
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowed = ['xlsx', 'xls', 'csv'];
        if (!in_array($ext, $allowed, true)) {
            throw new RuntimeException('Format non supporté. Utilisez un fichier .xlsx, .xls ou .csv.');
        }

        $data = ExcelReader::read($tmp);
        $_SESSION['excel_data'] = $data;
        $_SESSION['excel_meta'] = [
            'name' => $originalName,
            'size' => $size,
            'loaded_at' => date('c'),
        ];
        out([
            'ok' => true,
            'headers' => $data['headers'],
            'sample' => array_slice($data['rows'], 0, 5),
            'total' => count($data['rows']),
            'total_rows_in_sheet' => $data['total_rows_in_sheet'] ?? count($data['rows']),
            'truncated' => !empty($data['truncated']),
            'file' => $_SESSION['excel_meta'],
        ]);
    }

    $client = get_client_from_request();

    if ($action === 'schema') {
        $uid = sanitize_uid((string)($_POST['uid'] ?? ''));
        $details = $client->getFormDetails($uid);
        $questions = flatten_questions($details['survey'], $details['choices']);
        $asset = $details['asset'];
        $name = $asset['name'] ?? ($asset['settings']['form_title'] ?? $uid);
        $versionId = $details['version_id'] ?? null;
        $_SESSION['schema_cache'] = [
            'uid' => $uid,
            'questions' => $questions,
            'choices' => $details['choices'],
            'version_id' => $versionId,
            'name' => $name,
        ];
        out([
            'ok' => true,
            'asset' => $name,
            'uid' => $uid,
            'version_id' => $versionId,
            'questions' => $questions,
            'deployment_active' => $asset['deployment__active'] ?? null,
        ]);
    }

    if ($action === 'validate' || $action === 'import') {
        $uid = sanitize_uid((string)($_POST['uid'] ?? ''));
        $mapping = get_mapping();
        $rows = $_SESSION['excel_data']['rows'] ?? [];
        if (!$rows) throw new RuntimeException('Aucun fichier Excel prévisualisé. Chargez puis prévisualisez le fichier.');
        if (!$mapping) throw new RuntimeException('Mapping manquant. Associez au moins une colonne.');

        $questions = get_schema_questions($uid);
        $questionsByPath = [];
        foreach ($questions as $q) { $questionsByPath[$q['path']] = $q; $questionsByPath[$q['name']] = $q; }
        $mappingErrors = $questions ? validate_mapping($mapping, $questions) : [];

        $mode = (string)($_POST['mode'] ?? 'test');
        $start = max(0, (int)($_POST['start'] ?? 0));
        $requestedLimit = (int)($_POST['limit'] ?? 0);
        $dryRun = $action === 'validate' || ((string)($_POST['dry_run'] ?? '') === '1');
        $mediaBaseDir = trim((string)($_POST['media_base_dir'] ?? ''));

        $totalAvailable = count($rows);
        if ($start >= $totalAvailable) throw new RuntimeException('Index de départ hors limites.');

        if ($mode === 'all') {
            $limit = $totalAvailable - $start;
        } else {
            $limit = 1;
        }
        if ($requestedLimit > 0) $limit = min($limit, $requestedLimit);
        $end = min($totalAvailable, $start + $limit);

        $versionId = get_schema_version($uid);
        // If no cached version (schema not loaded this session), try to fetch it
        if ($versionId === null) {
            try {
                $details = $client->getFormDetails($uid);
                $versionId = isset($details['version_id']) ? (string)$details['version_id'] : null;
                if (!empty($details['survey'])) {
                    $questions = flatten_questions($details['survey'], $details['choices'] ?? []);
                    $questionsByPath = [];
                    foreach ($questions as $q) { $questionsByPath[$q['path']] = $q; $questionsByPath[$q['name']] = $q; }
                    $_SESSION['schema_cache'] = [
                        'uid' => $uid,
                        'questions' => $questions,
                        'choices' => $details['choices'] ?? [],
                        'version_id' => $versionId,
                        'name' => $details['asset']['name'] ?? $uid,
                    ];
                }
            } catch (\Throwable $e) {
                // continue without version id
            }
        }

        $processed = 0;
        $success = 0;
        $errors = [];
        $warnings = [];
        $previewSubmissions = [];

        if ($mappingErrors) {
            foreach ($mappingErrors as $me) $warnings[] = $me;
        }

        // Check for unsupported/complex mapped fields
        foreach ($mapping as $koboField => $col) {
            $q = $questionsByPath[$koboField] ?? null;
            if (!$q) continue;
            $t = $q['type'] ?? '';
            if (is_media_type($t)) {
                $warnings[] = "Champ '{$koboField}' ({$t}) : la valeur Excel doit être le chemin complet du fichier (ou son nom si un dossier média est indiqué). Le fichier sera téléversé comme pièce jointe.";
            }
            if (!empty($q['in_repeat'])) {
                $warnings[] = "Champ '{$koboField}': appartient à un groupe répétitif. L'import de répétitions n'est pas entièrement pris en charge (structure simple uniquement).";
            }
        }
        $warnings = array_values(array_unique($warnings));

        for ($i = $start; $i < $end; $i++) {
            $row = $rows[$i];
            $excelRowNumber = $i + 2; // header is row 1
            try {
                $built = build_submission($mapping, $questionsByPath, $row, $versionId, $mediaBaseDir);
            } catch (\Throwable $e) {
                $processed++;
                $errors[] = ['row' => $excelRowNumber, 'error' => $e->getMessage()];
                continue;
            }
            $submission = $built['submission'];
            $attachments = $built['attachments'];

            // Remove __version__ for empty check; keep it when sending
            $payloadForCheck = $submission;
            unset($payloadForCheck['__version__']);
            if (empty($payloadForCheck)) {
                $processed++;
                $errors[] = ['row' => $excelRowNumber, 'error' => 'Ligne vide après mapping (aucune valeur à envoyer).'];
                continue;
            }

            if ($dryRun) {
                $processed++;
                $success++;
                if (count($previewSubmissions) < 3) {
                    $previewSubmissions[] = ['row' => $excelRowNumber, 'submission' => $submission, 'attachments' => array_map(fn($a) => $a['filename'], $attachments)];
                }
                continue;
            }

            try {
                $response = $client->submit($uid, $submission, $attachments);
                // verify response indicates success
                if (!is_array($response) || empty($response['ok'])) {
                    throw new RuntimeException('Réponse API inattendue lors de la soumission.');
                }
                $processed++;
                $success++;
            } catch (\Throwable $e) {
                $processed++;
                $errors[] = ['row' => $excelRowNumber, 'error' => $e->getMessage()];
            }
        }

        out([
            'ok' => true,
            'mode' => $dryRun ? 'dry_run' : $mode,
            'dry_run' => $dryRun,
            'start' => $start,
            'end' => $end - 1,
            'processed' => $processed,
            'success' => $success,
            'errors' => $errors,
            'warnings' => $warnings,
            'version_id' => $versionId,
            'next_start' => $end < $totalAvailable ? $end : null,
            'total_rows' => $totalAvailable,
            'preview_submissions' => $previewSubmissions,
        ]);
    }

    out(['ok' => false, 'error' => 'Action inconnue.'], 400);
} catch (\Throwable $e) {
    $msg = $e->getMessage();
    // Avoid leaking local paths
    $msg = str_replace([__DIR__, '\\'], ['[app]', '/'], $msg);
    out(['ok' => false, 'error' => $msg], 400);
}
