<?php
declare(strict_types=1);

namespace Portal;

use DateTimeImmutable;

const PAGE_INFO = [
    'dashboard' => ['Tableau de bord', 'house', ''],
    'profile' => ['Mes informations', 'user-round', 'Consultez les informations de votre profil Odoo.'],
    'leaves' => ['Mes congés', 'calendar-days', 'Consultez votre solde, planifiez vos absences et suivez vos demandes.'],
    'expenses' => ['Mes dépenses', 'receipt-text', 'Déclarez vos frais professionnels et suivez leur traitement.'],
    'expense' => ['Détail de la dépense', 'receipt-text', 'Consultez la note de frais et ses justificatifs.'],
    'allocations' => ['Mes allocations', 'layers', 'Consultez les jours attribués et demandez une allocation supplémentaire.'],
    'notices' => ['Notifications', 'bell', 'Retrouvez les décisions et les mises à jour de vos demandes dans Odoo.'],
    'hr' => ['Espace RH — Validations', 'users-round', 'Traitez les demandes des collaborateurs selon vos droits Odoo.'],
    'people' => ['Collaborateurs', 'users-round', 'Retrouvez les collaborateurs de votre société.'],
    'reports' => ['Rapports RH', 'chart-no-axes-column-increasing', 'Analysez et exportez les demandes visibles par votre compte.'],
    'search' => ['Recherche', 'search', 'Recherchez dans vos congés, vos dépenses et vos allocations.'],
    'settings' => ['Paramètres', 'settings', 'Choisissez le thème du portail sur cet appareil.'],
    'help' => ['Aide et support', 'circle-help', 'Consultez les informations de connexion et d’assistance.'],
];

function icon(string $name, string $class = ''): string
{
    return '<svg class="icon ' . h($class) . '" width="20" height="20" aria-hidden="true"><use href="assets/icons.svg#' . h($name) . '"/></svg>';
}

function brand(): string
{
    return '<span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 38 38" fill="none"><path d="M6 26 15 12l9 13 8-13" stroke="currentColor" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/><path d="m6 26 5-8" stroke="#a888f4" stroke-width="7" stroke-linecap="round"/></svg></span><span><strong>Nexora <span>HR</span></strong><small>Portail Employé · Odoo</small></span>';
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf()) . '">';
}

function actionLink(string $page, string $label, string $glyph, array $query = [], string $class = 'button primary'): string
{
    return '<a class="' . h($class) . '" href="' . h(url($page, $query)) . '">' . icon($glyph) . h($label) . '</a>';
}

function status(string $state): string
{
    $glyph = match (stateTone($state)) {
        'green' => 'check', 'amber' => 'clock-3', 'red' => 'x',
        default => 'circle',
    };
    return '<span class="status ' . stateTone($state) . '">' . icon($glyph) . h(stateLabel($state)) . '</span>';
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    return mb_strtoupper(implode('', array_map(static fn($part) => mb_substr($part, 0, 1), array_slice($parts, 0, 2))));
}

