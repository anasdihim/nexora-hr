<?php
declare(strict_types=1);
namespace Portal;
require __DIR__ . '/../app/Support.php';
require __DIR__ . '/../app/Hr.php';
require __DIR__ . '/../app/View.php';

final class Odoo {
    public bool $allowed = true;
    public ?array $row = ['state' => 'validate'];
    public array $calls = [];
    public string $unit = 'day';
    public array $duration = ['number_of_days' => 2];
    public function setCompany(int $id): void {}
    public function setLocale(string $lang, string $tz): void {}
    public function readTogether(array $reads): array {
        return array_fill_keys(array_keys($reads), $this->allowed);
    }
    public function all(...$args): array {
        return [['id' => 9, 'request_unit' => $this->unit]];
    }
    public function search(...$args): array {
        $this->calls[] = $args;
        return $this->row ? [$this->row] : [];
    }
    public function create(...$args): int {
        $this->calls[] = $args;
        return 99;
    }
    public function call(string $model, string $method, array $args, array $options = []): array {
        $this->calls[] = [$model, $method, $args, $options];
        if ($model === 'hr.leave' && $method === 'action_back_to_approval') { $this->row = ['state'=>'confirm']; return []; }
        return match ("$model:$method") {
            'res.users:read' => [['company_id' => [4, 'Demo'], 'employee_id' => [2, 'Demo'], 'share' => false, 'lang' => 'fr_FR', 'tz' => 'Africa/Casablanca']],
            'hr.leave:action_cancel' => ['res_model' => 'hr.holidays.cancel.leave', 'context' => ['default_leave_id' => 17]],
            'hr.expense:action_refuse' => ['res_model' => 'hr.expense.refuse.wizard'],
            'hr.leave:onchange' => ['value' => $this->duration],
            default => [],
        };
    }
}
function must(bool $condition): void { if (!$condition) throw new \RuntimeException('Fixture failed'); }
$rpc = new Odoo;
$hr = new Hr($rpc, 8);
$rpc->row = ['state'=>'validate', 'can_back_to_approve'=>true];
$hr->decide('leaves', 17, 'reopen', []);
must($rpc->calls[1][1] === [['employee_id.company_id', '=', 4], ['state', '=', 'validate'], ['id', '=', 17]]);
must($rpc->calls[2][1] === 'action_back_to_approval');
$rpc->row = ['state'=>'validate', 'can_back_to_approve'=>false];
try { $hr->decide('leaves',17,'reopen',[]); throw new \RuntimeException('Odoo permission ignored'); }
catch (InputError) {}
$rpc->row = ['state'=>'validate','can_cancel'=>true];
$before=count($rpc->calls);
$hr->cancelOwnLeave(17, ['reason'=>'Demo cancellation']);
must($rpc->calls[$before][1] === [['employee_id','=',2], ['id','=',17]]);
must(end($rpc->calls)[0] === 'hr.holidays.cancel.leave' && end($rpc->calls)[1] === 'action_cancel_leave');
$rpc->row = null;
try { $hr->cancelOwnLeave(17,['reason'=>'Not my leave']); throw new \RuntimeException('Ownership ignored'); }
catch (Missing) {}
$rpc->row = ['state' => 'validate', 'leaves_taken' => 0];
$hr->decide('allocations', 17, 'undo', []);
must(end($rpc->calls)[1] === 'action_refuse');
foreach ([0.25, null, false] as $used) {
    $rpc->row = ['state' => 'validate', 'leaves_taken' => $used];
    $before = count($rpc->calls);
    try { $hr->decide('allocations', 17, 'undo', []); throw new \RuntimeException('Used or unknown allocation accepted'); }
    catch (InputError) {}
    must(count($rpc->calls) === $before + 1 && end($rpc->calls)[2] === ['state', 'leaves_taken']);
}
$rpc->row = ['state' => 'approved', 'account_move_id' => false];
$before = count($rpc->calls);
try { $hr->decide('expenses', 17, 'undo', []); throw new \RuntimeException('Approved expense reversal accepted'); }
catch (InputError) {}
must(count($rpc->calls) === $before);
try { $hr->decide('expenses', 17, 'refuse', ['reason'=>'Test']); throw new \RuntimeException('Approved expense refusal accepted'); }
catch (Missing) {}
try { $hr->decide('expenses', 17, 'delete', []); throw new \RuntimeException('Expense deletion accepted'); }
catch (Forbidden) {}
$rpc->row = null;
try { $hr->decide('leaves', 17, 'reopen', []); throw new \RuntimeException('Missing row not protected'); }
catch (Missing) {}
$rpc->allowed = false;
try { $hr->decide('leaves', 17, 'reopen', []); throw new \RuntimeException('Non-manager not protected'); }
catch (Forbidden) {}
$input = ['type'=>'9', 'from'=>'2026-12-11', 'to'=>'2026-12-14'];
must($hr->previewLeave($input) === '2 j');
$rpc->duration = ['number_of_days'=>0];
must($hr->previewLeave($input) === '0 j');
$rpc->unit = 'hour';
$rpc->duration = ['number_of_hours'=>3.5];
must($hr->previewLeave($input + ['hour_from'=>'08:30', 'hour_to'=>'12:00']) === '3,50 h');
must(in_array('request_hour_from', end($rpc->calls)[2][2], true));
must(balanceTotals([['Days', ['remaining_leaves'=>4,'leaves_taken'=>3]], ['Hours', ['unit_of_measure'=>'hour','request_unit'=>'day','remaining_leaves'=>9]]]) === [4.0, 3.0]);
echo "Nexora: cancellation and duration fixtures passed.\n";

