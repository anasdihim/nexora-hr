<?php
declare(strict_types=1);

namespace Portal;

require __DIR__ . '/../app/Support.php';
require __DIR__ . '/../app/Odoo.php';
require __DIR__ . '/../app/Hr.php';
require __DIR__ . '/../app/Local.php';
require __DIR__ . '/../app/Export.php';
require __DIR__ . '/../app/View.php';

use DateTimeImmutable;
use Throwable;

boot();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$page = field($_GET, 'page', 'dashboard');
$pages = ['dashboard', 'profile', 'leaves', 'expenses', 'expense', 'allocations', 'notices',
    'hr', 'people', 'reports', 'search', 'settings', 'help', 'login', 'preview', 'attachment', 'notice-count', 'export'];
if (!in_array($page, $pages, true)) {
    http_response_code(404);
    $page = 'missing';
}
$auth = $_SESSION['auth'] ?? null;
$error = null;
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$version = null;
$connection = 'unknown';
$hr = null;
$permissions = ['requests' => false, 'expenses' => false, 'people' => false];
$month = monthInput(field($_GET, 'month')) ?? new DateTimeImmutable('first day of this month');
$data = [];
$unread = null;
$filter = $_GET;
$wantsJson = in_array($page, ['preview', 'notice-count'], true);
$view = $page;