function render(string $page, ?Hr $hr, array $permissions, array $data, array $filter, DateTimeImmutable $month, string $connection, ?string $version, ?int $unread, ?string $error, ?string $flash): void
{
    $name = (string) ($hr?->identity['name'] ?? '');
    $role = in_array(true, $permissions, true) ? 'Responsable RH' : 'Employé';
    [$title, $glyph, $subtitle] = PAGE_INFO[$page] ?? ['Page indisponible', 'circle-help', ''];
    $displayConnection = match ($connection) {
        'online' => 'Odoo connecté', 'offline' => 'Odoo inaccessible', default => 'Odoo non vérifié',
    };
    ?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title><?= h($page === 'login' ? 'Connexion' : $title) ?> · Nexora HR</title>
    <script src="assets/theme.js"></script>
    <link rel="stylesheet" href="assets/app.css">
    <link rel="stylesheet" href="assets/sakura.css?v=5">
    <script defer src="assets/app.js?v=6"></script>
</head>
<body class="sakura <?= $page === 'login' ? 'login-page' : '' ?>" data-page="<?= h($page) ?>">
<?php if ($page === 'login'): ?>
    <main class="login-shell">
        <section class="login-aside">
            <div class="brand"><?= brand() ?></div>
            <div class="login-copy">
                <div class="login-icon"><?= icon('layout-dashboard') ?></div>
                <span class="sakura-kicker">SAKURA EDITION</span><h1>Le travail,<br>en toute sérénité.</h1>
                <p>Gérez vos congés, vos allocations et vos notes de frais depuis votre compte Odoo.</p>
            </div>
            <small>ENSA El Jadida</small>
        </section>
        <section class="login-main">
            <div class="login-tools">
                <button type="button" class="icon-button" data-theme-toggle aria-label="Changer le thème"><?= icon('sun-moon') ?></button>
            </div>
            <form method="post" action="<?= h(url('login')) ?>" class="login-form" data-busy>
                <div class="brand"><?= brand() ?></div><span class="sakura-kicker">SAKURA EDITION</span><h2>Bienvenue chez Nexora HR</h2>
                <p>Connectez-vous à votre espace employé avec vos identifiants Odoo.</p>
                <?php alerts($error, $flash); ?>
                <?php if (isset($data['configured']) && !$data['configured']): ?><p class="alert info">Renseignez la base Odoo dans la configuration du portail.</p><?php endif; ?>
                <?= csrfField() ?><input type="hidden" name="action" value="login">
                <label>Identifiant Odoo<input name="login" autocomplete="username" required maxlength="200" value="<?= h(field($_POST, 'login')) ?>"></label>
                <label>Mot de passe ou clé API<input type="password" name="credential" autocomplete="current-password" required maxlength="512"></label>
                <button class="button primary login-button" type="submit"><?= icon('log-in') ?>Se connecter</button>
            </form>
        </section>
    </main>
<?php else: ?>
    <template id="route-placeholder">
        <header class="page-heading"><div class="sakura-heading-copy"><h1></h1><p role="status"></p></div></header>
        <div class="route-placeholder" aria-hidden="true">
            <div class="panel route-skeleton"></div>
            <div class="panel route-skeleton"></div>
            <div class="panel route-skeleton"></div>
        </div>
    </template>
    <a class="skip" href="#content">Aller au contenu</a>
    <div class="app-shell">
        <header class="topbar sakura-header">
            <a class="brand" href="<?= h(url('dashboard')) ?>" aria-label="Nexora HR, accueil"><?= brand() ?></a>
            <nav class="sakura-nav" aria-label="Navigation principale">
                <?php if ($hr?->employee || !$hr): ?>
                    <?php foreach (['dashboard' => 'Accueil', 'leaves' => 'Congés', 'expenses' => 'Dépenses', 'allocations' => 'Allocations'] as $item => $label) {
                        navItem($item, $item === 'expenses' && $page === 'expense' ? 'expenses' : $page, null, $label);
                    } ?>
                <?php endif; ?>
                <?php if ($permissions['requests'] || $permissions['expenses']): ?><?php navItem('hr', $page, null, 'Espace RH'); ?><?php endif; ?>
            </nav>
            <div class="topbar-right">
                <span class="connection <?= h($connection) ?>"><i></i><?= h($displayConnection) ?></span>
                <?php if ($hr?->employee): ?><a href="<?= h(url('notices')) ?>" class="icon-button notification-link" aria-label="Notifications"><?= icon('bell') ?><span class="notice-dot" data-notice-dot <?= $unread ? '' : 'hidden' ?>></span></a><?php endif; ?>
                <details class="account">
                    <summary aria-label="Menu de compte"><span class="avatar"><?= h($name === '' ? 'NH' : initials($name)) ?></span><span class="account-text"><strong><?= h($name ?: 'Mon compte') ?></strong><small><?= h($role) ?></small></span><?= icon('chevron-down') ?></summary>
                    <div class="account-menu">
                        <?php if ($hr?->employee): ?>
                            <form class="sakura-search" action="index.php" method="get"><input type="hidden" name="page" value="search">
                                <label for="global-search">Rechercher dans Nexora HR</label>
                                <input type="search" id="global-search" name="q" placeholder="Rechercher…" maxlength="100" required value="<?= $page === 'search' ? h(field($filter, 'q')) : '' ?>">
                                <button type="submit" class="button outline"><?= icon('search') ?>Rechercher</button>
                            </form>
                            <a href="<?= h(url('profile')) ?>"><?= icon('user-round') ?>Mes informations</a>
                            <a href="<?= h(url('notices')) ?>"><?= icon('bell') ?>Notifications</a>
                        <?php endif; ?>
                        <?php if ($permissions['people']): ?><a href="<?= h(url('people')) ?>"><?= icon('users-round') ?>Collaborateurs</a><?php endif; ?>
                        <?php if ($permissions['requests'] || $permissions['expenses']): ?><a href="<?= h(url('reports')) ?>"><?= icon('file-text') ?>Rapports RH</a><?php endif; ?>
                        <a href="<?= h(url('settings')) ?>"><?= icon('settings') ?>Paramètres</a>
                        <a href="<?= h(url('help')) ?>"><?= icon('circle-help') ?>Aide et support</a>
                        <form method="post" action="<?= h(url('login')) ?>"><?= csrfField() ?><button type="submit" name="action" value="logout"><?= icon('log-out') ?>Se déconnecter</button></form>
                    </div>
                </details>
            </div>
        </header>
        <div class="workspace">
            <main id="content" class="main" <?= $hr?->employee && $connection === 'online' ? 'data-notice-url="' . h(url('notice-count')) . '"' : '' ?>>
                <header class="page-heading">
                    <?php if ($page === 'dashboard'): ?>
                    <div><span class="sakura-kicker"><?= h(dateLabel(date('Y-m-d'))) ?></span><h1>Votre espace<?= $name !== '' ? ', ' . h(mb_convert_case(explode(' ', trim($name))[0], MB_CASE_TITLE, 'UTF-8')) : '' ?>.</h1><p>Gérez vos congés, dépenses et allocations, au même endroit.</p></div>
                    <form class="month-select" method="get" action="index.php">
                        <input type="hidden" name="page" value="dashboard">
                        <label class="sr-only" for="dashboard-month">Mois du tableau de bord</label>
                        <?= icon('calendar-days') ?><select id="dashboard-month" name="month">
                            <?php for ($offset = -12; $offset <= 12; $offset++): $option = $month->modify(sprintf('%+d months', $offset)); ?>
                                <option value="<?= h($option->format('Y-m')) ?>" <?= $offset === 0 ? 'selected' : '' ?>><?= h(monthLabel($option)) ?></option>
                            <?php endfor; ?>
                        </select>
                        <button type="submit" class="icon-button" aria-label="Afficher le mois"><?= icon('arrow-right') ?></button>
                    </form>
                    <?php else: ?>
                    <div class="sakura-heading-copy"><span class="sakura-kicker"><?= h(dateLabel(date('Y-m-d'))) ?></span><h1><?= h($title) ?></h1><?php if ($subtitle): ?><p><?= h($subtitle) ?></p><?php endif; ?></div>
                    <?php if (in_array($page, ['leaves', 'expenses', 'allocations'], true)): ?>
                        <?= actionLink($page, ['leaves' => 'Nouvelle demande de congé', 'expenses' => 'Nouvelle dépense', 'allocations' => 'Demander des jours'][$page], 'plus', ['new' => 1] + ($page === 'leaves' ? ['month' => $month->format('Y-m')] : []), 'button primary sakura-heading-action') ?>
                    <?php endif; ?>
                    <?php endif; ?>
                </header>
                <?php alerts($error, $flash); ?>
                <?php
                if (!$error || $data) {
                    match ($page) {
                        'dashboard' => dashboardView($data, $month),
                        'leaves', 'expenses', 'allocations' => personalView($page, $data, $filter, $month),
                        'expense' => expenseView($data),
                        'hr', 'reports' => hrView($page, $data, $filter),
                        'people' => peopleView($data, $filter),
                        'search' => searchView($data),
                        'notices' => noticesView($data),
                        'profile' => profileView($data, $hr),
                        'settings' => settingsView(),
                        'help' => helpView($displayConnection, $version),
                        default => emptyState('circle-help', 'Cette page est indisponible.'),
                    };
                }
                ?>
            </main>
        </div>
    </div>
<?php endif; ?>
</body>
</html>
    <?php
}

function navItem(string $item, string $current, ?int $unread = null, ?string $label = null): void
{
    [$title, $glyph] = PAGE_INFO[$item];
    printf('<a class="nav-link%s" %s href="%s" title="%s">%s<span class="nav-label">%s</span>%s</a>',
        $item === $current ? ' active' : '', $item === $current ? 'aria-current="page"' : '',
        h(url($item)), h($label ?? $title), icon($glyph), h($label ?? $title),
        $item === 'notices' ? '<span class="nav-count" data-notice-count ' . ($unread ? '' : 'hidden') . '>' . h($unread ?? 0) . '</span>' : '');
}