$rpc->duration = [];
must(str_contains($hr->previewLeave($input + ['hour_from'=>'08:30', 'hour_to'=>'12:00']), 'Odoo'));
try { $hr->previewLeave(['from'=>'2026-12-14', 'to'=>'2026-12-11'] + $input); throw new \RuntimeException('Reversed dates accepted'); }
catch (InputError) {}
try { $hr->previewLeave(['from'=>'2026-12-11', 'to'=>'2026-12-11', 'hour_from'=>'12:00', 'hour_to'=>'08:30'] + $input); throw new \RuntimeException('Reversed hours accepted'); }
catch (InputError) {}
$rpc->unit = 'half_day';
$rpc->duration = ['number_of_days'=>0.5];
must($hr->previewLeave(['from'=>'2026-12-11', 'to'=>'2026-12-11', 'from_period'=>'am', 'to_period'=>'am'] + $input) === '0,50 j');
must(!isset(end($rpc->calls)[2][1]['request_duration']));
$hr->setOdooVersion('20.0');
foreach ([['am', 'am', 'am'], ['pm', 'pm', 'pm'], ['am', 'pm', 'full']] as [$start, $end, $duration]) {
    $hr->previewLeave(['from'=>'2026-12-11', 'to'=>'2026-12-11', 'from_period'=>$start, 'to_period'=>$end] + $input);
    $call = end($rpc->calls)[2];
    must($call[1]['request_duration'] === $duration && in_array('request_duration', $call[2], true));
}
$hr->previewLeave($input + ['from_period'=>'pm', 'to_period'=>'am']);
$call = end($rpc->calls)[2];
must(!isset($call[1]['request_duration']));
must($call[1]['request_date_from_period'] === 'pm' && $call[1]['request_date_to_period'] === 'am');
must($call[2] === ['request_date_from', 'request_date_to', 'request_date_from_period', 'request_date_to_period']);
$expense = ['id'=>17,'state'=>'approved','name'=>'Demo','employee_id'=>[5,'Demo'],'department_id'=>false,'product_id'=>false,'date'=>'2026-12-11','total_amount_currency'=>11,'currency_id'=>[1,'MAD'],'account_move_id'=>false];
ob_start(); recordsTable('expenses', [$expense], true); $visible = ob_get_clean();
must(!str_contains($visible, 'value="undo"') && !str_contains($visible, 'value="refuse"'));
ob_start(); recordsTable('expenses', [array_replace($expense, ['state' => 'paid'])], true); $visible = ob_get_clean();
must(!str_contains($visible, 'value="undo"'));
ob_start(); recordsTable('expenses', [array_replace($expense, ['account_move_id' => [4,'Move']])], true); $visible = ob_get_clean();
must(!str_contains($visible, 'value="undo"'));
ob_start(); recordsTable('expenses', [$expense], false); $visible = ob_get_clean();
must(!str_contains($visible, 'value="undo"'));
$allocation = ['id'=>17, 'state'=>'validate', 'name'=>'Demo', 'employee_id'=>[5,'Demo'], 'department_id'=>false, 'holiday_status_id'=>[1,'Congé'], 'date_from'=>'2026-12-11', 'duration_display'=>'2 j', 'notes'=>''];
foreach ([0, 0.25, null] as $used) {
    ob_start(); recordsTable('allocations', [$allocation + ['leaves_taken'=>$used]], true); $visible = ob_get_clean();
    must(str_contains($visible, 'value="undo"') === ($used === 0));
    if ($used === 0) must(str_contains($visible, 'Confirmer le refus'));
}
$leave = array_replace($allocation, ['request_date_from'=>'2026-12-11','request_date_to'=>'2026-12-12','can_back_to_approve'=>true,'can_cancel'=>true]);
ob_start(); recordsTable('leaves', [$leave], true); $visible = ob_get_clean();
must(str_contains($visible, 'value="reopen"') && !str_contains($visible, "Confirmer l'annulation"));
ob_start(); recordsTable('leaves', [$leave], false, true, true); $visible = ob_get_clean();
must(str_contains($visible, 'value="cancel-leave"') && !str_contains($visible, 'value="reopen"'));
ob_start(); recordsTable('leaves', [array_replace($leave,['can_cancel'=>false])], false, true, true); $visible = ob_get_clean();
must(!str_contains($visible, 'value="cancel-leave"'));
echo "Duration validation and RH controls passed.\n";
