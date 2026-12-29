<?php

namespace App\Services\Attendance;

use App\Models\Employee;
use App\Models\employeeattendances;
use App\Models\Employeeleaves;
use App\Models\employeeroster;
use App\Models\shifts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Per-employee attendance totals for a period, derived from raw fingerprint punches.
 *
 * - Scheduled day: the assigned roster shift, or the default shift Mon-Fri when the employee
 *   has no roster that day.
 * - On leave: every calendar day of approved leave of any type, as the leave module counts it,
 *   unless the employee came to work that day.
 * - Absent: a scheduled day with no punch and no approved leave. Days without a punch from
 *   anyone (holiday / data not uploaded), days before hiring, and today are never absences.
 * - Attendance %: scheduled days attended / (scheduled days attended + absent). Leave is
 *   excluded, and extra days worked cannot push it past 100.
 * - Late: arrival after shift start + grace.
 */
class AttendanceSummary
{
    /** Statuses typed in by HR. Device sync stores check_in/check_out here, which are not day statuses. */
    private const MANUAL_STATUSES = ['Present', 'Absent', 'Late', 'Half Day', 'On Leave'];

    /** Punches this close to a rostered overnight shift belong to that shift. */
    private const OVERNIGHT_MARGIN = 4 * 3600;

    private const DEFAULT_SHIFT = ['name' => 'Default Shift', 'start' => '08:00:00', 'end' => '17:00:00', 'grace' => 15, 'off' => false];

    /**
     * @param  array{department?: ?string, designation?: ?string, title?: ?string, search?: ?string}  $filters
     * @return array{rows: Collection, summary: array}
     */
    public function build(string $from, string $to, array $filters = []): array
    {
        $today = now()->toDateString();
        $dates = $this->datesBetween($from, min($to, $today));

        $employees = $this->employees($filters)->get();
        $dataDates = $this->datesWithPunches($from, $to);

        $rows = collect();
        $punches = $this->punches($employees, $from, $to);
        $rosters = $this->rosters($employees, $from, $to);
        $leaves = $this->leaves($employees, $from, $to);
        $default = ($shift = shifts::default()) ? $this->shiftInfo($shift) : self::DEFAULT_SHIFT;

        foreach ($employees as $employee) {
            $fpid = $this->normaliseFpid($employee->fpid);

            $rows->push([
                'id' => $employee->id,
                'name' => trim(preg_replace('/\s+/', ' ', $employee->getFullName())),
                'fpid' => $fpid,
                'phone' => $employee->phone,
                'department' => $employee->department?->name,
                'designation' => $employee->designation?->name,
                'title' => $employee->position?->name,
            ] + $this->totals(
                $dates,
                $fpid === null ? null : ($punches[$fpid] ?? []),
                $rosters[$employee->id] ?? [],
                $leaves[$employee->id] ?? [],
                $default,
                $dataDates,
                $employee->hired_date?->toDateString(),
                $today,
            ));
        }

        return ['rows' => $rows, 'summary' => $this->summary($rows, $dates, $dataDates)];
    }