function alerts(?string $error, ?string $flash): void
{
    if ($error) {
        echo '<div class="alert error" role="alert">' . icon('triangle-alert') . '<span>' . h($error) . '</span></div>';
    }
    if ($flash) {
        echo '<div class="alert success" role="status">' . icon('circle-check') . '<span>' . h($flash) . '</span></div>';
    }
}

function emptyState(string $glyph, string $message): void
{
    echo '<div class="empty">' . icon($glyph) . '<p>' . h($message) . '</p></div>';
}

function balanceUnit(array $metrics): string
{
    return ($metrics['unit_of_measure'] ?? $metrics['request_unit'] ?? 'day') === 'hour' ? 'h' : 'j';
}

function balanceTotals(array $balances): array
{
    $remaining = $used = 0.0;
    $available = false;
    foreach ($balances as $balance) {
        $metrics = $balance[1] ?? [];
        if (balanceUnit($metrics) === 'h') {
            continue;
        }
        $remaining += (float) ($metrics['remaining_leaves'] ?? 0);
        $used += (float) ($metrics['leaves_taken'] ?? 0);
        $available = true;
    }
    return [$available ? $remaining : null, $available ? $used : null];
}

function stat(string $glyph, string $tone, string $label, string $number, string $note): void
{
    ?><article class="stat <?= h($tone) ?>"><span class="stat-icon"><?= icon($glyph) ?></span><div><h2><?= h($label) ?></h2><strong><?= h($number) ?></strong><small><?= h($note) ?></small></div></article><?php
}

function leaveBalanceView(array $balances, bool $dashboard = false): void
{
    [$remaining, $used] = balanceTotals($balances);
    $total = ($remaining ?? 0) + ($used ?? 0);
    $percent = $total > 0 ? (int) round(100 * max(0, min(1, $remaining / $total))) : null;
    ?>
    <section class="panel enso-panel <?= $dashboard ? 'enso-feature' : '' ?>">
        <div class="panel-heading"><h2><?= icon('calendar-days') ?>Solde de congés</h2></div>
        <div class="enso">
            <svg viewBox="0 0 160 160" aria-hidden="true" focusable="false">
                <g transform="rotate(-86 80 80)" fill="none">
                    <circle class="enso-track" cx="80" cy="80" r="64"/>
                    <?php if ($percent > 0): ?>
                        <circle class="enso-stroke" cx="80" cy="80" r="64" pathLength="100" stroke-dasharray="<?= $percent ?> 100"/>
                        <circle class="enso-ink" cx="80" cy="80" r="67" pathLength="100" stroke-dasharray="<?= $percent ?> 100"/>
                        <circle class="enso-grain" cx="80" cy="80" r="61" pathLength="100" stroke-dasharray="<?= $percent ?> 100"/>
                    <?php endif; ?>
                </g>
            </svg>
            <div class="enso-value">
                <strong><?= $remaining === null ? '—' : h(decimal($remaining)) ?></strong>
                <span><?= $remaining === null ? 'Solde indisponible' : 'Jours disponibles' ?></span>
            </div>
        </div>
        <?php if ($remaining !== null): ?><div class="enso-caption">
            <?php if ($percent !== null): ?><strong><?= $percent ?> % restants</strong><?php endif; ?>
            <span><?= h(decimal($used)) ?> j pris</span>
        </div><?php endif; ?>
        <?php if ($dashboard): ?><div class="enso-action"><?= actionLink('leaves', 'Demander un congé', 'calendar-plus', ['new' => 1], 'button outline') ?></div><?php endif; ?>
    </section>
    <?php
}

function upcomingLeavesView(array $data, DateTimeImmutable $month): void
{
    $today = date('Y-m-d');
    $upcoming = array_values(array_filter($data['calendar'] ?? [], static fn(array $row): bool => $row['request_date_from'] >= $today));
    usort($upcoming, static fn(array $a, array $b): int => strcmp($a['request_date_from'], $b['request_date_from']));
    ?>
    <section class="panel sakura-upcoming">
        <div class="panel-heading"><h2><?= icon('calendar-check') ?>Mes prochaines échéances</h2></div>
        <?php if (isset($data['pending'])): ?><p class="sakura-pending"><strong><?= h($data['pending']) ?></strong> Demandes en cours</p><?php endif; ?>
        <h3>Congés à venir <small>· <?= h(monthLabel($month)) ?></small></h3>
        <?php if (!$upcoming): ?><p class="muted sakura-no-upcoming">Aucun congé validé à venir dans ce mois.</p><?php else: ?>
            <ul class="timeline"><?php foreach (array_slice($upcoming, 0, 3) as $row): ?>
                <li><span class="timeline-dot green"></span><div><strong><?= h(recordName($row['holiday_status_id'])) ?></strong><small><?= h(rangeLabel($row)) ?></small></div></li>
            <?php endforeach; ?></ul>
        <?php endif; ?>
    </section>
    <?php
}

function expenseOverviewView(array $data, DateTimeImmutable $month): void
{
    $weeks = $data['expenseWeeks'] ?? null;
    $labels = ['1–7', '8–14', '15–21', '22–' . $month->format('t')];
    $scale = max(1, ...($weeks ?? [0]));
    ?>
    <section class="panel sakura-expenses">
        <div class="panel-heading"><h2><?= icon('credit-card') ?>Aperçu de mes dépenses</h2></div>
        <div class="sakura-summary"><strong><?= isset($data['spent']) ? h(money($data['spent'])) : '—' ?></strong><span><?= h(monthLabel($month)) ?></span></div>
        <?php if ($weeks !== null): ?>
            <ul class="sakura-bars" aria-label="Montants en MAD par semaine du mois">
                <?php foreach ($weeks as $i => $amount): ?>
                    <li><span class="bar-value"><?= h(money($amount)) ?></span><span class="bar-track" aria-hidden="true"><i data-level="<?= (int) round(10 * max(0, $amount) / $scale) ?>"></i></span><small><?= h($labels[$i]) ?></small></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?><p class="muted sakura-summary">Montants en MAD indisponibles.</p><?php endif; ?>
        <div class="sakura-summary-footer">
            <span><strong><?= isset($data['reimbursed']) ? h(money($data['reimbursed'])) : '—' ?></strong><small> Remboursements confirmés</small></span>
            <?= actionLink('expenses', 'Ajouter une dépense', 'file-plus', ['new' => 1]) ?>
        </div>
    </section>
    <?php
}

