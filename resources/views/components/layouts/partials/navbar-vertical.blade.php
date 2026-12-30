@php
    $user = auth()->user();
    $isSuperAdmin = $user?->isSuperAdmin() ?? false;

    // Check if user has an employee record (for My Performance section)
    $hasEmployeeRecord = $user ? \App\Models\Employee::where('user_id', $user->id)->exists() : false;

    // Check if user can approve performance evaluations
    $canApprovePerformance = false;
    if ($hasEmployeeRecord) {
        $employee = \App\Models\Employee::where('user_id', $user->id)->first();
        if ($employee) {
            $assignedLevels = \App\Models\approvalleveltoemployee::where('employee_id', $employee->id)
                ->where('is_active', true)
                ->pluck('approval_level_id');
            $canApprovePerformance = \App\Models\approvalleveltodocument::where('document_type', 'Performance')
                ->where('is_active', true)
                ->whereIn('approval_level_id', $assignedLevels)
                ->exists();
        }
    }

    $canVerifyImplementations = $hasEmployeeRecord && \App\Services\Performance\EvaluationWorkflow::canVerifyAny($user);

    // Define route groups for active state detection
    $rosterRoutes = ['viewroster.index', 'roster.create','roster.edit', 'roster.*'];
    $leaveRoutes = ['leave.leavebalance', 'leave.requestleave', 'leave.leaveapproval', 'leave.acting-assignments', 'leave.acting-settings', 'leave.*'];
    $loanRoutes = ['loan.loanbalance', 'loan.requestloan', 'loan.loanapproval', 'loan.loanpayments', 'loan.items', 'loan.*'];
    $hrRoutes = ['hr.index', 'hr.stafflist', 'hr.addstaff', 'hr.staffdetails', 'hr.*', 'leave.leavemanagement', 'fp.attendance', 'managefpusers', 'fp.devices', 'hr.my-contract-request', 'hr.contract-requests', 'hr.certificates-of-service'];
    $payrollRoutes = ['payrollgeneration', 'allowancepayment', 'paymentreports', 'payroll.*'];
    $myPerformanceRoutes = ['performance.overview', 'performance.myplanning', 'performance.myimplementation', 'performance.myevaluation', 'performance.approve.evaluations', 'performance.verify.implementations', 'performance.myduties'];
    $performanceRoutes = ['performance.dashboard', 'performance.org.plans', 'performance.dept.plans', 'performance.employee.plans', 'performance.assigned.duties', 'performance.title.kpis'];

    // Department Plans sits under Staff Performance for those who manage or oversee plans, under My Performance for other staff
    $deptPlansInStaffPerformance = $isSuperAdmin || ($user?->canAny(['manage-dept-plans', 'view-all-dept-plans']) ?? false);
    if (! $deptPlansInStaffPerformance) {
        $myPerformanceRoutes[] = 'performance.dept.plans';
    }
    $staffAwardRoutes = ['staff-award.*'];
    $canManageStaffAward = $isSuperAdmin || ($user?->can('manage-staff-award') ?? false);
    $canViewStaffAwardResults = $isSuperAdmin || ($user?->can('view-staff-award-results') ?? false);
    $canVoteStaffAward = $hasEmployeeRecord && \App\Services\StaffAward\BallotService::canVote($user);
    // Vote badge: open campaigns in their voting window that I have not voted in yet
    $pendingVoteCount = 0;
    if ($canVoteStaffAward) {
        $voterEmployeeId = \App\Models\Employee::where('user_id', $user->id)->value('id');
        $pendingVoteCount = \App\Models\StaffAward\Campaign::where('status', 'open')
            ->where('starts_at', '<=', now())->where('ends_at', '>=', now())
            ->whereDoesntHave('ballots', fn ($q) => $q->where('voter_employee_id', $voterEmployeeId))
            ->count();
    }
    $contractRoutes = ['contracts.list', 'contracts.create', 'contracts.*'];
    $chopRoutes = ['chop.budget.requests', 'chop.reporting', 'chop.director.review', 'chop.activities', 'chop.cost.analysis', 'chop.monitoring', 'chop.settings', 'chop.*'];
    $setupRoutes = ['setup.index', 'setup.location', 'setup.finances', 'setup.vendors', 'setup.approvalconfig', 'setup.assetconfig', 'setup.termination-reasons', 'setup.*'];
    $aclRoutes = ['user.management', 'acl.index', 'acl.permissions', 'acl.*'];
    $assetRoutes = ['assets.index', 'assets.reports', 'assets.*'];
    $procurementRoutes = ['procurement.orders', 'procurement.*', 'supply.physical.count', 'supply.*'];
    $auditRoutes = ['audit-logs'];
    $ticketRoutes = ['tickets.*'];
    $chatRoutes = ['chat.*'];
    $chatUnread = $user ? app(\App\Services\Chat\ChatInbox::class)->totalUnread($user) : 0;

    // Tickets: badge = my unaccepted + overdue assignments
    $ticketBadge = 0;
    $ticketQueueBadge = 0;
    $canSuperviseTickets = false;
    if ($user) {
        $ticketEmployee = \App\Models\Employee::where('user_id', $user->id)->first();
        if ($ticketEmployee) {
            $ticketBadge = \App\Models\Ticket::where('assignee_employee_id', $ticketEmployee->id)
                ->where(fn ($q) => $q->where('status', 'assigned')->orWhere(fn ($o) => $o->overdue()))
                ->count();
        }
        $supervisedTicketDepartments = \App\Services\Tickets\TicketAccess::supervisedDepartmentIds($user);
        $canSuperviseTickets = \App\Services\Tickets\TicketAccess::isAdmin($user) || $supervisedTicketDepartments !== [];

        // Unassigned tickets waiting in the queue of departments I supervise
        $ticketQueueBadge = $supervisedTicketDepartments === [] ? 0 : \App\Models\Ticket::whereIn('department_id', $supervisedTicketDepartments)
            ->where('status', 'open')
            ->whereNull('assignee_employee_id')
            ->count();
        $ticketBadge += $ticketQueueBadge;
    }

    // Pending store orders count, only computed for users who can approve them
    $canApproveProcurement = $isSuperAdmin || ($user?->can('approve-procurement') ?? false);
    $pendingOrdersCount = $canApproveProcurement
        ? \App\Models\StoreOrder::where('status', \App\Models\StoreOrder::STATUS_SUBMITTED)->count()
        : 0;

    // Draft purchase requisitions count, only computed for users who can approve/manage them
    $canManageRequisitions = $isSuperAdmin
        || ($user?->can('create-requisition') ?? false)
        || ($user?->can('approve-requisition') ?? false)
        || ($user?->can('manage-requisition') ?? false);
    $draftRequisitionsCount = $canManageRequisitions
        ? \App\Models\PurchaseRequisition::where('status', \App\Models\PurchaseRequisition::STATUS_DRAFT)->count()
        : 0;