    private function employees(array $filters): Builder
    {
        $query = Employee::query()
            ->active()
            ->with(['department:id,name', 'designation:id,name', 'position:id,name'])
            ->when($filters['department'] ?? null, fn ($q, $id) => $q->where('department_id', $id))
            ->when($filters['designation'] ?? null, fn ($q, $id) => $q->where('designation_id', $id))
            ->when($filters['title'] ?? null, fn ($q, $id) => $q->where('title_id', $id));

        // Every word must match, so "John Doe" works across the name columns
        foreach (preg_split('/\s+/', trim($filters['search'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(function ($q) use ($word) {
                foreach (['first_name', 'middle_name', 'last_name', 'fpid'] as $column) {
                    $q->orWhere($column, 'like', "%{$word}%");
                }
            });
        }

        // Staff without a fingerprint ID have nothing to calculate, so they go last
        return $query
            ->orderByRaw("CASE WHEN fpid IS NULL OR fpid = '' THEN 1 ELSE 0 END")
            ->orderBy('first_name')->orderBy('last_name')->orderBy('id');
    }

    /** Totals for one employee; attendance figures are null when there is no fingerprint ID. */
    private function totals(array $dates, ?array $punches, array $rosters, array $leaves, array $default, array $dataDates, ?string $hired, string $today): array
    {
        $linked = $punches !== null;
        $days = $this->assignOvernightPunches($punches ?? [], $rosters);

        $attended = $scheduledAttended = $late = $absent = $leave = $incomplete = $workedDays = 0;
        $seconds = 0;
        $leaveTypes = $shiftDays = [];

        foreach ($dates as $date) {
            $shift = $rosters[$date] ?? null;
            $scheduled = $shift ? ! $shift['off'] : date('N', strtotime($date)) < 6;
            $manual = $days[$date]['status'] ?? null;
            $times = $days[$date]['times'] ?? [];
            $leaveType = $this->leaveType($date, $leaves);

            if ($shift || $scheduled) {
                $name = ($shift ?? $default)['name'];
                $shiftDays[$name] = ($shiftDays[$name] ?? 0) + 1;
            }

            if ($manual === 'On Leave' || ($leaveType && ! $times && ! $manual)) {
                $leave++;
                $leaveType ??= 'Unspecified';
                $leaveTypes[$leaveType] = ($leaveTypes[$leaveType] ?? 0) + 1;

                continue;
            }

            if ($manual === 'Absent') {
                $absent++;

                continue;
            }

            if ($times || $manual) {
                $attended++;
                $scheduledAttended += $scheduled ? 1 : 0;

                // A day off has no start time to be late for
                $isLate = ! $shift || ! $shift['off']
                    ? $this->isLate($date, $times, $shift ?? $default)
                    : false;
                $late += ($manual ? $manual === 'Late' : $isLate) ? 1 : 0;

                $worked = $times ? max($times) - min($times) : 0;
                if ($worked > 0) {
                    $seconds += $worked;
                    $workedDays++;
                } else {
                    $incomplete++;
                }

                continue;
            }

            if ($scheduled && $date < $today && isset($dataDates[$date]) && (! $hired || $date >= $hired)) {
                $absent++;
            }
        }

        $expected = $scheduledAttended + $absent;

        return [
            'linked' => $linked,
            'days_attended' => $linked ? $attended : null,
            'expected_days' => $linked ? $expected : null,
            'incomplete' => $linked ? $incomplete : null,
            'hours' => $linked ? round($seconds / 3600, 1) : null,
            'worked_days' => $workedDays,
            'late' => $linked ? $late : null,
            'absent' => $linked ? $absent : null,
            'leave' => $leave,
            'leave_types' => $leaveTypes,
            'shifts' => $shiftDays,
            'percent' => $linked && $expected > 0 ? round($scheduledAttended / $expected * 100, 1) : null,
            'avg_hours' => $workedDays > 0 ? round($seconds / 3600 / $workedDays, 1) : null,
        ];
    }

    /** @param  int[]  $times */
    private function isLate(string $date, array $times, array $shift): bool
    {
        if (! $times) {
            return false;
        }

        $start = strtotime("{$date} {$shift['start']}");
        $end = $this->shiftEnd($date, $shift);
        $arrival = min($times);

        // A lone punch in the second half of the shift is a clock-out; the arrival is unknown
        if ($arrival === max($times) && $arrival >= $start + ($end - $start) / 2) {
            return false;
        }

        return $arrival > $start + $shift['grace'] * 60;
    }

    /**
     * Move punches of rostered overnight shifts to the day the shift started, so
     * the morning clock-out is not read as a separate day.
     */
    private function assignOvernightPunches(array $days, array $rosters): array
    {
        foreach ($rosters as $date => $shift) {
            if ($shift['off'] || $shift['end'] > $shift['start']) {
                continue;
            }

            $opens = strtotime("{$date} {$shift['start']}") - self::OVERNIGHT_MARGIN;
            $closes = $this->shiftEnd($date, $shift) + self::OVERNIGHT_MARGIN;
            $next = date('Y-m-d', strtotime("{$date} +1 day"));
            $claimed = [];

            foreach ([$date, $next] as $day) {
                foreach ($days[$day]['times'] ?? [] as $i => $time) {
                    if ($time >= $opens && $time <= $closes) {
                        $claimed[] = $time;
                        unset($days[$day]['times'][$i]);
                    }
                }
            }

            if ($claimed) {
                $days[$date]['times'] = $claimed;
            }
        }

        return $days;
    }

    private function shiftEnd(string $date, array $shift): int
    {
        $end = strtotime("{$date} {$shift['end']}");

        return $shift['end'] > $shift['start'] ? $end : strtotime('+1 day', $end);
    }

    private function leaveType(string $date, array $leaves): ?string
    {
        foreach ($leaves as [$start, $end, $type]) {
            if ($date >= $start && $date <= $end) {
                return $type;
            }
        }

        return null;
    }

    /** @return array<string, array<string, array{times: int[], status?: string}>> keyed by fingerprint ID, then date */
    private function punches(Collection $employees, string $from, string $to): array
    {
        $fpids = $employees->map(fn ($e) => $this->normaliseFpid($e->fpid))->filter()->unique()->values()->all();
        $result = [];

        // One day either side: overnight shifts start the day before or end the day after
        $rows = employeeattendances::query()->toBase()
            ->whereIn('fpuser_id', $fpids)
            ->whereBetween('clockdate', [$this->shiftDate($from, -1), $this->shiftDate($to, 1)])
            ->select(['fpuser_id', 'clockdate', 'clocktime', 'clocktimestamp', 'clock_status', 'clock_in', 'clock_out'])
            ->cursor();

        foreach ($rows as $row) {
            $date = substr($row->clockdate, 0, 10);
            $day = &$result[(string) $row->fpuser_id][$date];
            $day ??= ['times' => []];

            // Manual entries hold clock_in/clock_out; some API punches only have the timestamp
            $clocks = array_filter([$row->clock_in, $row->clock_out])
                ?: array_filter([$row->clocktime ?? substr((string) $row->clocktimestamp, 11, 8)]);

            foreach ($clocks as $clock) {
                if (($time = strtotime("{$date} {$clock}")) !== false) {
                    $day['times'][] = $time;
                }
            }

            if (in_array($row->clock_status, self::MANUAL_STATUSES, true)) {
                $day['status'] = $row->clock_status;
            }

            unset($day);
        }

        return $result;
    }

    /** @return array<string, array<string, array>> the employee's own rostered shifts by date */
    private function rosters(Collection $employees, string $from, string $to): array
    {
        $result = [];

        employeeroster::query()
            ->with('shift')
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereBetween('roster_date', [$this->shiftDate($from, -1), $to])
            ->orderBy('roster_date')
            ->get()
            ->each(function ($roster) use (&$result) {
                if ($roster->shift) {
                    $info = $this->shiftInfo($roster->shift);
                    $info['off'] = $info['off'] || in_array(strtolower((string) $roster->status), ['off', 'leave', 'cancelled'], true);
                    $result[$roster->employee_id][substr($roster->roster_date, 0, 10)] = $info;
                }
            });

        return $result;
    }

    /**
     * Approved leave of every type, including types that have since been deleted.
     *
     * The leave module saves end_date as the day the employee returns (start + days),
     * so the last day of leave comes from the approved number of days.
     *
     * @return array<string, array<int, array{0: string, 1: string, 2: string}>> [first day, last day, type] by employee
     */
    private function leaves(Collection $employees, string $from, string $to): array
    {
        return Employeeleaves::query()->toBase()
            ->leftJoin('leaves', 'leaves.id', '=', 'employeeleaves.leave_id')
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereIn('employeeleaves.status', ['approved', 'Approved'])
            ->whereNull('employeeleaves.deleted_at')
            ->whereDate('start_date', '<=', $to)
            ->whereDate('end_date', '>=', $from)
            ->orderBy('start_date')
            ->get(['employee_id', 'start_date', 'end_date', 'employeeleaves.days', 'leaves.name'])
            ->groupBy('employee_id')
            ->map(fn ($rows) => $rows->map(function ($r) {
                $start = substr($r->start_date, 0, 10);
                $end = substr($r->end_date, 0, 10);

                return [
                    $start,
                    (int) $r->days > 0 ? min($end, $this->shiftDate($start, (int) $r->days - 1)) : $end,
                    $r->name ?? 'Unspecified',
                ];
            })->all())
            ->all();
    }

    /** @return array<string, int> dates on which anyone at all punched */
    private function datesWithPunches(string $from, string $to): array
    {
        return employeeattendances::query()->toBase()
            ->whereBetween('clockdate', [$from, $to])
            ->distinct()
            ->pluck('clockdate')
            ->map(fn ($date) => substr($date, 0, 10))
            ->flip()
            ->all();
    }

    private function shiftInfo(shifts $shift): array
    {
        // Grace is stored either as minutes ("15") or as HH:MM ("00:30")
        $grace = (string) $shift->count_late;
        if (str_contains($grace, ':')) {
            [$hours, $minutes] = explode(':', $grace);
            $grace = (int) $hours * 60 + (int) $minutes;
        }

        return [
            'name' => $shift->name,
            'start' => date('H:i:s', strtotime($shift->start_time)),
            'end' => date('H:i:s', strtotime($shift->end_time)),
            'grace' => (int) $grace,
            'off' => (bool) preg_match('/\boff\b/i', $shift->name),
        ];
    }

    private function summary(Collection $rows, array $dates, array $dataDates): array
    {
        $linked = $rows->where('linked', true);
        $workedDays = $linked->sum('worked_days');
        $past = array_filter($dates, fn ($date) => $date < now()->toDateString());

        return [
            'staff' => $rows->count(),
            'unlinked' => $rows->count() - $linked->count(),
            'days_attended' => $linked->sum('days_attended'),
            'hours' => round($linked->sum('hours'), 1),
            'late' => $linked->sum('late'),
            'absent' => $linked->sum('absent'),
            'leave' => $rows->sum('leave'),
            'avg_percent' => ($avg = $linked->whereNotNull('percent')->avg('percent')) === null ? null : round($avg, 1),
            'avg_hours' => $workedDays > 0 ? round($linked->sum('hours') / $workedDays, 1) : null,
            'days_without_data' => count(array_diff($past, array_keys($dataDates))),
            'days_in_period' => count($past),
        ];
    }

    private function normaliseFpid(?string $fpid): ?string
    {
        $fpid = trim((string) $fpid);

        // The punch table stores the ID as an integer
        return ctype_digit($fpid) ? (string) (int) $fpid : null;
    }

    private function shiftDate(string $date, int $days): string
    {
        return CarbonImmutable::parse($date)->addDays($days)->toDateString();
    }

    /** @return string[] */
    private function datesBetween(string $from, string $to): array
    {
        $dates = [];
        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $dates[] = $day->toDateString();
        }

        return $dates;
    }
}