function dashboardView(array $data, DateTimeImmutable $month): void
{
    $activity = $data['activity'] ?? [];
    ?>
    <div class="dashboard-grid">
        <?php leaveBalanceView($data['balances'] ?? [], true); ?>
        <?php expenseOverviewView($data, $month); ?>
        <?php upcomingLeavesView($data, $month); ?>
        <?php calendarView('dashboard', $month, $data); ?>
        <div class="dashboard-right">
            <section class="panel">
                <div class="panel-heading"><h2><?= icon('file-text') ?>Mes demandes récentes</h2></div>
                <?php if (!$activity): ?><?php emptyState('file-text', 'Vos demandes apparaîtront ici.'); ?>
                <?php else: ?>
                <div class="table-scroll"><table><thead><tr><th>Demande</th><th>Date</th><th>Statut</th></tr></thead><tbody>
                <?php foreach (array_slice($activity, 0, 4) as $row): ?>
                    <tr><td><a class="table-link" href="<?= h(recordUrl($row)) ?>"><?= h(recordTitle($row['kind'], $row)) ?></a></td><td><?= h(rangeLabel($row)) ?></td><td><?= status($row['state']) ?></td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
                <?php endif; ?>
            </section>
            <section class="panel">
                <div class="panel-heading"><h2><?= icon('activity') ?>Activité récente</h2><a class="text-link" href="<?= h(url('notices')) ?>">Notifications <?= icon('arrow-right') ?></a></div>
                <?php if (!$activity): ?><?php emptyState('activity', 'Aucune activité récente.'); ?>
                <?php else: ?><ul class="timeline"><?php foreach (array_slice($activity, 0, 4) as $row): ?>
                    <li><span class="timeline-dot <?= h(stateTone($row['state'])) ?>"></span><div><a class="table-link" href="<?= h(recordUrl($row)) ?>"><?= h(recordTitle($row['kind'], $row)) ?></a><small><?= h(stateLabel($row['state'])) ?> · <?= h(dateLabel($row['write_date'])) ?></small></div></li>
                <?php endforeach; ?></ul><?php endif; ?>
            </section>
        </div>
    </div>
    <?php
}

function calendarView(string $page, DateTimeImmutable $month, array $data): void
{
    $query = array_intersect_key($_GET, array_flip(['new', 'q', 'status', 'from', 'to', 'sort']));
    $today = date('Y-m-d');
    ?>
    <section class="panel calendar">
        <div class="panel-heading"><h2><?= icon('calendar-days') ?>Calendrier des congés</h2><?php if ($page === 'dashboard'): ?><a class="text-link" href="<?= h(url('leaves', ['month' => $month->format('Y-m')])) ?>">Voir mes congés <?= icon('arrow-right') ?></a><?php endif; ?></div>
        <div class="calendar-controls">
            <a class="icon-button" aria-label="Mois précédent" href="<?= h(url($page, ['month' => $month->modify('-1 month')->format('Y-m')] + $query)) ?>"><?= icon('chevron-left') ?></a>
            <strong><?= h(monthLabel($month)) ?></strong>
            <a class="icon-button" aria-label="Mois suivant" href="<?= h(url($page, ['month' => $month->modify('+1 month')->format('Y-m')] + $query)) ?>"><?= icon('chevron-right') ?></a>
        </div>
        <div class="calendar-grid" aria-label="<?= h(monthLabel($month)) ?>">
            <?php foreach (['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'] as $day): ?><span class="calendar-weekday"><?= $day ?></span><?php endforeach; ?>
            <?php for ($i = 1; $i < (int) $month->format('N'); $i++): ?><span></span><?php endfor; ?>
            <?php for ($i = 1; $i <= (int) $month->format('t'); $i++):
                $day = $month->setDate((int) $month->format('Y'), (int) $month->format('n'), $i);
                $iso = $day->format('Y-m-d');
                $detail = [];
                $classes = [(int) $day->format('N') > 5 ? 'weekend' : '', $today === $iso ? 'today' : ''];
                foreach ($data['calendar'] ?? [] as $leave) {
                    if ($iso >= $leave['request_date_from'] && $iso <= $leave['request_date_to']) {
                        $classes[] = 'on-leave';
                        $detail[] = recordName($leave['holiday_status_id']);
                    }
                }
                foreach ($data['holidays'] ?? [] as $holiday) {
                    if ($iso >= $holiday['date_from'] && $iso <= $holiday['date_to']) {
                        $classes[] = 'holiday';
                        $detail[] = $holiday['name'] ?: 'Jour férié';
                    }
                }
                ?>
                <?php if ($detail): ?><button type="button" class="calendar-day <?= h(implode(' ', $classes)) ?>" data-calendar-day="<?= h(dateLabel($iso) . ' · ' . implode(', ', $detail)) ?>" aria-label="<?= h(dateLabel($iso) . ', ' . implode(', ', $detail)) ?>"><?= $i ?></button>
                <?php else: ?><span class="calendar-day <?= h(implode(' ', $classes)) ?>" <?= $today === $iso ? 'aria-current="date"' : '' ?>><?= $i ?></span><?php endif; ?>
            <?php endfor; ?>
        </div>
        <div class="calendar-legend"><span><i class="on-leave"></i>Mes congés</span><span><i class="holiday"></i>Jour férié</span><span><i class="today"></i>Aujourd’hui</span></div>
        <?php if (!empty($data['holidaysUnavailable'])): ?><small class="muted">Les jours fériés ne sont pas accessibles avec ce compte Odoo.</small><?php endif; ?>
        <p class="calendar-detail" aria-live="polite"></p>
    </section>
    <?php
}

function recordUrl(array $row): string
{
    return $row['kind'] === 'expenses' ? url('expense', ['id' => $row['id']]) : url($row['kind']);
}

function recordTitle(string $kind, array $row): string
{
    return $kind === 'expenses' ? ((string) $row['name'] ?: 'Dépense') : recordName($row['holiday_status_id']);
}

function personalKpis(string $page, array $rows): void
{
    $pending = $approved = $refused = 0;
    $amount = $waiting = 0.0;
    $hasMad = false;
    foreach ($rows as $row) {
        $isPending = in_array($row['state'], Hr::pending($page), true);
        $pending += (int) $isPending;
        $approved += (int) ($row['state'] === 'validate');
        $refused += (int) ($row['state'] === 'refuse');
        if ($page !== 'expenses' || recordName($row['currency_id']) !== 'MAD') {
            continue;
        }
        $hasMad = true;
        if (!in_array($row['state'], ['draft', 'refused'], true)) {
            $amount += (float) $row['total_amount_currency'];
        }
        if ($isPending) {
            $waiting += (float) $row['total_amount_currency'];
        }
    }
    ?>
    <section class="stats sakura-kpis" aria-label="Indicateurs de la page affichée">
        <?php
        if ($page === 'allocations') {
            stat('layers', 'violet', 'Demandes affichées', (string) count($rows), 'Sur cette page');
            stat('clock-3', 'amber', 'En attente', (string) $pending, 'Sur cette page');
            stat('check', 'green', 'Validées', (string) $approved, 'Sur cette page');
            stat('x', 'violet', 'Refusées', (string) $refused, 'Sur cette page');
        } else {
            stat('credit-card', 'violet', 'Frais déclarés', $hasMad ? money($amount) : '—', 'En MAD sur cette page, hors brouillons et refus');
            stat('clock-3', 'amber', 'Montant en attente', $hasMad ? money($waiting) : '—', 'En MAD sur cette page');
            stat('receipt-text', 'violet', 'Notes affichées', (string) count($rows), 'Tous statuts de la page');
        }
        ?>
    </section>
    <?php
}

