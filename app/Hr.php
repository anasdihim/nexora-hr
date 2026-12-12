<?php
declare(strict_types=1);

namespace Portal;

use DateTimeImmutable;
use DateTimeZone;

final class Hr
{
    public const MODELS = [
        'leaves' => 'hr.leave', 'expenses' => 'hr.expense', 'allocations' => 'hr.leave.allocation',
    ];

    private const DATES = ['leaves' => 'request_date_from', 'expenses' => 'date', 'allocations' => 'date_from'];

    private const FIELDS = [
        'leaves' => ['name', 'state', 'employee_id', 'department_id', 'holiday_status_id', 'request_date_from',
            'request_date_to', 'number_of_days', 'duration_display', 'can_cancel', 'can_back_to_approve', 'write_date'],
        'expenses' => ['name', 'state', 'employee_id', 'department_id', 'product_id', 'date', 'currency_id',
            'total_amount_currency', 'payment_mode', 'account_move_id', 'write_date'],
        'allocations' => ['name', 'state', 'employee_id', 'department_id', 'holiday_status_id', 'date_from',
            'date_to', 'duration_display', 'notes', 'leaves_taken', 'write_date'],
    ];

    private bool $modernLeave = false;

    public function setOdooVersion(string $version): void
    {
        $this->modernLeave = preg_match('/^(?:saas~)?20(?:\.|$)/', $version) === 1;
    }

    private function leaveTypeField(): string
    {
        return $this->modernLeave ? 'work_entry_type_id' : 'holiday_status_id';
    }

    private function leaveTypeModel(): string
    {
        return $this->modernLeave ? 'hr.work.entry.type' : 'hr.leave.type';
    }

    public function leaveFields(array $fields): array
    {
        $field = $this->leaveTypeField();
        return array_map(static fn(string $name): string => $name === 'holiday_status_id' ? $field : $name, $fields);
    }

    public function withLeaveTypeAlias(array $rows): array
    {
        if ($this->modernLeave) {
            foreach ($rows as &$row) {
                if (array_key_exists('work_entry_type_id', $row)) {
                    $row['holiday_status_id'] = $row['work_entry_type_id'];
                }
            }
        }
        return $rows;
    }

    public readonly int $company;
    public readonly int $employee;
    public readonly array $identity;

    public function __construct(public readonly Odoo $rpc, public readonly int $uid)
    {
        $user = $rpc->call('res.users', 'read', [[$uid]], ['fields' => [
            'name', 'company_id', 'employee_id', 'share', 'lang', 'tz',
        ]])[0] ?? null;
        if (!$user || $user['share']) {
            throw new Forbidden('Un compte interne Odoo est nécessaire pour accéder au portail.');
        }
        $this->company = recordId($user['company_id']);
        if (!$this->company) {
            throw new Forbidden('Sélectionnez une société principale pour ce compte dans Odoo.');
        }
        $rpc->setCompany($this->company);
        $rpc->setLocale((string) $user['lang'], (string) $user['tz']);
        $this->employee = recordId($user['employee_id']);
        $this->identity = $user;
    }

    public function permissions(): array
    {
        return self::permissionValues($this->rpc->readTogether($this->permissionReads()));
    }

    public function permissionReads(): array
    {
        $groups = [
            'permission-requests' => 'hr_holidays.group_hr_holidays_responsible',
            'permission-expenses' => 'hr_expense.group_hr_expense_team_approver',
            'permission-people' => 'hr.group_hr_user',
        ];
        return array_map(fn(string $group): array => ['res.users', 'has_group', [[$this->uid], $group], []], $groups);
    }

    public static function permissionValues(array $reads): array
    {
        return ['requests' => (bool) $reads['permission-requests'],
            'expenses' => (bool) $reads['permission-expenses'], 'people' => (bool) $reads['permission-people']];
    }

    public function profileRead(): array
    {
        return ['hr.employee.public', 'search_read', [[['id', '=', $this->employee]]], [
            'fields' => ['name', 'work_email', 'work_phone', 'job_title', 'department_id', 'company_id'],
            'order' => 'id', 'limit' => 1,
        ]];
    }

