<?php
declare(strict_types=1);

if (!is_file(__DIR__ . '/../app/Support.php')) {
    fwrite(STDERR, "Les contrôles de saisie du portail ne sont pas encore disponibles.\n");
    exit(1);
}
require __DIR__ . '/../app/Support.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

check(Portal\dateInput('2026-02-28') === '2026-02-28', 'Date valide');
check(Portal\dateInput('2026-02-30') === null, 'Date impossible');
check(Portal\amountInput('1240,50') === 1240.5, 'Montant français');
check(Portal\amountInput('17.999') === null, 'Précision à deux décimales');
check(Portal\amountInput('0') === null, 'Montant nul');
check(Portal\h('<script>') === '&lt;script&gt;', 'Échappement HTML');
check(Portal\recordId(['9', 'Nom']) === 9 && Portal\recordId(false) === 0, 'Relation Odoo');
check(Portal\monthInput('2026-13') === null, 'Mois invalide');
check(Portal\monthInput('2026-02')?->modify('last day of this month')->format('Y-m-d') === '2026-02-28', 'Mois de février');
check(Portal\stateLabel('paid') === 'Payée dans Odoo', 'Paiement distingué de la validation');
check(Portal\uploadMime('receipt.pdf', '%PDF-1.7'."\n") === 'application/pdf', 'PDF identifié par contenu');
check(Portal\uploadMime('receipt.pdf', '<html></html>') === null, 'Extension et fichier incompatibles');
echo "Contrôles de saisie et d'affichage réussis.\n";