function personalView(string $page, array $data, array $filter, DateTimeImmutable $month): void
{
    $open = field($_GET, 'new') === '1';
    $new = ['leaves' => 'Nouvelle demande de congé', 'expenses' => 'Nouvelle dépense', 'allocations' => 'Demander des jours'][$page];
    if ($page === 'leaves'):
        ?>
        <?php if (!empty($data['balances'])): ?><div class="balances" aria-label="Soldes par type">
            <?php foreach ($data['balances'] as $balance): $metrics = $balance[1]; ?>
                <span><?= h($balance[0]) ?> <strong><?= h(decimal((float) ($metrics['remaining_leaves'] ?? 0)) . ' ' . balanceUnit($metrics)) ?></strong></span>
            <?php endforeach; ?>
        </div><?php endif; ?>
    <?php else: ?><?php personalKpis($page, $data['rows'] ?? []); ?>
    <?php endif; ?>
    <div class="form-layout <?= $open ? 'has-form' : '' ?>">
        <div class="<?= $page === 'leaves' ? 'leave-history' : '' ?>">
            <?php if ($page === 'leaves'): ?><div class="leave-composition"><?php leaveBalanceView($data['balances'] ?? []); calendarView($page, $month, $data); upcomingLeavesView($data, $month); ?></div><?php endif; ?>
            <section class="panel">
                <div class="panel-heading"><h2><?= h(['leaves' => 'Historique de mes demandes', 'expenses' => 'Mes notes de frais', 'allocations' => 'Historique des allocations'][$page]) ?></h2></div>
                <?php filterView($page, $page, $filter, $data); ?>
                <?php recordsTable($page, $data['rows'] ?? [], false, true, $page === 'leaves'); ?>
                <?php pagination($page, $filter, $data); ?>
            </section>
        </div>
        <?php if ($open): ?><?php requestForm($page, $new, $data, $month); ?><?php endif; ?>
    </div>
    <?php
}

function filterView(string $page, string $kind, array $filters, array $data): void
{
    $relevant = $kind === 'expenses' ? ['draft', 'submitted', 'approved', 'posted', 'in_payment', 'paid', 'refused'] : ['confirm', 'validate1', 'validate', 'refuse', 'cancel'];
    ?>
    <form class="filters" method="get" action="index.php">
        <input type="hidden" name="page" value="<?= h($page) ?>">
        <?php if (in_array($page, ['hr', 'reports'], true)): ?><input type="hidden" name="kind" value="<?= h($kind) ?>"><?php endif; ?>
        <?php if (field($filters, 'month')): ?><input type="hidden" name="month" value="<?= h(field($filters, 'month')) ?>"><?php endif; ?>
        <label>Recherche<input type="search" name="q" placeholder="Rechercher…" value="<?= h(field($filters, 'q')) ?>" maxlength="100"></label>
        <label>Statut<select name="status"><option value="">Tous les statuts</option><option value="pending" <?= field($filters, 'status') === 'pending' ? 'selected' : '' ?>>Demandes en attente</option>
            <?php foreach ($relevant as $state): ?><option value="<?= h($state) ?>" <?= field($filters, 'status') === $state ? 'selected' : '' ?>><?= h(stateLabel($state)) ?></option><?php endforeach; ?>
        </select></label>
        <?php if ($kind === 'expenses' && !empty($data['categories'])): ?><label>Catégorie<?php selectRows('category', $data['categories'], field($filters, 'category'), 'Toutes les catégories'); ?></label><?php endif; ?>
        <?php if (in_array($page, ['hr', 'reports'], true)): ?>
            <label>Département<?php selectRows('department', $data['departments'] ?? [], field($filters, 'department'), 'Tous les départements'); ?></label>
            <label>Collaborateur<?php selectRows('employee', $data['employees'] ?? [], field($filters, 'employee'), 'Tous les collaborateurs'); ?></label>
        <?php endif; ?>
        <label>Du<input type="date" name="from" value="<?= h(field($filters, 'from')) ?>"></label>
        <label>Au<input type="date" name="to" value="<?= h(field($filters, 'to')) ?>"></label>
        <?php if ($kind === 'expenses' && $page === 'expenses'): ?><label>Trier par<select name="sort">
            <?php foreach (['' => 'Les plus récentes', 'old' => 'Les plus anciennes', 'amount' => 'Montant décroissant'] as $key => $label): ?><option value="<?= h($key) ?>" <?= field($filters, 'sort') === $key ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?>
        </select></label><?php endif; ?>
        <button type="submit" class="button outline"><?= icon('list-filter') ?>Filtrer</button>
    </form>
    <?php
}

function selectRows(string $name, array $rows, string $selected, string $first, bool $required = false): void
{
    ?><select name="<?= h($name) ?>" <?= $required ? 'required' : '' ?>><option value=""><?= h($first) ?></option><?php
    foreach ($rows as $row): ?>
        <option value="<?= h($row['id']) ?>" <?= (string) $row['id'] === $selected ? 'selected' : '' ?>
            <?= isset($row['request_unit']) ? 'data-unit="' . h($row['request_unit']) . '"' : '' ?>
            <?= !empty($row['standard_price']) ? 'data-fixed="1"' : '' ?>
            <?= !empty($row['support_document']) ? 'data-proof="1"' : '' ?>>
            <?= h($row['name']) ?>
        </option>
    <?php endforeach; ?></select><?php
}

function pagination(string $page, array $filter, array $data): void
{
    if (($data['pages'] ?? 1) < 2) {
        return;
    }
    $current = $data['current'];
    unset($filter['page'], $filter['n'], $filter['new']);
    ?><nav class="pagination" aria-label="Pages">
        <?php if ($current > 1): ?><?= actionLink($page, 'Précédente', 'chevron-left', ['n' => $current - 1] + $filter, 'button outline') ?><?php endif; ?>
        <span><?= h($current) ?> / <?= h($data['pages']) ?></span>
        <?php if ($current < $data['pages']): ?><?= actionLink($page, 'Suivante', 'chevron-right', ['n' => $current + 1] + $filter, 'button outline') ?><?php endif; ?>
    </nav><?php
}

