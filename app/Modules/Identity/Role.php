<?php

namespace App\Modules\Identity;

/** The nine roles agreed in SRS section 2. */
enum Role: string
{
    case Admin = 'admin';
    case Marketing = 'marketing';
    case Sales = 'sales';
    case Finance = 'finance';
    case Consultant = 'consultant';
    case Partner = 'partner';
    case Agent = 'agent';
    case Affiliate = 'affiliate';
    case Client = 'client';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'HQ administrator',
            default => ucfirst($this->value),
        };
    }

    public function summary(): string
    {
        return match ($this) {
            self::Admin => 'Runs the platform and approves what matters',
            self::Marketing => 'Website, share cards and campaigns',
            self::Sales => 'Leads, meetings and proposals',
            self::Finance => 'Invoices, payments and preparing commission',
            self::Consultant => 'Delivers the work assigned to them',
            self::Partner => 'Specialist work on assigned engagements only',
            self::Agent => 'Finds and closes their own clients',
            self::Affiliate => 'Shares links and sees their own earnings',
            self::Client => 'Sees their own company only',
        };
    }

    /** Staff work in HQ. Everyone else gets their own portal. */
    public function isStaff(): bool
    {
        return in_array($this, self::staff(), true);
    }

    /** @return list<self> */
    public static function staff(): array
    {
        return [self::Admin, self::Marketing, self::Sales, self::Finance, self::Consultant];
    }

    /** @return list<Permission> */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => Permission::cases(),
            self::Marketing => [Permission::HqAccess, Permission::ContentView, Permission::ContentEdit, Permission::CatalogueView, Permission::LeadsView, Permission::CampaignsView, Permission::CampaignsEdit, Permission::WorkflowsView, Permission::WorkflowsEdit, Permission::ReportsMarketing],
            self::Sales => [Permission::HqAccess, Permission::ContentView, Permission::CatalogueView, Permission::LeadsView, Permission::LeadsEdit, Permission::MeetingsView, Permission::ProposalsEdit, Permission::BillingView, Permission::EngagementsView, Permission::ReferralsView, Permission::AgentsView, Permission::CampaignsView, Permission::WorkflowsView, Permission::WorkflowsEdit, Permission::ReportsSales],
            self::Finance => [Permission::HqAccess, Permission::CatalogueView, Permission::LeadsView, Permission::SettingsView, Permission::HistoryMoney, Permission::BillingView, Permission::BillingEdit, Permission::EngagementsView, Permission::ReferralsView, Permission::ReferralsReview, Permission::CommissionsView, Permission::CommissionsPrepare, Permission::ReportsFinance, Permission::ReportsDelivery],
            self::Consultant => [Permission::HqAccess, Permission::CatalogueView, Permission::ChecksEdit, Permission::ChecksApprove, Permission::MeetingsView, Permission::ProposalsDraft, Permission::EngagementsWork],
            self::Partner, self::Agent, self::Affiliate, self::Client => [],
        };
    }
}
