<?php

namespace App\Modules\Identity;

/** Every permission is checked on the server. Hiding a button is never the only protection. */
enum Permission: string
{
    case HqAccess = 'hq.access';
    case ContentView = 'content.view';
    case ContentEdit = 'content.edit';
    case ContentPublish = 'content.publish';
    case CatalogueView = 'catalogue.view';
    case CatalogueEdit = 'catalogue.edit';
    case ChecksEdit = 'checks.edit';
    case ChecksApprove = 'checks.approve';
    case LeadsView = 'leads.view';
    case LeadsEdit = 'leads.edit';
    case ProposalsEdit = 'proposals.edit';
    case ProposalsApprove = 'proposals.approve';
    case BillingView = 'billing.view';
    case BillingEdit = 'billing.edit';
    case ProposalsDraft = 'proposals.draft';
    case EngagementsView = 'engagements.view';
    case EngagementsWork = 'engagements.work';
    case EngagementsManage = 'engagements.manage';
    case ReferralsView = 'referrals.view';
    case ReferralsReview = 'referrals.review';
    case CommissionsView = 'commissions.view';
    case CommissionsPrepare = 'commissions.prepare';
    case CommissionsApprove = 'commissions.approve';
    case AgentsView = 'agents.view';
    case AgentsManage = 'agents.manage';
    case CampaignsView = 'campaigns.view';
    case CampaignsEdit = 'campaigns.edit';
    case CampaignsApprove = 'campaigns.approve';
    case WorkflowsView = 'workflows.view';
    case WorkflowsEdit = 'workflows.edit';
    case WorkflowsApprove = 'workflows.approve';
    case ReportsFounder = 'reports.founder';
    case ReportsSales = 'reports.sales';
    case ReportsMarketing = 'reports.marketing';
    case ReportsFinance = 'reports.finance';
    case ReportsDelivery = 'reports.delivery';
    case LeadsTransfer = 'leads.transfer';
    case MeetingsView = 'meetings.view';
    case MeetingsManage = 'meetings.manage';
    case PeopleManage = 'people.manage';
    case SettingsView = 'settings.view';
    case SettingsEdit = 'settings.edit';
    case IntegrationsManage = 'integrations.manage';
    case PrivacyManage = 'privacy.manage';
    case HealthView = 'health.view';
    case HistoryView = 'history.view';
    case HistoryMoney = 'history.money';

    public function label(): string
    {
        return match ($this) {
            self::HqAccess => 'Open HQ',
            self::ContentView => 'See website pages and articles',
            self::ContentEdit => 'Write and edit pages and articles',
            self::ContentPublish => 'Approve and publish',
            self::CatalogueView => 'See services and sectors',
            self::CatalogueEdit => 'Change services, prices and leads',
            self::ChecksEdit => 'Write free checks',
            self::ChecksApprove => 'Approve scoring',
            self::LeadsView => 'See clients and leads',
            self::LeadsEdit => 'Work on clients and leads',
            self::ProposalsEdit => 'Write and send proposals',
            self::ProposalsApprove => 'Approve proposals above the limits',
            self::BillingView => 'See proposals and invoices',
            self::BillingEdit => 'Send invoices and record money',
            self::ProposalsDraft => 'Help to write proposals they are asked about',
            self::EngagementsView => 'See all client work',
            self::EngagementsWork => 'Do the client work assigned to them',
            self::EngagementsManage => 'Change any client work and the work plans',
            self::ReferralsView => 'See referrals',
            self::ReferralsReview => 'Decide about referrals and pause links',
            self::CommissionsView => 'See commission and payouts',
            self::CommissionsPrepare => 'Approve commission lines and prepare payouts',
            self::CommissionsApprove => 'Approve a payout someone else prepared',
            self::AgentsView => 'See agents',
            self::AgentsManage => 'Approve, suspend and manage agents',
            self::CampaignsView => 'See campaigns and results',
            self::CampaignsEdit => 'Write campaigns',
            self::CampaignsApprove => 'Approve campaigns',
            self::WorkflowsView => 'See workflows',
            self::WorkflowsEdit => 'Build and test workflows',
            self::WorkflowsApprove => 'Switch workflows on and decide their open steps',
            self::ReportsFounder => 'See the founder report',
            self::ReportsSales => 'See the sales report',
            self::ReportsMarketing => 'See the marketing report',
            self::ReportsFinance => 'See the finance report',
            self::ReportsDelivery => 'See the client work report',
            self::LeadsTransfer => 'Import and download contacts',
            self::MeetingsView => 'Take meetings',
            self::MeetingsManage => 'Set everyone’s meeting times',
            self::PeopleManage => 'Invite people and change access',
            self::SettingsView => 'See business settings',
            self::SettingsEdit => 'Change and approve business settings',
            self::IntegrationsManage => 'Connect outside services',
            self::PrivacyManage => 'Answer requests about personal information',
            self::HealthView => 'See system health and download all data',
            self::HistoryView => 'See all history',
            self::HistoryMoney => 'See money history',
        };
    }
}
