<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class StoreIssueItem extends Model
{
    use HasUuids;

    protected $table = 'store_issue_items';

    protected $fillable = [
        'store_issue_id',
        'item_id',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'integer',
    ];

    public function storeIssue()
    {
        return $this->belongsTo(StoreIssue::class, 'store_issue_id');
    }

    public function item()
    {
        return $this->belongsTo(products::class, 'item_id');
    }
}
