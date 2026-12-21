<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\PermissionCategory;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissions = [
            'Roster Management' => [
                ['name' => 'view-roster', 'description' => 'View roster schedules and overview'],
                ['name' => 'view-all-rosters', 'description' => 'View and work with rosters of all departments'],
                ['name' => 'create-roster', 'description' => 'Create and generate new rosters'],
                ['name' => 'edit-roster', 'description' => 'Edit existing roster schedules'],
                ['name' => 'manage-roster', 'description' => 'Manage and delete roster schedules'],
            ],
            'Leave Management' => [
                ['name' => 'view-leave', 'description' => 'View leave balances and history'],
                ['name' => 'request-leave', 'description' => 'Submit leave requests'],
                ['name' => 'approve-leave', 'description' => 'Approve or reject leave requests'],
                ['name' => 'manage-leave', 'description' => 'Manage leave types and policies'],
            ],
            'Loan Management' => [
                ['name' => 'view-loan', 'description' => 'View loan balances and history'],
                ['name' => 'request-loan', 'description' => 'Submit loan requests'],
                ['name' => 'approve-loan', 'description' => 'Approve or reject loan requests'],
                ['name' => 'manage-loan', 'description' => 'Manage loan types and policies'],
            ],
            'Asset Management' => [
                ['name' => 'manage-assets', 'description' => 'Manage department assets and asset reports'],
                ['name' => 'delete-asset', 'description' => 'Delete department assets'],
                ['name' => 'approve-asset-transfer', 'description' => 'Approve or reject asset transfers between departments and locations'],
            ],
            'procurement' => [
                ['name' => 'view-procurement', 'description' => 'View procurement orders and reports'],
                ['name' => 'create-procurement', 'description' => 'Create new procurement orders'],
                ['name' => 'edit-procurement', 'description' => 'Edit existing procurement orders'],
                ['name' => 'manage-procurement', 'description' => 'Manage and delete procurement orders'],
                ['name' => 'approve-procurement', 'description' => 'Approve or reject submitted procurement orders'],
            ],
            'Purchase Requisitions' => [
                ['name' => 'create-requisition', 'description' => 'Select order items and create purchase requisitions'],
                ['name' => 'approve-requisition', 'description' => 'Approve draft purchase requisitions'],
                ['name' => 'manage-requisition', 'description' => 'Fill supplier quotations, pricing, and generate local purchase orders'],
            ],
            'Staff Management' => [
                ['name' => 'view-staff', 'description' => 'View staff list and details'],
                ['name' => 'manage-staff', 'description' => 'Add, edit, and manage staff records'],
                ['name' => 'view-attendance', 'description' => 'View attendance records and fingerprint data'],
                ['name' => 'manage-fp-devices', 'description' => 'Register fingerprint devices, sync attendance and clear device logs'],
            ],
            'Payroll Management' => [
                ['name' => 'view-payroll', 'description' => 'View payroll records and reports'],
                ['name' => 'generate-payroll', 'description' => 'Generate payroll for staff'],
                ['name' => 'manage-payroll', 'description' => 'Manage allowances, deductions, and payments'],
            ],
            'Performance Management' => [
                ['name' => 'view-performance', 'description' => 'View performance plans and reports'],
                ['name' => 'manage-performance', 'description' => 'Manage KPIs, duties, and performance evaluations'],
                ['name' => 'manage-org-plans', 'description' => 'Manage organizational performance plans'],
                ['name' => 'manage-dept-plans', 'description' => 'Manage department performance plans'],
                ['name' => 'view-all-dept-plans', 'description' => 'View department performance plans of all departments'],
                ['name' => 'manage-employee-plans', 'description' => 'Manage employee performance plans'],
                ['name' => 'assign-duties', 'description' => 'Assign duties and KPIs to employees'],
                ['name' => 'view-all-duties', 'description' => 'View assigned duties of all departments'],
                ['name' => 'set-kpis', 'description' => 'Set and manage job title KPIs'],
            ],
            'Ticket Management' => [
                ['name' => 'create-tickets', 'description' => 'Create tickets and assign tasks'],
                ['name' => 'manage-department-tickets', 'description' => 'Supervise and delegate tickets of own department'],
                ['name' => 'view-all-tickets', 'description' => 'View and manage all tickets organisation-wide'],
                ['name' => 'manage-ticket-categories', 'description' => 'Manage ticket categories and SLAs'],
                ['name' => 'view-ticket-reports', 'description' => 'View ticket analytics and staff scorecards'],
            ],
            'Engineering' => [
                ['name' => 'engineering-helpdesk', 'description' => 'Engineering helpdesk: receive requisitions, assign and re-assign jobs'],
                ['name' => 'engineering-manage', 'description' => 'Head of engineering: oversee every section, job and engineer'],
                ['name' => 'engineering-store', 'description' => 'Engineering store keeper: issue or reject spares requisitions'],
                ['name' => 'engineering-certify', 'description' => 'Certify engineering job cards'],
                ['name' => 'engineering-authorise', 'description' => 'Authorise certified engineering job cards'],
                ['name' => 'engineering-purchasing', 'description' => 'Record purchasing information on authorised job cards'],
                ['name' => 'engineering-inventory', 'description' => 'Maintain the equipment register, rooms and PPM schedules'],
                ['name' => 'engineering-reports', 'description' => 'View all engineering reports, dashboards and KPIs'],
                ['name' => 'engineering-setup', 'description' => 'Manage engineering sections, staff, categories and KPI weights'],
            ],
            'Chat' => [
                ['name' => 'view-chat-analytics', 'description' => 'View workspace chat analytics'],
                ['name' => 'manage-chat', 'description' => 'Moderate and archive any chat room'],
            ],
            'Contract Management' => [
                ['name' => 'view-contracts', 'description' => 'View institutional contracts'],
                ['name' => 'manage-contracts', 'description' => 'Create, edit, and manage contracts'],
            ],
            'Approvals' => [
                ['name' => 'approve-requests', 'description' => 'General approval access'],
                ['name' => 'approve-payroll', 'description' => 'Approve or reject payroll requests'],
                ['name' => 'approve-roster', 'description' => 'Approve or reject roster schedules'],
                ['name' => 'approve-allowances', 'description' => 'Approve or reject allowance requests'],
                ['name' => 'approve-chop', 'description' => 'Approve or reject CHOP activities'],
                ['name' => 'approve-contract-requests', 'description' => 'Approve or reject staff contract requests'],
            ],
            'CHOP Management' => [
                ['name' => 'view-chop', 'description' => 'View CHOP budget requests and activity reports'],
                ['name' => 'manage-chop', 'description' => 'Manage CHOP activities, reviews, and settings'],
                ['name' => 'manage-chop-budget-items', 'description' => 'View all requested budget items, edit prices and export'],
            ],
            'Employee of the Year' => [
                ['name' => 'manage-staff-award', 'description' => 'Create Employee of the Year campaigns, nominees and open/close voting'],
                ['name' => 'view-staff-award-results', 'description' => 'View Employee of the Year ranking and scores'],
            ],
            'System Settings' => [
                ['name' => 'manage-settings', 'description' => 'Manage system settings, locations, and configurations'],
                ['name' => 'view-audit-logs', 'description' => 'View audit logs'],
                ['name' => 'manage-audit-logs', 'description' => 'View and manage audit logs'],
                ['name' => 'manage-activity-logs', 'description' => 'View and manage activity logs'],
                ['name' => 'manage-error-logs', 'description' => 'View and manage error logs'],
                ['name' => 'manage-maintenance-logs', 'description' => 'View and manage maintenance logs'],
                ['name' => 'manage-notifications', 'description' => 'View and manage notifications'],
                ['name' => 'manage-health-checks', 'description' => 'View and manage health checks'],
                ['name' => 'manage-backups', 'description' => 'View and manage backups'],
                ['name' => 'manage-maintenance-tasks', 'description' => 'View and manage maintenance tasks'],
                ['name' => 'manage-system-info', 'description' => 'View and manage system information'],
                ['name' => 'Use-api', 'description' => 'Use the API to manage the system and load data'],

            ],
            'User Management' => [
                ['name' => 'manage-users', 'description' => 'Create, edit, and manage user accounts'],
                ['name' => 'manage-roles', 'description' => 'Create and manage user roles'],
                ['name' => 'manage-permissions', 'description' => 'Create and manage permissions'],
            ],
        ];

        foreach ($permissions as $categoryName => $categoryPermissions) {
            // Find the category (bringing it back if it was soft-deleted) or create it
            $category = PermissionCategory::withTrashed()->firstOrCreate(
                ['name' => $categoryName]
            );
            if ($category->trashed()) {
                $category->restore();
            }

            // Create each permission, or update its description and category if it already exists
            foreach ($categoryPermissions as $permissionData) {
                Permission::updateOrCreate(
                    [
                        'name' => $permissionData['name'],
                        'guard_name' => 'web',
                    ],
                    [
                        'description' => $permissionData['description'],
                        'category_id' => $category->id,
                    ]
                );
            }
        }

        // Spatie caches permissions; drop the cache so updated rows take effect immediately
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command->info('Permissions seeded successfully!');
        $this->command->table(
            ['Category', 'Permissions'],
            collect($permissions)->map(fn ($perms, $cat) => [$cat, count($perms)])->toArray()
        );

        // Assign all permissions to admin role
        $adminRole = Role::where('name', 'admin')->first();
        if ($adminRole) {
            $allPermissions = Permission::all();
            $adminRole->syncPermissions($allPermissions);
            $this->command->info("Assigned {$allPermissions->count()} permissions to 'admin' role.");
        } else {
            $this->command->warn("Admin role not found. Create the 'admin' role first.");
        }
    }
}