@endphp

<ul class="navbar-nav flex-column">
    <!-- Dashboard - Always visible for authenticated users -->
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">
            <span class="nav-icon">
                <i class="fa-solid fa-gauge-high"></i>
            </span>
            <span class="text">Dashboard</span>
        </a>
    </li>

    <!-- Roster -->
    @if($isSuperAdmin || $user?->canAny(['view-roster', 'view-all-rosters', 'create-roster', 'manage-roster', 'approve-roster','edit-roster']))
    <li class="nav-item dropdown {{ request()->routeIs($rosterRoutes) ? 'show' : '' }}">
        <a class="nav-link dropdown-toggle {{ request()->routeIs($rosterRoutes) ? 'active' : '' }}" href="{{ route('viewroster.index') }}" role="button" data-bs-toggle="dropdown" aria-expanded="{{ request()->routeIs($rosterRoutes) ? 'true' : 'false' }}">
            <span class="nav-icon">
                <i class="fa-solid fa-calendar-days"></i>
            </span>
            <span class="text">Roster</span>
        </a>
        <ul class="dropdown-menu flex-column {{ request()->routeIs($rosterRoutes) ? 'show' : '' }}">
            @if($isSuperAdmin || $user?->canAny(['view-roster', 'view-all-rosters']))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('viewroster.index') ? 'active' : '' }}" href="{{ route('viewroster.index') }}"><i class="fa-solid fa-sliders"></i> Overview</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('create-roster'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('roster.create') ? 'active' : '' }}" href="{{ route('roster.create') }}"><i class="fa-solid fa-calendar-days"></i> Generate Roster</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('edit-roster'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('roster.edit') ? 'active' : '' }}" href="{{ route('roster.edit') }}"><i class="fa-solid fa-calendar-days"></i> Edit Roster</a>
            </li>
            @endif
        </ul>
    </li>
    @endif

    <!-- Leave -->
    @if($isSuperAdmin || $user?->canAny(['view-leave', 'request-leave', 'approve-leave']))
    <li class="nav-item dropdown {{ request()->routeIs($leaveRoutes) ? 'show' : '' }}">
        <a class="nav-link dropdown-toggle {{ request()->routeIs($leaveRoutes) ? 'active' : '' }}" href="{{ route('leave.leavebalance') }}" role="button" data-bs-toggle="dropdown" aria-expanded="{{ request()->routeIs($leaveRoutes) ? 'true' : 'false' }}">
            <span class="nav-icon">
                <i class="fa-solid fa-umbrella-beach"></i>
            </span>
            <span class="text">Leave</span>
        </a>
        <ul class="dropdown-menu flex-column {{ request()->routeIs($leaveRoutes) ? 'show' : '' }}">
            @if($isSuperAdmin || $user?->can('view-leave'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('leave.leavebalance') ? 'active' : '' }}" href="{{ route('leave.leavebalance') }}"><i class="fa-solid fa-calendar-days"></i> Overview</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('request-leave'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('leave.requestleave') ? 'active' : '' }}" href="{{ route('leave.requestleave') }}"><i class="fa-solid fa-bed"></i> Request Leave</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('approve-leave'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('leave.leaveapproval') ? 'active' : '' }}" href="{{ route('leave.leaveapproval') }}"><i class="fa-solid fa-check-double"></i> Leave Approval</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('leave.acting-assignments') ? 'active' : '' }}" href="{{ route('leave.acting-assignments') }}"><i class="fa-solid fa-user-tie"></i> Acting Assignments</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('leave.acting-settings') ? 'active' : '' }}" href="{{ route('leave.acting-settings') }}"><i class="fa-solid fa-cog"></i> Acting Settings</a>
            </li>
            @endif
        </ul>
    </li>
    @endif

     <!-- Loan -->
    @if($isSuperAdmin || $user?->canAny(['view-loan', 'request-loan', 'approve-loan']))
    <li class="nav-item dropdown {{ request()->routeIs($loanRoutes) ? 'show' : '' }}">
        <a class="nav-link dropdown-toggle {{ request()->routeIs($loanRoutes) ? 'active' : '' }}" href="{{ route('loan.loanbalance') }}" role="button" data-bs-toggle="dropdown" aria-expanded="{{ request()->routeIs($loanRoutes) ? 'true' : 'false' }}">
            <span class="nav-icon">
                <i class="fa-solid fa-money-bill"></i>
            </span>
            <span class="text">Loan</span>
        </a>
        <ul class="dropdown-menu flex-column {{ request()->routeIs($loanRoutes) ? 'show' : '' }}">
            @if($isSuperAdmin || $user?->can('view-loan'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('loan.loanbalance') ? 'active' : '' }}" href="{{ route('loan.loanbalance') }}"><i class="fa-solid fa-wallet"></i> My Loan Balance</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('request-loan'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('loan.requestloan') ? 'active' : '' }}" href="{{ route('loan.requestloan') }}"><i class="fa-solid fa-hand-holding-dollar"></i> Request Loan</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('approve-loan'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('loan.loanapproval') ? 'active' : '' }}" href="{{ route('loan.loanapproval') }}"><i class="fa-solid fa-check-double"></i> Loan Approval</a>
            </li>
            @endif
        </ul>
    </li>
    @endif

    <!-- allow HOD to add department assets -->
    @if($isSuperAdmin || $user?->can('manage-assets') || $user?->can('approve-asset-transfer'))
    <li class="nav-item dropdown {{ request()->routeIs($assetRoutes) ? 'show' : '' }}">
        <a class="nav-link dropdown-toggle {{ request()->routeIs($assetRoutes) ? 'active' : '' }}" href="{{ route('assets.index') }}" role="button" data-bs-toggle="dropdown" aria-expanded="{{ request()->routeIs($assetRoutes) ? 'true' : 'false' }}">
            <span class="nav-icon">
                <i class="fa-solid fa-boxes-stacked"></i>
            </span>
            <span class="text">Assets</span>
        </a>
        <ul class="dropdown-menu flex-column {{ request()->routeIs($assetRoutes) ? 'show' : '' }}">
            @if($isSuperAdmin || $user?->can('manage-assets'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('assets.index') ? 'active' : '' }}" href="{{ route('assets.index') }}"><i class="fa-solid fa-boxes"></i> Department Assets</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('assets.reports') ? 'active' : '' }}" href="{{ route('assets.reports') }}"><i class="fa-solid fa-chart-bar"></i> Asset Reports</a>
            </li>
            @endif
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('assets.transfers') ? 'active' : '' }}" href="{{ route('assets.transfers') }}"><i class="fa-solid fa-right-left"></i> Asset Transfers</a>
            </li>
        </ul>
    </li>
    @endif

    <!-- Procurement - visible to users with access to procurement -->
    @if($isSuperAdmin || $user?->can('view-procurement'))
    <li class="nav-item dropdown {{ request()->routeIs($procurementRoutes) ? 'show' : '' }}">
        <a class="nav-link dropdown-toggle {{ request()->routeIs($procurementRoutes) ? 'active' : '' }}" href="{{ route('procurement.orders') }}" role="button" data-bs-toggle="dropdown" aria-expanded="{{ request()->routeIs($procurementRoutes) ? 'true' : 'false' }}">
            <span class="nav-icon">
                <i class="fa-solid fa-cart-shopping"></i>
            </span>
            <span class="text">Requests & Orders</span>
        </a>
        <ul class="dropdown-menu flex-column {{ request()->routeIs($procurementRoutes) ? 'show' : '' }}">
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('procurement.orders') ? 'active' : '' }}" href="{{ route('procurement.orders') }}"><i class="fa-solid fa-cart-shopping"></i> Orders</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('supply.physical.count') ? 'active' : '' }}" href="{{ route('supply.physical.count') }}"><i class="fa-solid fa-clipboard-list"></i> Physical Stock Count</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('supply.issue.products') ? 'active' : '' }}" href="{{ route('supply.issue.products') }}"><i class="fa-solid fa-dolly"></i> Issue Products</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('supply.stock.ledger') ? 'active' : '' }}" href="{{ route('supply.stock.ledger') }}"><i class="fa-solid fa-book"></i> Stock Ledger Report</a>
            </li>
            @if($isSuperAdmin || $user?->can('approve-procurement'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('procurement.orders.approve') ? 'active' : '' }}" href="{{ route('procurement.orders.approve') }}">
                    <i class="fa-solid fa-check-double"></i> Approve Orders
                    @if($pendingOrdersCount > 0)
                        <span class="badge bg-danger ms-1">{{ $pendingOrdersCount }}</span>
                    @endif
                </a>
            </li>
            @endif
            @if($canManageRequisitions)
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('procurement.requisitions') ? 'active' : '' }}" href="{{ route('procurement.requisitions') }}">
                    <i class="fa-solid fa-file-invoice"></i> Purchase Requisitions
                    @if($draftRequisitionsCount > 0)
                        <span class="badge bg-warning text-dark ms-1">{{ $draftRequisitionsCount }}</span>
                    @endif
                </a>
            </li>
            @endif
        </ul>
    </li>
    @endif

    <!-- My Contract Request - Available to any logged-in staff with employee record -->
    @if($hasEmployeeRecord)
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('hr.my-contract-request') ? 'active' : '' }}" href="{{ route('hr.my-contract-request') }}">
            <span class="nav-icon">
                <i class="fa-solid fa-file-contract"></i>
            </span>
            <span class="text">My Contract</span>
        </a>
    </li>
    @endif

    <!-- Workspace Chat -->
    @if($user)
    <li class="nav-item dropdown {{ request()->routeIs($chatRoutes) ? 'show' : '' }}">
        <a class="nav-link dropdown-toggle {{ request()->routeIs($chatRoutes) ? 'active' : '' }}" href="{{ route('chat.index') }}" role="button" data-bs-toggle="dropdown" aria-expanded="{{ request()->routeIs($chatRoutes) ? 'true' : 'false' }}">
            <span class="nav-icon">
                <i class="fa-regular fa-comments"></i>
            </span>
            <span class="text">Chat</span>
            @if($chatUnread > 0)
                <span class="badge bg-primary rounded-pill ms-auto">{{ $chatUnread > 99 ? '99+' : $chatUnread }}</span>
            @endif
        </a>
        <ul class="dropdown-menu flex-column {{ request()->routeIs($chatRoutes) ? 'show' : '' }}">
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('chat.index') ? 'active' : '' }}" href="{{ route('chat.index') }}"><i class="fa-regular fa-comments me-2"></i>Workspace</a>
            </li>
            @if($isSuperAdmin || $user->can('view-chat-analytics'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('chat.analytics') ? 'active' : '' }}" href="{{ route('chat.analytics') }}"><i class="fa-solid fa-chart-line me-2"></i>Analytics</a>
            </li>
            @endif
        </ul>
    </li>
    @endif

    <!-- Tickets & Tasks -->
    @if($user)
    <li class="nav-item dropdown {{ request()->routeIs($ticketRoutes) ? 'show' : '' }}">
        <a class="nav-link dropdown-toggle {{ request()->routeIs($ticketRoutes) ? 'active' : '' }}" href="{{ route('tickets.mine') }}" role="button" data-bs-toggle="dropdown" aria-expanded="{{ request()->routeIs($ticketRoutes) ? 'true' : 'false' }}">
            <span class="nav-icon">
                <i class="fa-solid fa-ticket"></i>
            </span>
            <span class="text">Tickets & Tasks</span>
            @if($ticketBadge > 0)
                <span class="badge bg-danger rounded-pill ms-auto">{{ $ticketBadge }}</span>
            @endif
        </a>
        <ul class="dropdown-menu flex-column {{ request()->routeIs($ticketRoutes) ? 'show' : '' }}">
            @if($isSuperAdmin || $user->can('create-tickets'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('tickets.create') ? 'active' : '' }}" href="{{ route('tickets.create') }}"><i class="fa-solid fa-plus me-2"></i>New Ticket</a>
            </li>
            @endif
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('tickets.mine') ? 'active' : '' }}" href="{{ route('tickets.mine') }}"><i class="fa-solid fa-inbox me-2"></i>My Tickets</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('tickets.assigned') ? 'active' : '' }}" href="{{ route('tickets.assigned') }}"><i class="fa-solid fa-user-check me-2"></i>Assigned to Me
                    @if($ticketBadge - $ticketQueueBadge > 0)<span class="badge bg-danger rounded-pill ms-1">{{ $ticketBadge - $ticketQueueBadge }}</span>@endif
                </a>
            </li>
            @if($canSuperviseTickets)
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('tickets.department') ? 'active' : '' }}" href="{{ route('tickets.department') }}?bucket=unassigned"><i class="fa-solid fa-sitemap me-2"></i>Department Tickets
                    @if($ticketQueueBadge > 0)<span class="badge bg-warning text-dark rounded-pill ms-1">{{ $ticketQueueBadge }}</span>@endif
                </a>
            </li>
            @endif
            @if($isSuperAdmin || $user->can('view-all-tickets'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('tickets.all') ? 'active' : '' }}" href="{{ route('tickets.all') }}"><i class="fa-solid fa-layer-group me-2"></i>All Tickets</a>
            </li>
            @endif
            @if($isSuperAdmin || $user->can('view-ticket-reports'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('tickets.analytics') ? 'active' : '' }}" href="{{ route('tickets.analytics') }}"><i class="fa-solid fa-chart-pie me-2"></i>Analytics</a>
            </li>
            @endif
            @if($isSuperAdmin || $user->can('manage-ticket-categories'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('tickets.categories') ? 'active' : '' }}" href="{{ route('tickets.categories') }}"><i class="fa-solid fa-tags me-2"></i>Categories</a>
            </li>
            @endif
        </ul>
    </li>
    @endif

    <!-- Engineering / Maintenance -->
    @if($user && \App\Services\Engineering\EngineeringNavigation::installed())
        @include('components.layouts.partials.navbar-engineering')
    @endif

    <!-- My Performance - Available to any logged-in staff with employee record -->
    @if($hasEmployeeRecord)
    <li class="nav-item dropdown {{ request()->routeIs($myPerformanceRoutes) ? 'show' : '' }}">
        <a class="nav-link dropdown-toggle {{ request()->routeIs($myPerformanceRoutes) ? 'active' : '' }}" href="{{ route('performance.overview') }}" role="button" data-bs-toggle="dropdown" aria-expanded="{{ request()->routeIs($myPerformanceRoutes) ? 'true' : 'false' }}">
            <span class="nav-icon">
                <i class="fa-solid fa-chart-line"></i>
            </span>
            <span class="text">My Performance</span>
        </a>
        <ul class="dropdown-menu flex-column {{ request()->routeIs($myPerformanceRoutes) ? 'show' : '' }}">
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('performance.overview') ? 'active' : '' }}" href="{{ route('performance.overview') }}"><i class="fa-solid fa-gauge-high me-2"></i>Overview</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('performance.myplanning') ? 'active' : '' }}" href="{{ route('performance.myplanning') }}"><i class="fa-solid fa-bullseye me-2"></i>My Planning</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('performance.myimplementation') ? 'active' : '' }}" href="{{ route('performance.myimplementation') }}"><i class="fa-solid fa-tasks me-2"></i>My Implementation</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('performance.myevaluation') ? 'active' : '' }}" href="{{ route('performance.myevaluation') }}"><i class="fa-solid fa-star me-2"></i>My Evaluation</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('performance.myduties') ? 'active' : '' }}" href="{{ route('performance.myduties') }}"><i class="fa-solid fa-clipboard-list me-2"></i>My Duties</a>
            </li>
            @unless($deptPlansInStaffPerformance)
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('performance.dept.plans') ? 'active' : '' }}" href="{{ route('performance.dept.plans') }}"><i class="fa-solid fa-sitemap me-2"></i>Department Plans</a>
            </li>
            @endunless
            @if($canVerifyImplementations)
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('performance.verify.implementations') ? 'active' : '' }}" href="{{ route('performance.verify.implementations') }}"><i class="fa-solid fa-list-check me-2"></i>Verify Implementations</a>
            </li>
            @endif
            @if($canApprovePerformance)
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('performance.approve.evaluations') ? 'active' : '' }}" href="{{ route('performance.approve.evaluations') }}"><i class="fa-solid fa-check-double me-2"></i>Approve Evaluations</a>
            </li>
            @endif
        </ul>
    </li>
    @endif

    @if($pendingVoteCount > 0)
    <style>
        @keyframes vote-blink { 0%, 100% { opacity: 1; transform: scale(1); } 50% { opacity: .25; transform: scale(.9); } }
        .vote-blink-badge { animation: vote-blink 1.2s ease-in-out infinite; }
        @media (prefers-reduced-motion: reduce) { .vote-blink-badge { animation: none; } }
    </style>
    @endif
    <!-- Employee of the Year: every staff member votes; HR/management manage and see results -->
    @if($canVoteStaffAward || $canManageStaffAward || $canViewStaffAwardResults)
    <li class="nav-item dropdown {{ request()->routeIs($staffAwardRoutes) ? 'show' : '' }}">
        <a class="nav-link dropdown-toggle {{ request()->routeIs($staffAwardRoutes) ? 'active' : '' }}" href="{{ route('staff-award.vote') }}" role="button" data-bs-toggle="dropdown" aria-expanded="{{ request()->routeIs($staffAwardRoutes) ? 'true' : 'false' }}">
            <span class="nav-icon">
                <i class="fa-solid fa-award"></i>
            </span>
            <span class="text">Vote Station</span>
            @if($pendingVoteCount > 0)
                <span class="badge bg-danger rounded-pill ms-auto vote-blink-badge" title="Voting is open — cast your vote">{{ $pendingVoteCount }}</span>
            @endif
        </a>
        <ul class="dropdown-menu flex-column {{ request()->routeIs($staffAwardRoutes) ? 'show' : '' }}">
            @if($canVoteStaffAward)
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('staff-award.vote') ? 'active' : '' }}" href="{{ route('staff-award.vote') }}"><i class="fa-solid fa-check-to-slot me-2"></i>Vote @if($pendingVoteCount > 0)<span class="badge bg-danger rounded-pill ms-1 vote-blink-badge">New</span>@endif</a>
            </li>
            @endif
            @if($canManageStaffAward)
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('staff-award.campaigns') ? 'active' : '' }}" href="{{ route('staff-award.campaigns') }}"><i class="fa-solid fa-sliders me-2"></i>Campaigns</a>
            </li>
            @endif
            @if($canViewStaffAwardResults)
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('staff-award.results') ? 'active' : '' }}" href="{{ route('staff-award.results') }}"><i class="fa-solid fa-ranking-star me-2"></i>Results</a>
            </li>
            @endif
        </ul>
    </li>
    @endif

    <!-- Human Resources Section Header -->
    @if($isSuperAdmin || $user?->canAny(['view-staff', 'manage-staff', 'view-attendance', 'manage-leave', 'view-payroll', 'manage-payroll', 'view-performance']))
    <li class="nav-item">
        <div class="nav-heading">Human Resource</div>
        <hr class="mx-5 nav-line mb-1" />
    </li>
    @endif

    <!-- Human Resources -->
    @if($isSuperAdmin || $user?->canAny(['view-staff', 'manage-staff', 'view-attendance', 'manage-leave']))
    <li class="nav-item dropdown {{ request()->routeIs($hrRoutes) ? 'show' : '' }}">
        <a class="nav-link dropdown-toggle {{ request()->routeIs($hrRoutes) ? 'active' : '' }}" href="{{ route('hr.index') }}" role="button" data-bs-toggle="dropdown" aria-expanded="{{ request()->routeIs($hrRoutes) ? 'true' : 'false' }}">
            <span class="nav-icon">
                <i class="fa-solid fa-user-group"></i>
            </span>
            <span class="text">Human Resources</span>
        </a>
        <ul class="dropdown-menu flex-column {{ request()->routeIs($hrRoutes) ? 'show' : '' }}">
            @if($isSuperAdmin || $user?->can('view-staff'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('hr.index') ? 'active' : '' }}" href="{{ route('hr.index') }}"><i class="fa-solid fa-sliders"></i> Overview</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('manage-staff'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs(['hr.stafflist', 'hr.addstaff', 'hr.staffdetails']) ? 'active' : '' }}" href="{{ route('hr.stafflist') }}"><i class="fa-solid fa-users"></i> Staff Registration</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('manage-leave'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('leave.leavemanagement') ? 'active' : '' }}" href="{{ route('leave.leavemanagement') }}"><i class="fa-solid fa-umbrella-beach"></i> Leave Management</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('view-attendance'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('fp.attendance') ? 'active' : '' }}" href="{{ route('fp.attendance') }}"><i class="fa-solid fa-clock"></i> Staff Check In/Out</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('hr.attendance.report') ? 'active' : '' }}" href="{{ route('hr.attendance.report') }}"><i class="fa-solid fa-chart-column"></i> Attendance Report</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('attendance.uploadcheckin') ? 'active' : '' }}" href="{{ route('attendance.uploadcheckin') }}"><i class="fa-solid fa-file-arrow-up"></i> Upload Check In Data</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('managefpusers') ? 'active' : '' }}" href="{{ route('managefpusers') }}"><i class="fa-solid fa-id-card"></i> Manage FP Users</a>
            </li>
            @if($isSuperAdmin || $user?->can('manage-fp-devices'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('fp.devices') ? 'active' : '' }}" href="{{ route('fp.devices') }}"><i class="fa-solid fa-desktop"></i> Manage FP Devices</a>
            </li>
            @endif
            @endif
            @if($isSuperAdmin || $user?->canAny(['view-loan', 'manage-loan']))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('loan.items') ? 'active' : '' }}" href="{{ route('loan.items') }}"><i class="fa-solid fa-list-ul"></i> Loan Types</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('loan.loanapproval') ? 'active' : '' }}" href="{{ route('loan.loanapproval') }}"><i class="fa-solid fa-check-double"></i> Loan Approval</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('loan.loanpayments') ? 'active' : '' }}" href="{{ route('loan.loanpayments') }}"><i class="fa-solid fa-money-bill-transfer"></i> Loan Payments</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->canAny(['manage-staff', 'approve-contract-requests']))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('hr.contract-requests') ? 'active' : '' }}" href="{{ route('hr.contract-requests') }}"><i class="fa-solid fa-file-signature"></i> Contract Requests</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('hr.certificates-of-service') ? 'active' : '' }}" href="{{ route('hr.certificates-of-service') }}"><i class="fa-solid fa-certificate"></i> Certificate of Service</a>
            </li>
            @endif
        </ul>
    </li>
    @endif

    <!-- Staff Payments -->
    @if($isSuperAdmin || $user?->canAny(['view-payroll', 'manage-payroll', 'generate-payroll']))
    <li class="nav-item dropdown {{ request()->routeIs($payrollRoutes) ? 'show' : '' }}">
        <a class="nav-link dropdown-toggle {{ request()->routeIs($payrollRoutes) ? 'active' : '' }}" href="{{ route('payrollgeneration') }}" role="button" data-bs-toggle="dropdown" aria-expanded="{{ request()->routeIs($payrollRoutes) ? 'true' : 'false' }}">
            <span class="nav-icon">
                <i class="fa-solid fa-money-bill"></i>
            </span>
            <span class="text">Staff Payments</span>
        </a>
        <ul class="dropdown-menu flex-column {{ request()->routeIs($payrollRoutes) ? 'show' : '' }}">
            @if($isSuperAdmin || $user?->can('generate-payroll'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('payrollgeneration') ? 'active' : '' }}" href="{{ route('payrollgeneration') }}"><i class="fa-solid fa-money-bill-wave"></i> Generate Payroll</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('manage-payroll'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('allowancepayment') ? 'active' : '' }}" href="{{ route('allowancepayment') }}"><i class="fa-solid fa-gift"></i> Allowance Payment</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('paymentreports') ? 'active' : '' }}" href="{{ route('paymentreports') }}"><i class="fa-solid fa-chart-bar"></i> Payments Report</a>
            </li>
            @endif
        </ul>
    </li>
    @endif

    <!-- Staff Performance -->
    @if($isSuperAdmin || $user?->canAny(['view-performance', 'manage-org-plans', 'manage-dept-plans', 'view-all-dept-plans', 'manage-employee-plans', 'assign-duties', 'view-all-duties', 'set-kpis']))
    <li class="nav-item dropdown {{ request()->routeIs($performanceRoutes) ? 'show' : '' }}">
        <a class="nav-link dropdown-toggle {{ request()->routeIs($performanceRoutes) ? 'active' : '' }}" href="{{ route('performance.org.plans') }}" role="button" data-bs-toggle="dropdown" aria-expanded="{{ request()->routeIs($performanceRoutes) ? 'true' : 'false' }}">
            <span class="nav-icon">
                <i class="fa-solid fa-chart-line"></i>
            </span>
            <span class="text">Staff Performance</span>
        </a>
        <ul class="dropdown-menu flex-column {{ request()->routeIs($performanceRoutes) ? 'show' : '' }}">
            @if($user && \App\Services\Performance\PerformanceDashboard::canView($user))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('performance.dashboard') ? 'active' : '' }}" href="{{ route('performance.dashboard') }}"><i class="fa-solid fa-gauge-high"></i> Performance Dashboard</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('manage-org-plans'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('performance.org.plans') ? 'active' : '' }}" href="{{ route('performance.org.plans') }}"><i class="fa-solid fa-building"></i> Organizational Plans</a>
            </li>
            @endif
            @if($deptPlansInStaffPerformance)
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('performance.dept.plans') ? 'active' : '' }}" href="{{ route('performance.dept.plans') }}"><i class="fa-solid fa-sitemap"></i> Department Plans</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('manage-employee-plans'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('performance.employee.plans') ? 'active' : '' }}" href="{{ route('performance.employee.plans') }}"><i class="fa-solid fa-user-check"></i> Employee Plans</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->canAny(['assign-duties', 'view-all-duties']))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('performance.assigned.duties') ? 'active' : '' }}" href="{{ route('performance.assigned.duties') }}"><i class="fa-solid fa-tasks"></i> Assigned Duties</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('set-kpis'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('performance.title.kpis') ? 'active' : '' }}" href="{{ route('performance.title.kpis') }}"><i class="fa-solid fa-id-badge"></i> Job Title KPIs</a>
            </li>
            @endif
        </ul>
    </li>
    @endif

    <!-- Management Section Header -->
    @if($isSuperAdmin || $user?->canAny(['view-contracts', 'manage-contracts', 'approve-requests', 'view-chop', 'manage-chop']))
    <li class="nav-item">
        <div class="nav-heading">Management</div>
        <hr class="mx-5 nav-line mb-1" />
    </li>
    @endif

    <!-- Institutional Contracts -->
    @if($isSuperAdmin || $user?->canAny(['view-contracts', 'manage-contracts']))
    <li class="nav-item dropdown {{ request()->routeIs($contractRoutes) ? 'show' : '' }}">
        <a class="nav-link dropdown-toggle {{ request()->routeIs($contractRoutes) ? 'active' : '' }}" href="{{ route('contracts.list') }}" role="button" data-bs-toggle="dropdown" aria-expanded="{{ request()->routeIs($contractRoutes) ? 'true' : 'false' }}">
            <span class="nav-icon">
                <i class="fa-solid fa-file-contract"></i>
            </span>
            <span class="text">Institutional Contracts</span>
        </a>
        <ul class="dropdown-menu flex-column {{ request()->routeIs($contractRoutes) ? 'show' : '' }}">
            @if($isSuperAdmin || $user?->can('view-contracts'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('contracts.list') ? 'active' : '' }}" href="{{ route('contracts.list') }}"><i class="fa-solid fa-list"></i> All Contracts</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('manage-contracts'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('contracts.create') ? 'active' : '' }}" href="{{ route('contracts.create') }}"><i class="fa-solid fa-plus-circle"></i> New Contract</a>
            </li>
            @endif
        </ul>
    </li>
    @endif

    <!-- CHOP Management -->
    @if($isSuperAdmin || $user?->canAny(['view-chop', 'manage-chop', 'manage-chop-budget-items']))
    <li class="nav-item dropdown {{ request()->routeIs($chopRoutes) ? 'show' : '' }}">
        <a class="nav-link dropdown-toggle {{ request()->routeIs($chopRoutes) ? 'active' : '' }}" href="{{ route('chop.budget.requests') }}" role="button" data-bs-toggle="dropdown" aria-expanded="{{ request()->routeIs($chopRoutes) ? 'true' : 'false' }}">
            <span class="nav-icon">
                <i class="fa-solid fa-file-invoice"></i>
            </span>
            <span class="text">CHOP Management</span>
        </a>
        <ul class="dropdown-menu flex-column {{ request()->routeIs($chopRoutes) ? 'show' : '' }}">
            @if($isSuperAdmin || $user?->can('view-chop'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('chop.budget.requests') ? 'active' : '' }}" href="{{ route('chop.budget.requests') }}"><i class="fa-solid fa-file-invoice-dollar"></i> My Budget Requests</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('chop.reporting') ? 'active' : '' }}" href="{{ route('chop.reporting') }}"><i class="fa-solid fa-file-alt"></i> My Activity Reports</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->canAny(['manage-chop', 'manage-chop-budget-items']))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('chop.budget.items') ? 'active' : '' }}" href="{{ route('chop.budget.items') }}"><i class="fa-solid fa-list-check"></i> Requested Items</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('manage-chop'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('chop.director.review') ? 'active' : '' }}" href="{{ route('chop.director.review') }}"><i class="fa-solid fa-clipboard-check"></i> Review Requests</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('chop.activities') ? 'active' : '' }}" href="{{ route('chop.activities') }}"><i class="fa-solid fa-plus-circle"></i> Plan CHOP Activities</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('chop.cost.analysis') ? 'active' : '' }}" href="{{ route('chop.cost.analysis') }}"><i class="fa-solid fa-chart-line"></i> Cost Analysis</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('chop.monitoring') ? 'active' : '' }}" href="{{ route('chop.monitoring') }}"><i class="fa-solid fa-calendar-check"></i> Monitoring & Evaluation</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('chop.settings') ? 'active' : '' }}" href="{{ route('chop.settings') }}"><i class="fa-solid fa-cog"></i> CHOP Setup</a>
            </li>
            @endif
        </ul>
    </li>
    @endif

    <!-- Setup & Configuration Section Header -->
    @if($isSuperAdmin || $user?->canAny(['manage-settings', 'manage-users', 'manage-roles', 'manage-permissions']))
    <li class="nav-item">
        <div class="nav-heading">Setup & Configuration</div>
        <hr class="mx-5 nav-line mb-1" />
    </li>
    @endif

    <!-- Setup & Config -->
    @if($isSuperAdmin || $user?->can('manage-settings'))
    <li class="nav-item dropdown {{ request()->routeIs($setupRoutes) ? 'show' : '' }}">
        <a class="nav-link dropdown-toggle {{ request()->routeIs($setupRoutes) ? 'active' : '' }}" href="{{ route('setup.index') }}" role="button" data-bs-toggle="dropdown" aria-expanded="{{ request()->routeIs($setupRoutes) ? 'true' : 'false' }}">
            <span class="nav-icon">
                <i class="fa-solid fa-cog"></i>
            </span>
            <span class="text">Setup & Config</span>
        </a>
        <ul class="dropdown-menu flex-column {{ request()->routeIs($setupRoutes) ? 'show' : '' }}">
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('setup.index') ? 'active' : '' }}" href="{{ route('setup.index') }}"><i class="fa-solid fa-sliders"></i> Setup</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('setup.location') ? 'active' : '' }}" href="{{ route('setup.location') }}"><i class="fa-solid fa-location-dot"></i> Location</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('setup.finances') ? 'active' : '' }}" href="{{ route('setup.finances') }}"><i class="fa-solid fa-money-bill"></i> Finance Setup</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('setup.vendors') ? 'active' : '' }}" href="{{ route('setup.vendors') }}"><i class="fa-solid fa-building"></i> Manage Vendors</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('setup.approvalconfig') ? 'active' : '' }}" href="{{ route('setup.approvalconfig') }}"><i class="fa-solid fa-clipboard-user"></i> Approval Configuration</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('setup.assetconfig') ? 'active' : '' }}" href="{{ route('setup.assetconfig') }}"><i class="fa-solid fa-boxes-stacked"></i> Asset Configuration</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('setup.product-categories') ? 'active' : '' }}" href="{{ route('setup.product-categories') }}"><i class="fa-solid fa-boxes-stacked"></i> Product Categories</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('setup.termination-reasons') ? 'active' : '' }}" href="{{ route('setup.termination-reasons') }}"><i class="fa-solid fa-door-open"></i> Termination Reasons</a>
            </li>
            @if($isSuperAdmin || $user?->can('manage-settings'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('setup.smsapis') ? 'active' : '' }}" href="{{ route('setup.smsapis') }}"><i class="fa-solid fa-phone"></i> SMS APIs</a>
            </li>
            @endif
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('setup.backuprecovery') ? 'active' : '' }}" href="{{ route('setup.backuprecovery') }}"><i class="fa-solid fa-file-arrow-up"></i> Backup & Recovery</a>
            </li>
        </ul>
    </li>
    @endif

    <!-- Users & Access -->
    @if($isSuperAdmin || $user?->canAny(['manage-users', 'manage-roles', 'manage-permissions']))
    <li class="nav-item dropdown {{ request()->routeIs($aclRoutes) ? 'show' : '' }}">
        <a class="nav-link dropdown-toggle {{ request()->routeIs($aclRoutes) ? 'active' : '' }}" href="{{ route('user.management') }}" role="button" data-bs-toggle="dropdown" aria-expanded="{{ request()->routeIs($aclRoutes) ? 'true' : 'false' }}">
            <span class="nav-icon">
                <i class="fa-solid fa-users-cog"></i>
            </span>
            <span class="text">Users & Access</span>
        </a>
        <ul class="dropdown-menu flex-column {{ request()->routeIs($aclRoutes) ? 'show' : '' }}">
            @if($isSuperAdmin || $user?->can('manage-users'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('user.management') ? 'active' : '' }}" href="{{ route('user.management') }}"><i class="fa-solid fa-users"></i> Users</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('manage-roles'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('acl.index') ? 'active' : '' }}" href="{{ route('acl.index') }}"><i class="fa-solid fa-user-shield"></i> Roles</a>
            </li>
            @endif
            @if($isSuperAdmin || $user?->can('manage-permissions'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('acl.permissions') ? 'active' : '' }}" href="{{ route('acl.permissions') }}"><i class="fa-solid fa-key"></i> Permissions</a>
            </li>
            @endif
        </ul>
    </li>
    @endif

    <!-- Audit Logs -->
    @if($isSuperAdmin || $user?->canAny(['view-audit-logs', 'manage-audit-logs']))
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs($auditRoutes) ? 'active' : '' }}" href="{{ route('audit-logs') }}">
            <span class="nav-icon">
                <i class="fa-solid fa-shield-alt"></i>
            </span>
            <span class="text">Audit Logs</span>
        </a>
    </li>
    @endif

    <!-- Application Logs -->
    @if($user?->can('viewLogViewer') && \Illuminate\Support\Facades\Route::has('log-viewer.index'))
    <li class="nav-item">
        <a class="nav-link" href="{{ route('log-viewer.index') }}" target="_blank" rel="noopener">
            <span class="nav-icon">
                <i class="fa-solid fa-file-lines"></i>
            </span>
            <span class="text">Application Logs</span>
        </a>
    </li>
    @endif
</ul>
