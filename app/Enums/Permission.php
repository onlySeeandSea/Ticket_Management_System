<?php

namespace App\Enums;

/**
 * Every permission the application checks.
 *
 * Each case is registered as a Gate ability (AppServiceProvider::configureAuthorization)
 * and stored in the `permissions` table so administrators can change which
 * roles hold it. Run `php artisan helpdesk:sync-permissions` after adding a case.
 */
enum Permission: string
{
    // Tickets
    case TicketsCreate = 'tickets.create';
    case TicketsViewQueue = 'tickets.view_queue';
    case TicketsViewAll = 'tickets.view_all';
    case TicketsClaim = 'tickets.claim';
    case TicketsAssign = 'tickets.assign';
    case TicketsUpdateStatus = 'tickets.update_status';
    case TicketsResolve = 'tickets.resolve';
    case TicketsClose = 'tickets.close';
    case TicketsInternalNotes = 'tickets.internal_notes';
    case TicketsManagePriority = 'tickets.manage_priority';

    // Oversight
    case FeedbackView = 'feedback.view';
    case ReportsView = 'reports.view';
    case LoginSheetView = 'reports.login_sheet';
    case StaffMonitor = 'staff.monitor';

    // Administration
    case UsersManage = 'users.manage';
    case RolesManage = 'roles.manage';
    case DepartmentsManage = 'departments.manage';
    case CategoriesManage = 'categories.manage';
    case PrioritiesManage = 'priorities.manage';
    case SlaManage = 'sla.manage';
    case KnowledgeBaseManage = 'knowledge_base.manage';
    case FeedbackFormsManage = 'feedback_forms.manage';
    case AuditLogsView = 'audit_logs.view';
    case SettingsManage = 'settings.manage';
    case IntegrationsManage = 'integrations.manage';

    public function label(): string
    {
        return match ($this) {
            self::TicketsCreate => 'Create tickets',
            self::TicketsViewQueue => 'View the open ticket queue',
            self::TicketsViewAll => 'View all tickets',
            self::TicketsClaim => 'Claim unassigned tickets',
            self::TicketsAssign => 'Assign / transfer tickets',
            self::TicketsUpdateStatus => 'Update ticket status',
            self::TicketsResolve => 'Resolve tickets',
            self::TicketsClose => 'Close tickets',
            self::TicketsInternalNotes => 'Read and write internal notes',
            self::TicketsManagePriority => 'Change ticket priority / escalate',
            self::FeedbackView => 'Review requester feedback',
            self::ReportsView => 'View reports and analytics',
            self::LoginSheetView => "View and print the Clients' Login Sheet",
            self::StaffMonitor => 'Monitor staff workload',
            self::UsersManage => 'Manage user accounts',
            self::RolesManage => 'Manage roles and permissions',
            self::DepartmentsManage => 'Manage departments',
            self::CategoriesManage => 'Manage ticket categories',
            self::PrioritiesManage => 'Manage priority levels',
            self::SlaManage => 'Manage SLA targets',
            self::KnowledgeBaseManage => 'Manage knowledge base',
            self::FeedbackFormsManage => 'Manage feedback forms',
            self::AuditLogsView => 'View audit logs',
            self::SettingsManage => 'Manage system settings',
            self::IntegrationsManage => 'Manage integrations (Discord, etc.)',
        };
    }

    public function group(): string
    {
        return match (true) {
            str_starts_with($this->value, 'tickets.') => 'Tickets',
            in_array($this, [self::FeedbackView, self::ReportsView, self::LoginSheetView, self::StaffMonitor], true) => 'Oversight',
            default => 'Administration',
        };
    }

    /**
     * Permissions that must never be removed from the administrator role,
     * so the system cannot be locked out of its own configuration.
     *
     * @return list<self>
     */
    public static function protectedForAdmin(): array
    {
        return [self::UsersManage, self::RolesManage];
    }

    /**
     * Default permission set for each built-in role.
     *
     * @return list<self>
     */
    public static function defaultsFor(RoleSlug $role): array
    {
        $staff = [
            self::TicketsCreate,
            self::TicketsViewQueue,
            self::TicketsClaim,
            self::TicketsUpdateStatus,
            self::TicketsResolve,
            self::TicketsInternalNotes,
            self::LoginSheetView,
        ];

        $supervisor = [
            ...$staff,
            self::TicketsViewAll,
            self::TicketsAssign,
            self::TicketsClose,
            self::TicketsManagePriority,
            self::FeedbackView,
            self::ReportsView,
            self::StaffMonitor,
        ];

        return match ($role) {
            RoleSlug::Requester => [self::TicketsCreate],
            RoleSlug::MisStaff => $staff,
            RoleSlug::Supervisor => $supervisor,
            RoleSlug::Administrator => self::cases(),
        };
    }
}
