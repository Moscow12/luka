<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class StoreIssue extends Model
{
    use HasUuids;

    protected $table = 'store_issues';

    protected $fillable = [
        'issue_number',
        'department_store_id',
        'employee_id',
        'department_id',
        'issue_date',
        'remarks',
        'issued_by',
    ];

    protected $casts = [
        'issue_number' => 'integer',
        'issue_date' => 'date',
    ];

    public function departmentStore()
    {
        return $this->belongsTo(DepartmentStore::class, 'department_store_id');
    }

    /** Staff member who received the items. */
    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id')->withTrashed();
    }

    /** Department the receiver belonged to when the items were issued. */
    public function department()
    {
        return $this->belongsTo(departments::class, 'department_id');
    }

    public function issuedBy()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function items()
    {
        return $this->hasMany(StoreIssueItem::class, 'store_issue_id');
    }

    public function getReferenceAttribute(): string
    {
        return 'ISS-'.str_pad((string) $this->issue_number, 5, '0', STR_PAD_LEFT);
    }
}