try {
    if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
        http_response_code(405);
        header('Allow: GET, HEAD, POST');
        throw new InputError('Cette méthode HTTP est indisponible.');
    }
    if ($method === 'POST') {
        verifyCsrf($_POST);
        $action = field($_POST, 'action');
        if ($action !== 'preview') {
            unset($_SESSION['csrf']);
        }
        if ($action === 'logout') {
            $_SESSION = [];
            session_regenerate_id(true);
            redirect('login');
        }
        if ($action === 'login' && !$auth) {
            $login = textInput($_POST, 'login', 200);
            $credential = field($_POST, 'credential');
            if ($credential === '' || strlen($credential) > 512) {
                throw new InputError('Saisissez votre mot de passe ou votre clé API Odoo.');
            }
            if (($_SESSION['login_after'] ?? 0) > time()) {
                http_response_code(429);
                throw new InputError('Patientez quelques secondes avant de réessayer.');
            }
            $_SESSION['login_after'] = time() + 3;
            $uid = Odoo::fromEnvironment()->authenticate($login, $credential);
            $instance = new Hr(Odoo::fromEnvironment($uid, $credential), $uid);
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['auth'] = ['uid' => $instance->uid, 'credential' => $credential, 'last' => time()];
            redirect($instance->employee ? 'dashboard' : 'hr');
        }
    }

    if (!$auth) {
        $view = 'login';
        if ($wantsJson) {
            throw new Forbidden('Connectez-vous à votre compte Odoo.');
        }
        if ($method === 'GET' && $page !== 'login' && $page !== 'dashboard') {
            redirect('login');
        }
        $rpc = Odoo::fromEnvironment();
        // The form is local; the actual sign-in still verifies Odoo and credentials.
        $data['configured'] = $rpc->configured();
    } else {
        $_SESSION['auth']['last'] = time();
        $hr = new Hr(Odoo::fromEnvironment((int) $auth['uid'], $auth['credential']), (int) $auth['uid']);
        $connection = 'online';
        $version = $_SESSION['erp_version'] ??= $hr->rpc->version();
        $hr->setOdooVersion($version);

        if ($page === 'notice-count') {
            $data = $hr->employee ? noticesSeen($hr, $hr->notices()) : [];
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['unread' => count(array_filter($data, static fn($notice) => $notice['unread']))], JSON_THROW_ON_ERROR);
            exit;
        }

        if ($page === 'login') {
            redirect('dashboard');
        }

        $parallelPermissions = $method !== 'POST' && in_array($page, ['dashboard', 'leaves', 'expenses', 'allocations', 'profile'], true);
        if ($page !== 'preview' && !$parallelPermissions) {
            $permissions = $hr->permissions();
        }
        $navigationReads = $parallelPermissions ? $hr->permissionReads() : [];
        if ($method === 'POST') {
            switch ($action) {
                case 'preview':
                    $duration = $hr->previewLeave($_POST);
                    header('Content-Type: application/json; charset=UTF-8');
                    echo json_encode(['duration' => $duration], JSON_THROW_ON_ERROR);
                    exit;
                case 'leave':
                    $hr->createLeave($_POST, $_FILES['receipt'] ?? []);
                    $_SESSION['flash'] = 'Votre demande de congé a été enregistrée dans Odoo.';
                    redirect('leaves');
                case 'cancel-leave':
                    $hr->cancelOwnLeave(idInput(field($_POST, 'id')), $_POST);
                    $_SESSION['flash'] = 'Votre congé a été annulé dans Odoo.';
                    redirect('leaves', ['status' => 'cancel']);
                case 'allocation':
                    $hr->createAllocation($_POST);
                    $_SESSION['flash'] = 'Votre demande d’allocation a été enregistrée dans Odoo.';
                    redirect('allocations');
                case 'expense':
                    $id = $hr->createExpense($_POST, $_FILES['receipt'] ?? []);
                    $_SESSION['flash'] = 'Le brouillon et le justificatif ont été enregistrés dans Odoo. Vous pouvez les envoyer pour validation.';
                    redirect('expense', ['id' => $id]);
                case 'submit-expense':
                    $id = idInput(field($_POST, 'id'));
                    $hr->submitExpense($id);
                    $_SESSION['flash'] = 'La note de frais a été soumise à Odoo.';
                    redirect('expense', ['id' => $id]);
                case 'decision':
                    $kind = field($_POST, 'kind');
                    $hr->decide($kind, idInput(field($_POST, 'id')), field($_POST, 'decision'), $_POST);
                    $_SESSION['flash'] = 'Votre décision a été enregistrée dans Odoo.';
                    redirect('hr', ['kind' => $kind, 'status' => field($_POST, 'decision') === 'undo' ? 'refuse' : 'pending']);
                case 'read-notices':
                    noticesSeen($hr, $hr->notices(), true);
                    redirect('notices');
                default:
                    throw new InputError('Cette action n’est pas disponible.');
            }
        }

        if (in_array($page, ['hr', 'people', 'reports', 'export'], true) && !in_array(true, $permissions, true)) {
            throw new Forbidden('Votre compte ne dispose pas d’un rôle RH dans Odoo.');
        }
        if ($page === 'people' && !$permissions['people']) {
            throw new Forbidden('Le groupe Employés d’Odoo requis pour cet annuaire est absent.');
        }

        if (in_array($page, ['hr', 'reports', 'export'], true)) {
            $kinds = [];
            if ($permissions['requests']) {
                $kinds += ['leaves' => 'Congés', 'allocations' => 'Allocations'];
            }
            if ($permissions['expenses']) {
                $kinds['expenses'] = 'Dépenses';
            }
            if (!$kinds) {
                redirect('people');
            }
            $kind = field($_GET, 'kind');
            if (!isset($kinds[$kind])) {
                if ($kind !== '') {
                    throw new Forbidden('Votre rôle ne permet pas de consulter ce type de demande.');
                }
                $kind = array_key_first($kinds);
            }
            $data['kinds'] = $kinds;
            $data['kind'] = $kind;
            if ($page === 'hr' && !isset($filter['status'])) {
                $filter['status'] = 'pending';
            }
            $domain = $hr->domain($kind, $filter, false);
            if ($page === 'export') {
                $table = reportRows($kind, $hr->exportRows($kind, $domain));
                if (field($_GET, 'format') === 'pdf') {
                    exportPdf($table);
                }
                exportExcel($table);
            }
            $data['departments'] = $hr->rpc->all('hr.department', [], ['name']);
            $data['employees'] = $hr->rpc->all('hr.employee.public', [['company_id', '=', $hr->company]], ['name']);
            if ($page === 'reports') {
                $rows = $hr->exportRows($kind, $domain);
                $data['summary'] = array_count_values(array_column($rows, 'state'));
                $data['total'] = count($rows);
                $data['rows'] = array_slice($rows, 0, 20);
            } else {
                listPage($hr, $kind, $domain, $filter, $data);
                foreach ($kinds as $key => $_) {
                    $pending = $hr->domain($key, ['status' => 'pending'], false);
                    $data['tabCounts'][$key] = $hr->rpc->count(Hr::MODELS[$key], $pending);
                }
            }
        }

        switch ($page) {
            case 'dashboard':
                $reads = $hr->dashboardReads($month) + calendarReads($hr, $month);
                $initial = $hr->rpc->readTogether($reads + $navigationReads, ['calEmployee']);
                if ($parallelPermissions) {
                    $permissions = Hr::permissionValues($initial);
                }
                $data += $hr->dashboard($month, $initial);
                calendarData($hr, $month, $data, $initial);
                break;
            case 'leaves':
            case 'expenses':
            case 'allocations':
                $domain = $hr->domain($page, $filter, true);
                $first = max(1, (int) field($filter, 'n', '1')) === 1;
                $reads = $first ? $hr->firstPageReads($page, $domain, field($filter, 'sort')) :
                    ['total' => [Hr::MODELS[$page], 'search_count', [$domain], []]];
                if ($page === 'leaves') {
                    $reads += calendarReads($hr, $month);
                } elseif ($page === 'expenses') {
                    $reads['expenseCategories'] = $hr->categoryRead();
                }
                $initial = $hr->rpc->readTogether($reads + $navigationReads, ['calEmployee']);
                if ($parallelPermissions) {
                    $permissions = Hr::permissionValues($initial);
                }
                listPage($hr, $page, $domain, $filter, $data, $initial);
                if ($page === 'leaves') {
                    calendarData($hr, $month, $data, $initial);
                }
                if (in_array($page, ['leaves', 'allocations'], true) && field($_GET, 'new') === '1') {
                    $data['types'] = $hr->leaveTypes($page === 'allocations');
                }
                if ($page === 'expenses') {
                    $data['categories'] = $initial['expenseCategories'];
                    if (count($data['categories']) === 250) {
                        $lastCategory = end($data['categories']);
                        array_push($data['categories'], ...$hr->rpc->all('product.product',
                            [['can_be_expensed', '=', true], ['id', '>', (int) $lastCategory['id']]],
                            ['name', 'display_name', 'standard_price']));
                    }
                }
                break;
            case 'profile':
                $reads = $navigationReads;
                if ($hr->employee) {
                    $reads['profile'] = $hr->profileRead();
                }
                $initial = $hr->rpc->readTogether($reads);
                if ($parallelPermissions) {
                    $permissions = Hr::permissionValues($initial);
                }
                $data['profile'] = $initial['profile'][0] ?? [];
                break;
            case 'search':
                $data['query'] = trim(field($_GET, 'q'));
                if ($data['query'] !== '') {
                    foreach (array_keys(Hr::MODELS) as $kind) {
                        $matches = $hr->records($kind, $hr->domain($kind, ['q' => $data['query']], true), '', 12);
                        $data['matches'][$kind] = $matches;
                    }
                }
                break;
            case 'expense':
                $id = idInput(field($_GET, 'id'));
                $data += $hr->expenseDetails($id);
                break;
            case 'attachment':
                $files = $hr->attachments(idInput(field($_GET, 'expense')), idInput(field($_GET, 'id')));
                $file = $files[0] ?? null;
                if (!$file || !is_string($file['datas']) || ($bytes = base64_decode($file['datas'], true)) === false) {
                    throw new Missing('Ce justificatif est introuvable.');
                }
                download($bytes, (string) $file['name'], 'application/octet-stream');
            case 'notices':
                $data['notices'] = noticesSeen($hr, $hr->notices());
                $unread = count(array_filter($data['notices'], static fn($notice) => $notice['unread']));
                break;
            case 'people':
                $domain = [['company_id', '=', $hr->company]];
                if ($name = mb_substr(trim(field($_GET, 'q')), 0, 100)) {
                    $domain[] = ['name', 'ilike', $name];
                }
                $data['people'] = $hr->rpc->all('hr.employee.public', $domain,
                    ['name', 'job_title', 'department_id', 'work_email']);
                break;
            case 'preview':
                throw new Missing('Ouvrez le formulaire pour calculer la durée.');
        }
    }
} catch (OdooError | InputError | Forbidden | Missing $exception) {
    $error = $exception->getMessage();
    if ($exception instanceof OdooError) {
        if ($exception->kind === 'network') {
            $connection = 'offline';
        }
        if (in_array($exception->kind, ['network', 'version', 'config', 'rate_limit'], true)) {
            http_response_code(503);
        } elseif ($exception->kind === 'auth') {
            http_response_code(401);
            if ($auth) {
                $_SESSION = [];
                session_regenerate_id(true);
                $view = 'login';
            }
        } elseif ($exception->kind === 'access') {
            http_response_code(403);
        } elseif ($exception->kind === 'missing') {
            http_response_code(404);
        } else {
            http_response_code(422);
        }
    } elseif (http_response_code() < 400) {
        http_response_code(match (true) {
            $exception instanceof Forbidden => 403,
            $exception instanceof Missing => 404,
            default => 422,
        });
    }
} catch (Throwable $exception) {
    error_log('Nexora HR: ' . $exception::class . ' dans ' . basename($exception->getFile()) . ':' . $exception->getLine());
    http_response_code(500);
    $error = 'Le portail a rencontré une erreur. Vérifiez sa configuration puis réessayez.';
}

