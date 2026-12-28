<?php

namespace App\Livewire\Hr\Attendance;

use App\Exports\AttendanceReportExport;
use App\Models\departments;
use App\Models\designations;
use App\Models\employeeattendances;
use App\Models\Jobtitle;
use App\Services\Attendance\AttendanceSummary;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

class Attendancereport extends Component
{
    use WithPagination;

    public const PERMISSION = 'view-attendance';

    private const MAX_DAYS = 366;

    protected $paginationTheme = 'bootstrap';

    public $dateFrom = '';

    public $dateTo = '';

    public $department = '';

    public $designation = '';

    public $title = '';

    public $search = '';

    public $perPage = 25;

    /** Runs on every request, so the exports are covered too. */
    public function boot(): void
    {
        abort_unless(Auth::user()?->can(self::PERMISSION), 403);
    }

    public function mount(): void
    {
        $this->resetDates();
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['department', 'designation', 'title', 'search']);
        $this->resetDates();
        $this->resetPage();
    }

    public function exportExcel()
    {
        if ($this->periodError()) {
            return null;
        }

        return Excel::download(
            new AttendanceReportExport($this->report()['rows'], $this->periodLabel()),
            $this->filename('xlsx')
        );
    }

    public function exportPdf()
    {
        if ($this->periodError()) {
            return null;
        }

        $pdf = Pdf::loadView('exports.attendance-report-pdf', $this->report() + [
            'period' => $this->periodLabel(),
            'filters' => array_filter([
                'Department' => $this->department ? departments::find($this->department)?->name : null,
                'Designation' => $this->designation ? designations::find($this->designation)?->name : null,
                'Title' => $this->title ? Jobtitle::find($this->title)?->name : null,
                'Search' => $this->search,
            ]),
        ])->setPaper('a4', 'landscape');

        return response()->streamDownload(fn () => print ($pdf->output()), $this->filename('pdf'), [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function render()
    {
        $error = $this->periodError();
        $report = $error ? ['rows' => collect(), 'summary' => null] : $this->report();

        $perPage = in_array((int) $this->perPage, [25, 50, 100], true) ? (int) $this->perPage : 25;
        $page = $this->getPage();

        return view('livewire.hr.attendance.attendancereport', [
            'staff' => new LengthAwarePaginator(
                $report['rows']->forPage($page, $perPage),
                $report['rows']->count(),
                $perPage,
                $page
            ),
            'summary' => $report['summary'],
            'periodError' => $error,
            'lastPunchDate' => employeeattendances::max('clockdate'),
            'departments' => departments::orderBy('name')->get(['id', 'name']),
            'designations' => designations::orderBy('name')->get(['id', 'name']),
            'titles' => Jobtitle::orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function report(): array
    {
        return app(AttendanceSummary::class)->build($this->dateFrom, $this->dateTo, [
            'department' => $this->department,
            'designation' => $this->designation,
            'title' => $this->title,
            'search' => $this->search,
        ]);
    }

    private function resetDates(): void
    {
        $this->dateFrom = now()->startOfMonth()->toDateString();
        $this->dateTo = now()->toDateString();
    }

    private function periodError(): ?string
    {
        $validator = Validator::make(
            ['from' => $this->dateFrom, 'to' => $this->dateTo],
            ['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from'],
            ['to.after_or_equal' => 'The "to" date must be on or after the "from" date.'],
        );

        if ($validator->fails()) {
            return $validator->errors()->has('from') || ! $this->dateTo
                ? 'Please choose a valid from and to date.'
                : $validator->errors()->first();
        }

        return Carbon::parse($this->dateFrom)->diffInDays(Carbon::parse($this->dateTo)) >= self::MAX_DAYS
            ? 'Please choose a period of one year or less.'
            : null;
    }

    private function periodLabel(): string
    {
        return Carbon::parse($this->dateFrom)->format('d M Y').' - '.Carbon::parse($this->dateTo)->format('d M Y');
    }

    private function filename(string $extension): string
    {
        return "attendance_report_{$this->dateFrom}_to_{$this->dateTo}.{$extension}";
    }
}
