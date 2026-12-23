<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

/**
 * Permission catalogue. Grants per role live in RolesAndPermissionsSeeder.
 * Clinical content is intentionally absent: no role gets standing access to it (break-glass only, later phase).
 */
enum Permission: string
{
    case UsersView = 'users.view';
    case UsersSuspend = 'users.suspend';
    case ProfessionalsVerify = 'professionals.verify';
    case FinanceView = 'finance.view';
    case WithdrawalsApprove = 'withdrawals.approve';
    case CommissionPropose = 'commission.propose';
    case CommissionApprove = 'commission.approve';
    case ContentManage = 'content.manage';
    case ModerationManage = 'moderation.manage';
    case SettingsManage = 'settings.manage';
    case RolesManage = 'roles.manage';
    case AuditView = 'audit.view';
    case IncidentsReview = 'incidents.review';
    case SafetyResourcesManage = 'safety.resources_manage';
    case BreakGlassRequest = 'break_glass.request';
    case BreakGlassApprove = 'break_glass.approve';
    case SupportTickets = 'support.tickets';
    case RefundsManage = 'refunds.manage';
    case SettlementsRecord = 'settlements.record';
    case BookingsView = 'bookings.view';
}