if ($wantsJson) {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['error' => $error ?: 'Cette action est indisponible.'], JSON_THROW_ON_ERROR);
    exit;
}

if (!$auth && $page !== 'missing') {
    $view = 'login';
}
if ($method === 'POST' && $error && $auth && in_array($page, ['leaves', 'expenses', 'allocations'], true) && $hr) {
    try {
        if ($page === 'expenses') {
            $data['categories'] = $hr->categories();
        } else {
            $data['types'] = $hr->leaveTypes($page === 'allocations');
        }
        $_GET['new'] = '1';
    } catch (OdooError | Forbidden) {
        // The original error remains visible even if the form catalog is unavailable.
    }
}
render($view, $hr, $permissions, $data, $filter, $month, $connection, $version, $unread, $error, $flash);

function listPage(Hr $hr, string $kind, array $domain, array $filter, array &$data, ?array $initial = null): void
{
    $requested = max(1, (int) field($filter, 'n', '1'));
    $sort = field($filter, 'sort');
    if ($initial !== null) {
        $data['total'] = (int) $initial['total'];
        if ($requested === 1) {
            $data['rows'] = $hr->withLeaveTypeAlias($initial['rows']);
        }
    } elseif ($requested === 1) {
        [$data['total'], $data['rows']] = $hr->firstPage($kind, $domain, $sort);
    } else {
        $data['total'] = $hr->rpc->count(Hr::MODELS[$kind], $domain);
    }
    $data['pages'] = max(1, (int) ceil($data['total'] / 25));
    $data['current'] = min($data['pages'], $requested);
    if ($requested > 1) {
        $data['rows'] = $hr->records($kind, $domain, $sort, 25, ($data['current'] - 1) * 25);
    }
}