function recordsTable(string $kind, array $rows, bool $management, bool $actions = true, bool $personalLeaveActions = false): void
{
    if (!$rows) {
        emptyState('inbox', 'Aucune demande ne correspond à ces critères.');
        return;
    }
    ?>
    <div class="table-scroll"><table><thead><tr>
        <?php if ($management): ?><th>Collaborateur</th><?php endif; ?>
        <th><?= $kind === 'expenses' ? 'Date' : 'Période' ?></th><th>Demande</th>
        <th><?= $kind === 'expenses' ? 'Montant' : 'Durée' ?></th>
        <?php if (!$management): ?><th><?= $kind === 'expenses' ? 'Catégorie' : 'Motif' ?></th><?php endif; ?>
        <th>Statut</th><?php if ($actions && ($management || $kind === 'expenses' || $personalLeaveActions)): ?><th>Actions</th><?php endif; ?>
    </tr></thead><tbody>
    <?php foreach ($rows as $row): ?>
        <tr>
            <?php if ($management): ?><td><div class="person"><span class="avatar small"><?= h(initials(recordName($row['employee_id']))) ?></span><span><strong><?= h(recordName($row['employee_id'])) ?></strong><small><?= h(recordName($row['department_id'])) ?></small></span></div></td><?php endif; ?>
            <td><?= h(rangeLabel($row)) ?></td>
            <td><?= h(recordTitle($kind, $row)) ?></td>
            <td class="number"><?= h($kind === 'expenses' ? money((float) $row['total_amount_currency'], recordName($row['currency_id'])) : $row['duration_display']) ?></td>
            <?php if (!$management): ?><td><?= h($kind === 'expenses' ? recordName($row['product_id']) : (($row['notes'] ?? $row['name']) ?: '—')) ?></td><?php endif; ?>
            <td><?= status($row['state']) ?></td>
            <?php if ($actions && $management): ?><td>
                <?php if (in_array($row['state'], Hr::pending($kind), true)): ?><?php decisionForm($kind, (int) $row['id']); ?>
                <?php elseif ($row['state'] === 'validate' && (($kind === 'leaves' && ($row['can_back_to_approve'] ?? false) === true)
                    || ($kind === 'allocations' && Hr::unusedAllocation($row)))): ?>
                    <?php decisionForm($kind, (int) $row['id'], true); ?>
                <?php else: ?>-<?php endif; ?>
            </td><?php elseif ($actions && $personalLeaveActions && $kind === 'leaves'): ?><td>
                <?php if ($row['state'] === 'validate' && ($row['can_cancel'] ?? false) === true): ?>
                    <details class="decision"><summary class="button refuse"><?= icon('x') ?>Annuler</summary>
                        <form method="post" action="<?= h(url('leaves')) ?>" data-busy>
                            <?= csrfField() ?><input name="action" type="hidden" value="cancel-leave"><input name="id" type="hidden" value="<?= h($row['id']) ?>">
                            <label>Motif<input name="reason" maxlength="500" required></label>
                            <button class="button refuse" type="submit">Confirmer l'annulation</button>
                        </form>
                    </details>
                <?php else: ?>-<?php endif; ?>
            </td><?php elseif ($actions && $kind === 'expenses'): ?><td><a class="text-link" href="<?= h(url('expense', ['id' => $row['id']])) ?>">Détails <?= icon('arrow-right') ?></a></td><?php endif; ?>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php
}

function decisionForm(string $kind, int $id, bool $undo = false): void
{
    $fields = csrfField() . '<input name="action" type="hidden" value="decision"><input name="kind" type="hidden" value="' . h($kind) . '"><input name="id" type="hidden" value="' . h($id) . '">';
    if ($undo): ?>
        <details class="decision"><summary class="button refuse"><?= icon('x') ?><?= $kind === 'leaves' ? 'Renvoyer pour approbation' : 'Refuser' ?></summary>
            <form method="post" action="<?= h(url('hr', ['kind' => $kind])) ?>" data-busy><?= $fields ?>
                <button name="decision" value="<?= $kind === 'leaves' ? 'reopen' : 'undo' ?>" class="button refuse" type="submit"><?= $kind === 'leaves' ? 'Confirmer le retour en attente' : 'Confirmer le refus' ?></button>
            </form>
        </details>
        <?php return; endif; ?>
    <div class="decision">
        <form method="post" action="<?= h(url('hr', ['kind' => $kind])) ?>" data-busy><?= $fields ?><button name="decision" value="approve" class="button approve" type="submit"><?= icon('check') ?>Approuver</button></form>
        <?php if ($kind === 'expenses'): ?>
            <details><summary class="button refuse"><?= icon('x') ?>Refuser</summary>
                <form method="post" action="<?= h(url('hr', ['kind' => $kind])) ?>" data-busy><?= $fields ?>
                    <label>Motif du refus<input name="reason" maxlength="500" required></label>
                    <button name="decision" value="refuse" class="button refuse" type="submit">Confirmer le refus</button>
                </form>
            </details>
        <?php else: ?>
            <form method="post" action="<?= h(url('hr', ['kind' => $kind])) ?>" data-busy><?= $fields ?><button name="decision" value="refuse" class="button refuse" type="submit"><?= icon('x') ?>Refuser</button></form>
        <?php endif; ?>
    </div><?php
}

