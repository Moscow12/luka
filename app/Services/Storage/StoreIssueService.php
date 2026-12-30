<?php

namespace App\Services\Storage;

use App\Models\DepartmentStore;
use App\Models\Employee;
use App\Models\products;
use App\Models\StockLedgerControl;
use App\Models\StoreIssue;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Issues products from a department store to a staff member and deducts the stock.
 */
class StoreIssueService
{
    /**
     * @param  array<string, int>  $quantities  quantity to issue by product id
     *
     * @throws ValidationException when any product is short; nothing is issued then
     */
    public function issue(DepartmentStore $store, Employee $employee, User $actor, array $quantities, ?string $remarks = null): StoreIssue
    {
        return DB::transaction(function () use ($store, $employee, $actor, $quantities, $remarks) {
            // One issue at a time per store, so two users cannot both take the last items
            DepartmentStore::whereKey($store->id)->lockForUpdate()->firstOrFail();

            $items = products::whereKey(array_keys($quantities))
                ->where('status', 'active')
                ->where('track_stock', true)
                ->get()
                ->keyBy('id');
            $latest = [];
            $errors = [];

            foreach ($quantities as $itemId => $quantity) {
                $latest[$itemId] = StockLedgerControl::latestFor($itemId, $store->id);
                $balance = $latest[$itemId]?->post_balance ?? 0;

                if (! $items->has($itemId)) {
                    $errors["quantities.{$itemId}"] = 'This product can no longer be issued.';
                } elseif ($quantity < 1) {
                    $errors["quantities.{$itemId}"] = 'Issue at least 1.';
                } elseif ($balance <= 0) {
                    $errors["quantities.{$itemId}"] = 'Out of stock in this store.';
                } elseif ($quantity > $balance) {
                    $errors["quantities.{$itemId}"] = "Only {$balance} in stock.";
                }
            }

            if ($quantities === []) {
                $errors['quantities'] = 'Add at least one product.';
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $today = now()->startOfDay();
            $issue = StoreIssue::create([
                'issue_number' => (int) StoreIssue::lockForUpdate()->max('issue_number') + 1,
                'department_store_id' => $store->id,
                'employee_id' => $employee->id,
                'department_id' => $employee->department_id,
                'issue_date' => $today,
                'remarks' => $remarks ?: null,
                'issued_by' => $actor->id,
            ]);

            foreach ($quantities as $itemId => $quantity) {
                $last = $latest[$itemId];

                $issue->items()->create(['item_id' => $itemId, 'quantity' => $quantity]);

                StockLedgerControl::create([
                    'item_id' => $itemId,
                    'department_store_id' => $store->id,
                    'document_number' => $issue->issue_number,
                    'pre_balance' => $last->post_balance,
                    'post_balance' => $last->post_balance - $quantity,
                    'movement_type' => 'Issue Note',
                    // Balances follow movement_date: never post behind a future-dated movement
                    'movement_date' => $last->movement_date->max($today),
                    'added_by' => $actor->id,
                ]);
            }

            return $issue;
        }, 3);
    }
}