function calendarDomain(Hr $hr, DateTimeImmutable $month): array
{
    return [...$hr->personalDomain(), ['state', '=', 'validate'],
        ['request_date_from', '<', $month->modify('+1 month')->format('Y-m-d')],
        ['request_date_to', '>=', $month->format('Y-m-d')],
    ];
}

function calendarReads(Hr $hr, DateTimeImmutable $month): array
{
    return [
        'calBalance' => $hr->balanceRead(new DateTimeImmutable('today')),
        'calLeaves' => ['hr.leave', 'search_read', [calendarDomain($hr, $month)], [
            'fields' => $hr->leaveFields(['request_date_from', 'request_date_to', 'holiday_status_id']),
            'order' => 'id asc', 'limit' => 250,
        ]],
        'calEmployee' => $hr->calendarRead(),
    ];
}

function calendarData(Hr $hr, DateTimeImmutable $month, array &$data, array $initial): void
{
    $data['balances'] = $initial['calBalance'];
    $rows = $initial['calLeaves'];
    $employees = $initial['calEmployee'];
    $domain = calendarDomain($hr, $month);
    $fields = $hr->leaveFields(['request_date_from', 'request_date_to', 'holiday_status_id']);
    if ($employees === null) {
        $data['holidaysUnavailable'] = true;
    }
    if (count($rows) === 250) {
        $last = end($rows);
        array_push($rows, ...$hr->rpc->all('hr.leave', [...$domain, ['id', '>', (int) $last['id']]], $fields));
    }
    $data['calendar'] = $hr->withLeaveTypeAlias($rows);
    try {
        if ($employees !== null) {
            $data['holidays'] = $hr->holidays($month, $employees);
        }
    } catch (OdooError $error) {
        if (!in_array($error->kind, ['access', 'rpc'], true)) {
            throw $error;
        }
        $data['holidaysUnavailable'] = true;
    }
}