function requestForm(string $page, string $title, array $data, DateTimeImmutable $month): void
{
    $close = ['month' => $month->format('Y-m')];
    $action = ['leaves' => 'leave', 'expenses' => 'expense', 'allocations' => 'allocation'][$page];
    $form = $data[$page === 'expenses' ? 'categories' : 'types'] ?? [];
    ?>
    <aside class="panel request-panel">
        <div class="panel-heading"><h2><?= h($title) ?></h2><a href="<?= h(url($page, $close)) ?>" class="icon-button" aria-label="Fermer le formulaire"><?= icon('x') ?></a></div>
        <?php if (!$form): ?><?php emptyState('inbox', $page === 'expenses' ? 'Aucune catégorie de frais n’est disponible dans Odoo.' : 'Aucun type de congé n’est disponible pour cette demande.'); ?>
        <?php else: ?>
        <form class="request-form" method="post" enctype="multipart/form-data" action="<?= h(url($page, $close + ['new' => 1])) ?>" data-busy <?= match ($page) {'leaves' => 'data-leave-form', 'expenses' => 'data-expense-form', default => ''} ?>>
            <?= csrfField() ?><input type="hidden" name="action" value="<?= h($action) ?>">
            <?php if ($page === 'expenses'): ?>
                <label>Description<input name="name" maxlength="160" required value="<?= h(field($_POST, 'name')) ?>"></label>
                <label>Catégorie<?php selectRows('category', $form, field($_POST, 'category'), 'Sélectionner une catégorie', true); ?></label>
                <label>Date<input type="date" name="date" required value="<?= h(field($_POST, 'date', date('Y-m-d'))) ?>"></label>
                <label data-expense-amount>Montant en MAD<input name="amount" inputmode="decimal" value="<?= h(field($_POST, 'amount')) ?>"></label>
                <label data-expense-quantity>Quantité<input name="quantity" inputmode="decimal" value="<?= h(field($_POST, 'quantity', '1')) ?>"><small>Odoo calcule le montant selon le tarif de la catégorie.</small></label>
            <?php else: ?><label>Type de congé<?php selectRows('type', $form, field($_POST, 'type'), 'Sélectionner un type', true); ?></label><?php endif; ?>
            <?php if ($page === 'leaves'): ?>
                <div class="form-pair"><label>Du<input type="date" name="from" required value="<?= h(field($_POST, 'from')) ?>"></label><label>Au<input type="date" name="to" required value="<?= h(field($_POST, 'to')) ?>"></label></div>
                <div class="form-pair" data-period-fields>
                    <?php foreach (['from_period' => 'Début', 'to_period' => 'Fin'] as $fieldName => $label): ?>
                        <label><?= h($label) ?><select name="<?= h($fieldName) ?>"><option value="am" <?= field($_POST, $fieldName, $fieldName === 'from_period' ? 'am' : 'pm') === 'am' ? 'selected' : '' ?>>Matin</option><option value="pm" <?= field($_POST, $fieldName, $fieldName === 'from_period' ? 'am' : 'pm') === 'pm' ? 'selected' : '' ?>>Après-midi</option></select></label>
                    <?php endforeach; ?>
                </div>
                <div class="form-pair" data-hour-fields><label>Heure de début<input type="time" name="hour_from" value="<?= h(field($_POST, 'hour_from')) ?>"></label><label>Heure de fin<input type="time" name="hour_to" value="<?= h(field($_POST, 'hour_to')) ?>"></label></div>
                <div class="duration" data-duration role="status"><?= icon('clock-3') ?><span>La durée est calculée par Odoo.</span></div>
                <label data-proof-field>Justificatif<input type="file" name="receipt" accept=".pdf,.jpg,.jpeg,.png,.webp"></label>
            <?php elseif ($page === 'allocations'): ?>
                <label>Nombre de jours<input name="days" inputmode="decimal" required value="<?= h(field($_POST, 'days')) ?>"></label>
            <?php endif; ?>
            <label>Motif<textarea name="reason" rows="3" required maxlength="<?= $page === 'expenses' ? 1000 : 500 ?>"><?= h(field($_POST, 'reason')) ?></textarea></label>
            <?php if ($page === 'expenses'): ?><label>Justificatif<input type="file" name="receipt" required accept=".pdf,.jpg,.jpeg,.png,.webp"><small>PDF, JPG, PNG ou WebP · 5 Mo maximum</small></label><?php endif; ?>
            <footer class="form-footer"><?= actionLink($page, 'Annuler', 'x', $close, 'button outline') ?><button class="button primary" type="submit"><?= icon($page === 'expenses' ? 'save' : 'send') ?><?= $page === 'expenses' ? 'Enregistrer' : 'Envoyer la demande' ?></button></footer>
        </form>
        <?php endif; ?>
    </aside>
    <?php
}

function expenseView(array $data): void
{
    if (!$row = $data['expense'] ?? null) {
        return;
    }
    ?>
    <section class="panel detail-panel">
        <div class="panel-heading"><h2><?= h($row['name']) ?></h2><?= status($row['state']) ?></div>
        <dl class="details-grid">
            <div><dt>Catégorie</dt><dd><?= h(recordName($row['product_id'])) ?></dd></div>
            <div><dt>Date</dt><dd><?= h(dateLabel($row['date'])) ?></dd></div>
            <div><dt>Montant</dt><dd><?= h(money((float) $row['total_amount_currency'], recordName($row['currency_id']))) ?></dd></div>
            <div><dt>Motif</dt><dd><?= h($row['description'] ?: '—') ?></dd></div>
        </dl>
        <div class="panel-heading"><h2><?= icon('paperclip') ?>Justificatifs</h2></div>
        <?php if (!$data['files']): ?><?php emptyState('paperclip', 'Aucun justificatif disponible.'); ?>
        <?php else: ?><ul class="attachment-list"><?php foreach ($data['files'] as $file): ?>
            <li><?= actionLink('attachment', (string) $file['name'], 'download', ['expense' => $row['id'], 'id' => $file['id']], 'button outline') ?><small><?= h(decimal($file['file_size'] / 1024)) ?> Ko</small></li>
        <?php endforeach; ?></ul><?php endif; ?>
        <footer class="form-footer"><?= actionLink('expenses', 'Mes dépenses', 'arrow-left', [], 'button outline') ?>
        <?php if ($row['state'] === 'draft'): ?><form method="post" action="<?= h(url('expense', ['id' => $row['id']])) ?>" data-busy><?= csrfField() ?><input type="hidden" name="id" value="<?= h($row['id']) ?>"><button class="button primary" type="submit" name="action" value="submit-expense"><?= icon('send') ?>Envoyer pour validation</button></form><?php endif; ?>
        </footer>
    </section>
    <?php
}

