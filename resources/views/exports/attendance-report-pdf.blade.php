<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 8px; margin: 0; }
    h2 { text-align: center; margin: 0 0 2px; font-size: 13px; }
    .sub { text-align: center; color: #555; margin: 0 0 6px; font-size: 9px; }
    table { width: 100%; border-collapse: collapse; }
    thead { display: table-header-group; }
    th { background: #0d6efd; color: #fff; padding: 4px 3px; text-align: center; }
    td { padding: 3px; border: 1px solid #dee2e6; text-align: center; }
    .left { text-align: left; }
</style>
</head>
<body>
    <h2>STAFF ATTENDANCE REPORT</h2>
    <p class="sub">
        Period: {{ $period }} &bull; Staff: {{ $summary['staff'] }}
        &bull; Average attendance: {{ $summary['avg_percent'] === null ? '-' : $summary['avg_percent'].'%' }}
        &bull; Average hours / day: {{ $summary['avg_hours'] ?? '-' }}
    </p>
    @if($filters)
        <p class="sub">@foreach($filters as $label => $value){{ $label }}: {{ $value }}{{ $loop->last ? '' : ' | ' }}@endforeach</p>
    @endif
    @if($summary['days_without_data'])
        <p class="sub">{{ $summary['days_without_data'] }} of {{ $summary['days_in_period'] }} days have no check-in data and are not counted as absent.</p>
    @endif

    <table>
        <thead>
            <tr>
                <th>#</th><th class="left">Full Name</th><th>FP ID</th><th>Phone</th><th class="left">Department</th><th class="left">Shifts (days)</th>
                <th>Days Attended</th><th>Expected Days</th><th>Hours</th><th>Late</th><th>Absent</th><th>On Leave</th>
                <th>Days Attended %</th><th>Avg Hours / Day</th>
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $row)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="left">{{ $row['name'] }}</td>
                    <td>{{ $row['fpid'] ?? '-' }}</td>
                    <td>{{ $row['phone'] ?: '-' }}</td>
                    <td class="left">{{ $row['department'] }}</td>
                    <td class="left">{{ \App\Exports\AttendanceReportExport::counts($row['shifts']) }}</td>
                    <td>{{ $row['days_attended'] ?? '-' }}</td>
                    <td>{{ $row['expected_days'] ?? '-' }}</td>
                    <td>{{ $row['hours'] ?? '-' }}</td>
                    <td>{{ $row['late'] ?? '-' }}</td>
                    <td>{{ $row['absent'] ?? '-' }}</td>
                    <td>{{ $row['leave'] }}@if($row['leave'])<br>{{ \App\Exports\AttendanceReportExport::counts($row['leave_types']) }}@endif</td>
                    <td>{{ $row['percent'] === null ? '-' : $row['percent'].'%' }}</td>
                    <td>{{ $row['avg_hours'] ?? '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