    public function personalDomain(): array
    {
        if (!$this->employee) {
            throw new Forbidden('Ce compte Odoo doit être associé à un collaborateur dans sa société principale.');
        }
        return [['employee_id', '=', $this->employee]];
    }

    public function domain(string $kind, array $filter, bool $personal): array
    {
        $domain = $personal ? $this->personalDomain() : [['employee_id.company_id', '=', $this->company]];
        $date = self::DATES[$kind];
        if ($state = field($filter, 'status')) {
            if ($state === 'pending') {
                $domain[] = ['state', 'in', self::pending($kind)];
            } elseif (isset(statusOptions()[$state])) {
                $domain[] = ['state', '=', $state];
            }
        }
        if ($search = mb_substr(trim(field($filter, 'q')), 0, 100)) {
            if ($kind === 'allocations') {
                array_push($domain, '|', ['name', 'ilike', $search], ['notes', 'ilike', $search]);
            } else {
                $domain[] = ['name', 'ilike', $search];
            }
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
            if ($day = dateInput(field($filter, $key))) {
                $domain[] = [$date, $operator, $day];
            }
        }
        if (!$personal) {
            foreach (['employee' => 'employee_id', 'department' => 'department_id'] as $key => $relation) {
                $id = filter_var(field($filter, $key), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id) {
                    $domain[] = [$relation, '=', $id];
                }
            }
        }
        if ($kind === 'expenses') {
            $category = filter_var(field($filter, 'category'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($category) {
                $domain[] = ['product_id', '=', $category];
            }
        }
        return $domain;
    }

    public function records(string $kind, array $domain, string $sort = '', int $limit = 30, int $offset = 0): array
    {
        return $this->withLeaveTypeAlias($this->rpc->call(...$this->recordsRead($kind, $domain, $sort, $limit, $offset)));
    }

    public function firstPage(string $kind, array $domain, string $sort): array
    {
        $results = $this->rpc->readTogether($this->firstPageReads($kind, $domain, $sort));
        return [(int) $results['total'], $this->withLeaveTypeAlias($results['rows'])];
    }

    public function firstPageReads(string $kind, array $domain, string $sort): array
    {
        return [
            'total' => [self::MODELS[$kind], 'search_count', [$domain], []],
            'rows' => $this->recordsRead($kind, $domain, $sort, 25),
        ];
    }

    private function recordsRead(string $kind, array $domain, string $sort, int $limit, int $offset = 0): array
    {
        $date = self::DATES[$kind];
        $order = match ($sort) {
            'old' => "$date asc, id asc", 'amount' => $kind === 'expenses' ? 'total_amount_currency desc, id desc' : "$date desc, id desc",
            'activity' => 'write_date desc, id desc', default => "$date desc, id desc",
        };
        return [self::MODELS[$kind], 'search_read', [$domain], [
            'fields' => $this->leaveFields(self::FIELDS[$kind]), 'order' => $order, 'limit' => $limit, 'offset' => $offset,
        ]];
    }

    public function exportRows(string $kind, array $domain): array
    {
        return $this->withLeaveTypeAlias($this->rpc->all(self::MODELS[$kind], $domain, $this->leaveFields(self::FIELDS[$kind]), 'id desc'));
    }

    public static function pending(string $kind): array
    {
        return $kind === 'expenses' ? ['submitted'] : ['confirm', 'validate1'];
    }

    public function balances(DateTimeImmutable $reference): array
    {
        return $this->rpc->call(...$this->balanceRead($reference));
    }

    public function balanceRead(DateTimeImmutable $reference): array
    {
        $this->personalDomain();
        return [$this->leaveTypeModel(), 'get_allocation_data_request', [$reference->format('Y-m-d'), false],
            ['context' => ['employee_id' => $this->employee]]];
    }

    public function leaveTypes(bool $allocation = false): array
    {
        $this->personalDomain();
        if ($this->modernLeave) {
            $domain = [['time_off_selectable', '=', true]];
            $scope = $this->rpc->call($this->leaveTypeModel(), 'fields_get', [['company_ids', 'country_id']], ['attributes' => ['type']]);
            if (isset($scope['company_ids'])) {
                $domain = [...$domain, '|', ['company_ids', '=', false], ['company_ids', 'in', [$this->company]]];
            }
            if (isset($scope['country_id'])) {
                $company = $this->rpc->call('res.company', 'read', [[$this->company]], ['fields' => ['country_id']])[0] ?? [];
                $country = recordId($company['country_id'] ?? false);
                $domain[] = ['country_id', 'in', $country ? [false, $country] : [false]];
            }
        } else {
            $domain = [['company_id', 'in', [false, $this->company]]];
        }
        if ($allocation) {
            $domain[] = ['requires_allocation', '=', true];
            $domain[] = ['employee_requests', '=', true];
        }
        return $this->rpc->all($this->leaveTypeModel(), $domain, ['name', 'request_unit', 'support_document']);
    }

    public function categories(): array
    {
        return $this->rpc->all('product.product', [['can_be_expensed', '=', true]], ['name', 'display_name', 'standard_price']);
    }

    public function categoryRead(): array
    {
        return ['product.product', 'search_read', [[['can_be_expensed', '=', true]]], [
            'fields' => ['name', 'display_name', 'standard_price'], 'order' => 'id asc', 'limit' => 250,
        ]];
    }

    private function usableType(int $type, bool $allocation): array
    {
        foreach ($this->leaveTypes($allocation) as $row) {
            if ((int) $row['id'] === $type) {
                return $row;
            }
        }
        throw new InputError('Ce type de congé est indisponible pour ce formulaire.');
    }

    private function leaveValues(array $input, array $type): array
    {
        $from = dateInput(field($input, 'from'));
        $to = dateInput(field($input, 'to'));
        if (!$from || !$to || $from > $to) {
            throw new InputError('Choisissez des dates valides, dans l’ordre chronologique.');
        }
        $values = ['employee_id' => $this->employee, $this->leaveTypeField() => $type['id'],
            'request_date_from' => $from, 'request_date_to' => $to];
        if ($type['request_unit'] === 'half_day') {
            $start = field($input, 'from_period', 'am');
            $end = field($input, 'to_period', 'pm');
            if (!in_array($start, ['am', 'pm'], true) || !in_array($end, ['am', 'pm'], true)
                || ($from === $to && $start === 'pm' && $end === 'am')) {
                throw new InputError('Vérifiez les demi-journées sélectionnées.');
            }
            $values += ['request_date_from_period' => $start, 'request_date_to_period' => $end];
        }
        if ($type['request_unit'] === 'hour') {
            $hours = [];
            foreach (['hour_from', 'hour_to'] as $key) {
                if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/D', field($input, $key), $parts)) {
                    throw new InputError('Saisissez les heures de début et de fin.');
                }
                $hours[$key] = (int) $parts[1] + (int) $parts[2] / 60;
            }
            if ($from === $to && $hours['hour_from'] >= $hours['hour_to']) {
                throw new InputError('L’heure de fin doit suivre l’heure de début.');
            }
            $values += ['request_hour_from' => $hours['hour_from'], 'request_hour_to' => $hours['hour_to']];
        }
        return $values;
    }

    public function previewLeave(array $input): string
    {
        $type = $this->usableType(idInput(field($input, 'type')), false);
        $values = $this->leaveValues($input, $type);
        $changed = array_keys($values);
        if ($this->modernLeave && $type['request_unit'] === 'half_day') {
            if ($values['request_date_from'] === $values['request_date_to']) {
                // Set the same selector as Odoo's single-day form.
                $values['request_duration'] = $values['request_date_from_period'] === $values['request_date_to_period']
                    ? $values['request_date_from_period'] : 'full';
                $changed[] = 'request_duration';
            } else {
                // The type's onchange resets the boundary periods to AM/PM.
                // With the type already selected, only the dates and periods changed.
                $changed = ['request_date_from', 'request_date_to', 'request_date_from_period', 'request_date_to_period'];
            }
        }
        $fields = (object) array_fill_keys([...array_keys($values), 'duration_display', 'number_of_days', 'number_of_hours'], new \stdClass());
        $reply = $this->rpc->call('hr.leave', 'onchange', [[], $values, $changed, $fields],
            ['context' => ['employee_id' => $this->employee, 'default_employee_id' => $this->employee]]);
        $result = $reply['value'] ?? [];
        $unit = $type['request_unit'] === 'hour' ? 'h' : 'j';
        $number = $result[$unit === 'h' ? 'number_of_hours' : 'number_of_days'] ?? null;
        if (is_numeric($number)) {
            return decimal((float) $number) . ' ' . $unit;
        }
        return 'Durée calculée par Odoo à l’enregistrement';
    }

    public function createLeave(array $input, array $file): void
    {
        $type = $this->usableType(idInput(field($input, 'type')), false);
        $values = $this->leaveValues($input, $type);
        $values['name'] = textInput($input, 'reason', 500);
        if ($attachment = receipt($file, (bool) $type['support_document'])) {
            $values['supported_attachment_ids'] = [[0, 0, $this->attachmentValues($attachment) + ['res_model' => 'hr.leave']]];
        }
        $this->rpc->create('hr.leave', $values);
    }

    public function createAllocation(array $input): void
    {
        $this->usableType($type = idInput(field($input, 'type')), true);
        $days = amountInput(field($input, 'days'));
        if (!$days || $days > 365) {
            throw new InputError('Saisissez une durée comprise entre 0,01 et 365 jours.');
        }
        $this->rpc->create('hr.leave.allocation', [
            'employee_id' => $this->employee, $this->leaveTypeField() => $type,
            'number_of_days' => $days, 'notes' => textInput($input, 'reason', 500),
        ]);
    }

    public function createExpense(array $input, array $file): int
    {
        $this->personalDomain();
        $category = idInput(field($input, 'category'));
        $product = $this->rpc->search('product.product', [['id', '=', $category], ['can_be_expensed', '=', true]],
            ['standard_price'], 'id', 1)[0] ?? null;
        $name = textInput($input, 'name', 160);
        $reason = textInput($input, 'reason', 1000);
        $day = dateInput(field($input, 'date'));
        if (!$product || !$day) {
            throw new InputError('Vérifiez la catégorie et la date.');
        }
        $mad = $this->rpc->search('res.currency', [['name', '=', 'MAD']], ['name'], 'id', 1)[0] ?? null;
        if (!$mad) {
            throw new InputError('Activez la devise MAD dans Odoo avant de déclarer cette dépense.');
        }
        if ((float) $product['standard_price'] !== 0.0) {
            $company = $this->rpc->call('res.company', 'read', [[$this->company]], ['fields' => ['currency_id']])[0] ?? [];
            if (recordId($company['currency_id'] ?? false) !== (int) $mad['id']) {
                throw new InputError('Odoo applique un tarif fixe dans la devise de votre société. Saisissez cette dépense dans Odoo.');
            }
            $quantity = amountInput(field($input, 'quantity'));
            if (!$quantity) {
                throw new InputError('Saisissez une quantité supérieure à zéro.');
            }
            $pricing = ['quantity' => $quantity];
        } else {
            $amount = amountInput(field($input, 'amount'));
            if (!$amount) {
                throw new InputError('Saisissez un montant valide en MAD.');
            }
            $pricing = ['quantity' => 1, 'total_amount_currency' => $amount];
        }
        $attachment = receipt($file, true);
        return $this->rpc->create('hr.expense', [
            'employee_id' => $this->employee, 'name' => $name, 'description' => $reason,
            'product_id' => $category, 'date' => $day, 'currency_id' => $mad['id'],
            'payment_mode' => 'own_account',
            'attachment_ids' => [[0, 0, $this->attachmentValues($attachment) + ['res_model' => 'hr.expense']]],
        ] + $pricing);
    }

    public function expense(int $id): array
    {
        $record = $this->rpc->search('hr.expense', [...$this->personalDomain(), ['id', '=', $id]],
            [...self::FIELDS['expenses'], 'description'], 'id', 1)[0] ?? null;
        if (!$record) {
            throw new Missing('Cette note de frais est introuvable.');
        }
        return $record;
    }

    public function submitExpense(int $id): void
    {
        if ($this->expense($id)['state'] !== 'draft') {
            throw new InputError('Seul un brouillon peut être envoyé pour validation.');
        }
        $this->rpc->call('hr.expense', 'action_submit', [[$id]]);
    }

    private function attachmentValues(array $attachment): array
    {
        if ($this->modernLeave) {
            // Odoo 20 uses raw instead of datas for the binary content.
            $attachment['raw'] = $attachment['datas'];
            unset($attachment['datas']);
        }
        return $attachment;
    }

    public function expenseDetails(int $id): array
    {
        return ['expense' => $this->expense($id), 'files' => $this->expenseFiles($id)];
    }

    public function attachments(int $expense, ?int $attachment = null): array
    {
        $this->expense($expense);
        return $this->expenseFiles($expense, $attachment);
    }

    private function expenseFiles(int $expense, ?int $attachment = null): array
    {
        $domain = [['res_model', '=', 'hr.expense'], ['res_id', '=', $expense], ['type', '=', 'binary'], ['res_field', '=', false]];
        $fields = ['name', 'mimetype', 'file_size'];
        if ($attachment) {
            $domain[] = ['id', '=', $attachment];
            $fields[] = $this->modernLeave ? 'raw' : 'datas';
        }
        $rows = $this->rpc->search('ir.attachment', $domain, $fields, 'id asc', $attachment ? 1 : 80);
        if ($attachment && $this->modernLeave && $rows) {
            $raw = $rows[0]['raw'] ?? null;
            $rows[0]['datas'] = is_array($raw) ? ($raw['content'] ?? null) : $raw;
            unset($rows[0]['raw']);
        }
        return $rows;
    }

    public static function unusedAllocation(array $row): bool
    {
        $used = $row['leaves_taken'] ?? null;
        return is_numeric($used) && (float) $used === 0.0;
    }

    public function decide(string $kind, int $id, string $decision, array $input): void
    {
        if (!isset(self::MODELS[$kind]) || !in_array($decision, ['approve', 'refuse', 'undo', 'reopen'], true)
            || !$this->permissions()[$kind === 'expenses' ? 'expenses' : 'requests']) {
            throw new Forbidden('Vous ne pouvez pas traiter ce type de demande.');
        }
        $undo = $decision === 'undo';
        $reopen = $decision === 'reopen';
        if (($reopen && $kind !== 'leaves') || ($undo && $kind === 'leaves')) {
            throw new Forbidden('Cette action ne correspond pas à la demande.');
        }
        $afterApproval = $undo || $reopen;
        if ($undo && $kind === 'expenses') {
            throw new InputError('Une dépense validée ne peut pas être annulée ni refusée.');
        }
        $domain = $this->domain($kind, ['status' => $afterApproval ? 'validate' : 'pending'], false);
        $fields = $reopen ? ['state', 'can_back_to_approve'] : ($undo ? ['state', 'leaves_taken'] : ['state']);
        $records = $this->rpc->search(self::MODELS[$kind], [...$domain, ['id', '=', $id]], $fields, 'id', 1);
        if (!in_array($records[0]['state'] ?? null, $afterApproval ? ['validate'] : self::pending($kind), true)) {
            throw new Missing('La demande a déjà été traitée ou n’est pas accessible.');
        }
        if ($reopen) {
            if (($records[0]['can_back_to_approve'] ?? false) !== true) {
                throw new InputError('Odoo ne permet pas de renvoyer ce congé pour approbation.');
            }
            $this->rpc->call('hr.leave', 'action_back_to_approval', [[$id]]);
            $scope = [...$this->domain('leaves', [], false), ['id', '=', $id]];
            if (($this->rpc->search('hr.leave', $scope, ['state'], 'id', 1)[0]['state'] ?? null) !== 'confirm') {
                throw new InputError("Odoo n'a pas confirmé le retour en attente. Vérifiez le statut.");
            }
            return;
        }
        if ($undo && $kind === 'allocations') {
            if (!self::unusedAllocation($records[0])) {
                throw new InputError('Refus impossible : le solde est utilisé ou sa consommation ne peut pas être vérifiée.');
            }
            $decision = 'refuse';
        }
        if ($kind === 'expenses' && $decision === 'refuse') {
            $reason = textInput($input, 'reason', 500);
            $action = $this->rpc->call('hr.expense', 'action_refuse', [[$id]]);
            if (($action['res_model'] ?? '') !== 'hr.expense.refuse.wizard') {
                throw new OdooError('rpc', 'L’assistant de refus attendu est indisponible.');
            }
            $context = ['active_model' => 'hr.expense', 'active_ids' => [$id], 'active_id' => $id];
            $wizard = $this->rpc->create('hr.expense.refuse.wizard', ['reason' => $reason, 'expense_ids' => [[6, 0, [$id]]]], $context);
            $this->rpc->call('hr.expense.refuse.wizard', 'action_refuse', [[$wizard]], ['context' => $context]);
            return;
        }
        $action = $this->rpc->call(self::MODELS[$kind], 'action_' . $decision, [[$id]]);
        if (is_array($action) && ($action['type'] ?? '') === 'ir.actions.act_window') {
            throw new InputError('Odoo demande une confirmation dans son interface. Ouvrez la demande dans Odoo.');
        }
    }

    public function cancelOwnLeave(int $id, array $input): void
    {
        $scope = [...$this->personalDomain(), ['id', '=', $id]];
        $leave = $this->rpc->search('hr.leave', $scope, ['state', 'can_cancel'], 'id', 1)[0] ?? null;
        if (!$leave) {
            throw new Missing("Ce congé n'est pas accessible.");
        }
        if ($leave['state'] !== 'validate' || ($leave['can_cancel'] ?? false) !== true) {
            throw new InputError('Odoo ne permet pas d’annuler ce congé.');
        }
        $reason = textInput($input, 'reason', 500);
        $action = $this->rpc->call('hr.leave', 'action_cancel', [[$id]]);
        if (($action['res_model'] ?? '') !== 'hr.holidays.cancel.leave'
            || (int) ($action['context']['default_leave_id'] ?? 0) !== $id) {
            throw new InputError("Odoo ne propose pas cette annulation dans le portail. Consultez la demande dans Odoo.");
        }
        $wizard = $this->rpc->create('hr.holidays.cancel.leave', ['leave_id' => $id, 'reason' => $reason]);
        $this->rpc->call('hr.holidays.cancel.leave', 'action_cancel_leave', [[$wizard]]);
    }

    public function calendarRead(): array
    {
        $this->personalDomain();
        return ['hr.employee.public', 'search_read', [[['id', '=', $this->employee]]],
            ['fields' => ['resource_calendar_id'], 'order' => 'id', 'limit' => 1]];
    }

    public function holidays(DateTimeImmutable $month, ?array $employees = null): array
    {
        $employees ??= $this->rpc->call(...$this->calendarRead());
        $employee = $employees[0] ?? [];
        $calendar = recordId($employee['resource_calendar_id'] ?? false);
        $zone = new DateTimeZone((string) ($this->identity['tz'] ?: 'Africa/Casablanca'));
        $utc = new DateTimeZone('UTC');
        $start = new DateTimeImmutable($month->format('Y-m-d'), $zone);
        $end = $start->modify('+1 month');
        $rows = $this->rpc->search('resource.calendar.leaves', [
            ['resource_id', '=', false], ['company_id', 'in', [false, $this->company]],
            ['calendar_id', 'in', array_values(array_filter([false, $calendar], static fn($id) => $id !== 0))],
            ['date_from', '<', $end->setTimezone($utc)->format('Y-m-d H:i:s')],
            ['date_to', '>', $start->setTimezone($utc)->format('Y-m-d H:i:s')],
        ], ['date_from', 'date_to', 'name'], 'date_from asc', 100);
        foreach ($rows as &$row) {
            $row['date_from'] = (new DateTimeImmutable($row['date_from'], $utc))->setTimezone($zone)->format('Y-m-d');
            $row['date_to'] = (new DateTimeImmutable($row['date_to'], $utc))->modify('-1 second')->setTimezone($zone)->format('Y-m-d');
        }
        return $rows;
    }

    public function dashboardReads(DateTimeImmutable $month): array
    {
        $personal = $this->personalDomain();
        $calls = [];
        foreach (self::MODELS as $kind => $model) {
            $calls[$kind . '-count'] = [$model, 'search_count', [[...$personal, ['state', 'in', self::pending($kind)]]], []];
            $calls[$kind] = $this->recordsRead($kind, $personal, 'activity', 6);
        }
        $calls['mad'] = ['res.currency', 'search_read', [[['name', '=', 'MAD']]], ['fields' => ['name'], 'order' => 'id', 'limit' => 1]];
        $calls['monthly-expenses'] = ['hr.expense', 'search_read', [$this->monthlyExpenseDomain($month)], [
            'fields' => ['date', 'total_amount_currency', 'account_move_id', 'state', 'payment_mode'],
            'order' => 'id asc', 'limit' => 250,
        ]];
        return $calls;
    }

    private function monthlyExpenseDomain(DateTimeImmutable $month): array
    {
        return [...$this->personalDomain(), ['date', '>=', $month->format('Y-m-d')],
            ['date', '<', $month->modify('+1 month')->format('Y-m-d')], ['currency_id.name', '=', 'MAD'],
            ['state', 'not in', ['draft', 'refused']]];
    }

    public function dashboard(DateTimeImmutable $month, array $initial): array
    {
        $pending = 0;
        $activity = [];
        foreach (self::MODELS as $kind => $model) {
            $pending += (int) $initial[$kind . '-count'];
            foreach ($this->withLeaveTypeAlias($initial[$kind]) as $record) {
                $activity[] = $record + ['kind' => $kind];
            }
        }
        usort($activity, static fn($a, $b) => strcmp((string) $b['write_date'], (string) $a['write_date']));
        $amount = 0.0;
        $expenseWeeks = [0.0, 0.0, 0.0, 0.0];
        $reimbursed = 0.0;
        $mad = $initial['mad'][0] ?? null;
        if ($mad) {
            $expenses = $initial['monthly-expenses'];
            if (count($expenses) === 250) {
                array_push($expenses, ...$this->rpc->all('hr.expense',
                    [...$this->monthlyExpenseDomain($month), ['id', '>', (int) end($expenses)['id']]],
                    ['date', 'total_amount_currency', 'account_move_id', 'state', 'payment_mode']));
            }
            $moves = [];
            foreach ($expenses as $expense) {
                $amount += $expense['total_amount_currency'];
                $day = (int) substr((string) $expense['date'], 8, 2);
                $expenseWeeks[min(3, intdiv(max(0, $day - 1), 7))] += $expense['total_amount_currency'];
                $move = recordId($expense['account_move_id']);
                if ($expense['state'] !== 'paid' || $expense['payment_mode'] !== 'own_account' ||
                    !$move) {
                    continue;
                }
                $moves[$move] = ($moves[$move] ?? 0) + $expense['total_amount_currency'];
            }
            if ($moves) {
                try {
                    $ledger = $this->rpc->all('account.move', [['id', 'in', array_keys($moves)]], ['state', 'payment_state']);
                    $reimbursed = count($ledger) === count($moves) ? 0.0 : null;
                    if ($reimbursed !== null) {
                        foreach ($ledger as $entry) {
                            if ($entry['state'] === 'posted' && $entry['payment_state'] === 'paid') {
                                $reimbursed += $moves[$entry['id']];
                            }
                        }
                    }
                } catch (OdooError $error) {
                    if ($error->kind !== 'access') {
                        throw $error;
                    }
                    $reimbursed = null;
                }
            }
        }
        return ['pending' => $pending, 'activity' => array_slice($activity, 0, 6),
            'expenseWeeks' => $mad ? $expenseWeeks : null, 'spent' => $mad ? $amount : null, 'reimbursed' => $mad ? $reimbursed : null];
    }

    public function notices(): array
    {
        $personal = $this->personalDomain();
        $notices = [];
        $calls = [];
        foreach (self::MODELS as $kind => $model) {
            $states = $kind === 'expenses' ? ['approved', 'refused', 'posted', 'in_payment', 'paid'] : ['validate', 'refuse'];
            $calls[$kind] = $this->recordsRead($kind, [...$personal, ['state', 'in', $states]], 'activity', 30);
        }
        foreach ($this->rpc->readTogether($calls) as $kind => $rows) {
            foreach ($this->withLeaveTypeAlias($rows) as $row) {
                $notices[] = $row + ['kind' => $kind, 'key' => $kind . ':' . $row['id'] . ':' . $row['state']];
            }
        }
        usort($notices, static fn($a, $b) => strcmp((string) $b['write_date'], (string) $a['write_date']));
        return array_slice($notices, 0, 60);
    }
}