function hrView(string $page, array $data, array $filter): void
{
    if (!isset($data['kind'])) {
        return;
    }
    $kind = $data['kind'];
    $report = $page === 'reports';
    if (!$report) {
        echo '<section class="stats hr-stats" aria-label="Demandes en attente par type">';
        $icons = ['leaves' => 'calendar-days', 'allocations' => 'layers', 'expenses' => 'receipt-text'];
        if (!empty($data['tabCounts'])) { stat('layers', 'violet', 'Total en attente', (string) array_sum($data['tabCounts']), 'Dans votre périmètre RH'); }
        foreach ($data['tabCounts'] ?? [] as $key => $count) {
            stat($icons[$key], 'violet', $data['kinds'][$key], (string) $count, 'En attente dans votre périmètre');
        }
        echo '</section>';
    }
    ?><section class="panel">
        <nav class="tabs" aria-label="Types de demandes">
            <?php foreach ($data['kinds'] as $key => $label): ?><a href="<?= h(url($page, ['kind' => $key] + ($report ? [] : ['status' => 'pending']))) ?>" <?= $kind === $key ? 'aria-current="page"' : '' ?>><?= h($label) ?><?= isset($data['tabCounts'][$key]) ? ' (' . h($data['tabCounts'][$key]) . ')' : '' ?></a><?php endforeach; ?>
        </nav>
        <?php filterView($page, $kind, $filter, $data); ?>
        <?php if ($report): ?>
            <div class="report-overview">
                <div><h2>Répartition par statut</h2><p class="muted"><?= h($data['total']) ?> demande(s) dans la sélection</p></div>
                <div class="export-links">
                    <?php $params = array_diff_key($filter, array_flip(['page', 'format', 'n'])); ?>
                    <?= actionLink('export', 'PDF', 'download', ['kind' => $kind, 'format' => 'pdf'] + $params, 'button outline') ?>
                    <?= actionLink('export', 'Excel', 'download', ['kind' => $kind, 'format' => 'xlsx'] + $params, 'button outline') ?>
                </div>
            </div>
            <div class="report-chart"><?php foreach ($data['summary'] as $state => $count): ?>
                <div><span><?= status($state) ?></span><meter min="0" max="<?= max(1, $data['total']) ?>" value="<?= h($count) ?>"><?= h($count) ?></meter><strong><?= h($count) ?></strong></div>
            <?php endforeach; ?></div>
        <?php endif; ?>
        <?php recordsTable($kind, $data['rows'] ?? [], true, !$report); ?>
        <?php pagination($page, $filter, $data); ?>
    </section><?php
}

function peopleView(array $data, array $filter): void
{
    ?><section class="panel">
        <form class="filters" action="index.php" method="get"><input type="hidden" name="page" value="people"><label>Collaborateur<input type="search" name="q" maxlength="100" value="<?= h(field($filter, 'q')) ?>"></label><button type="submit" class="button outline"><?= icon('search') ?>Rechercher</button></form>
        <?php if (empty($data['people'])): ?><?php emptyState('users-round', 'Aucun collaborateur ne correspond à la recherche.'); ?>
        <?php else: ?><div class="table-scroll"><table><thead><tr><th>Nom</th><th>Fonction</th><th>Département</th><th>E-mail professionnel</th></tr></thead><tbody>
            <?php foreach ($data['people'] as $person): ?><tr><td><div class="person"><span class="avatar small"><?= h(initials($person['name'])) ?></span><strong><?= h($person['name']) ?></strong></div></td><td><?= h($person['job_title'] ?: '—') ?></td><td><?= h(recordName($person['department_id'])) ?></td><td><?= h($person['work_email'] ?: '—') ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section><?php
}

function searchView(array $data): void
{
    if (!array_filter($data['matches'] ?? [])) {
        echo '<section class="panel">';
        emptyState('search', empty($data['query']) ? 'Saisissez un terme dans la barre de recherche.' : 'Aucune demande ne correspond à votre recherche.');
        echo '</section>';
        return;
    }
    echo '<div class="dashboard-right">';
    foreach ($data['matches'] as $kind => $rows) {
        if (!$rows) {
            continue;
        }
        echo '<section class="panel"><div class="panel-heading"><h2>' . h(PAGE_INFO[$kind][0]) . '</h2>'
            . actionLink($kind, 'Ouvrir les résultats', 'arrow-right', ['q' => $data['query']], 'text-link') . '</div>';
        recordsTable($kind, $rows, false);
        echo '</section>';
    }
    echo '</div>';
}

function noticesView(array $data): void
{
    ?><section class="panel detail-panel">
        <div class="panel-heading"><h2>Vos notifications</h2>
            <?php if (array_filter($data['notices'] ?? [], static fn($row) => $row['unread'])): ?>
                <form method="post" action="<?= h(url('notices')) ?>" data-busy><?= csrfField() ?><button class="button outline" name="action" value="read-notices" type="submit"><?= icon('check-check') ?>Tout marquer comme lu</button></form>
            <?php endif; ?>
        </div>
        <?php if (empty($data['notices'])): ?><?php emptyState('bell', 'Vous n’avez aucune notification.'); ?>
        <?php else: ?><ul class="notice-list"><?php foreach ($data['notices'] as $row): ?>
            <li class="<?= $row['unread'] ? 'unread' : '' ?>"><a href="<?= h(recordUrl($row)) ?>"><span class="timeline-dot <?= h(stateTone($row['state'])) ?>"></span><span><strong><?= h(recordTitle($row['kind'], $row)) ?></strong><small><?= h(stateLabel($row['state'])) ?> · <?= h(dateLabel($row['write_date'])) ?></small></span><?= icon('arrow-right') ?></a></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section><?php
}

function profileView(array $data, ?Hr $hr): void
{
    $row = $data['profile'] ?? [];
    ?><section class="panel detail-panel"><div class="panel-heading"><h2>Profil professionnel</h2></div>
        <?php if (!$row): ?><?php emptyState('user-round', 'Ce compte n’est pas associé à une fiche collaborateur visible.'); ?>
        <?php else: ?><dl class="details-grid">
            <?php foreach (['Nom' => $row['name'], 'Fonction' => $row['job_title'], 'E-mail professionnel' => $row['work_email'],
                'Téléphone professionnel' => $row['work_phone'], 'Département' => recordName($row['department_id']), 'Société' => recordName($hr?->identity['company_id'])] as $label => $value): ?>
                <div><dt><?= h($label) ?></dt><dd><?= h($value ?: '—') ?></dd></div>
            <?php endforeach; ?>
        </dl><?php endif; ?>
    </section><?php
}

function settingsView(): void
{
    ?><section class="panel detail-panel"><div class="panel-heading"><h2>Apparence</h2></div><div class="theme-options" role="group" aria-label="Thème">
        <button type="button" class="button outline" data-set-theme="light"><?= icon('sun') ?>Clair</button>
        <button type="button" class="button outline" data-set-theme="dark"><?= icon('moon') ?>Sombre</button>
        <button type="button" class="button outline" data-set-theme="system"><?= icon('monitor') ?>Système</button>
    </div></section><?php
}

function helpView(string $connection, ?string $version): void
{
    ?><section class="panel detail-panel"><div class="panel-heading"><h2>Connexion à Odoo</h2></div><div class="help-content">
        <p><strong><?= h($connection) ?></strong><?= $version ? ' · ' . h($version) : '' ?></p>
        <p>En cas de difficulté, communiquez le message affiché à votre administrateur Odoo. Les catégories de frais, allocations et droits de validation se gèrent dans Odoo.</p>
        <?= actionLink('dashboard', 'Revenir au tableau de bord', 'arrow-left', [], 'button outline') ?>
    </div></section><?php
}
