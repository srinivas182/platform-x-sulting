<?php

use App\Models\User;
use App\Modules\Agents\Http\AgentController;
use App\Modules\Agents\Http\AgentPortalController;
use App\Modules\Api\Http\OutsideController;
use App\Modules\Assistant\Http\ChatController;
use App\Modules\Assistant\Http\ReviewController;
use App\Modules\Audit\HistoryController;
use App\Modules\Billing\Http\ClientBillingController;
use App\Modules\Billing\Http\InvoiceController;
use App\Modules\Billing\Http\ProposalController;
use App\Modules\Booking\Http\BookingController;
use App\Modules\Booking\Http\MeetingController;
use App\Modules\Campaigns\Http\CampaignController;
use App\Modules\Catalogue\Http\CatalogueController;
use App\Modules\Checks\Http\CheckAdminController;
use App\Modules\Checks\Http\CheckController;
use App\Modules\Commissions\Http\CommissionController;
use App\Modules\Commissions\Http\EarningsController;
use App\Modules\Crm\Http\ClientController;
use App\Modules\Crm\Http\LeadController;
use App\Modules\Crm\Http\TransferController;
use App\Modules\Engagements\Http\PortalController;
use App\Modules\Engagements\Http\WorkController;
use App\Modules\Enquiries\Http\EnquiryController;
use App\Modules\Enquiries\Http\RememberSource;
use App\Modules\Health\Http\HealthController;
use App\Modules\Hq\GuideController;
use App\Modules\Hq\TodayController;
use App\Modules\Identity\Http\InvitationController;
use App\Modules\Identity\Http\PeopleController;
use App\Modules\Identity\Http\TwoStepController;
use App\Modules\Integrations\Http\IntegrationController;
use App\Modules\Messaging\Http\MessageController;
use App\Modules\Privacy\Http\AskController;
use App\Modules\Privacy\Http\PrivacyController;
use App\Modules\Reports\Http\ReportController;
use App\Modules\Settings\Http\SettingsController;
use App\Modules\Sharing\CardImage;
use App\Modules\Sharing\Http\ShareController;
use App\Modules\Sharing\Http\ShareLibraryController;
use App\Modules\Sharing\Http\SharePortalController;
use App\Modules\Website\Http\CountView;
use App\Modules\Website\Http\LibraryController;
use App\Modules\Website\Http\PageController;
use App\Modules\Website\Http\QuickPage;
use App\Modules\Website\Http\SiteController;
use App\Modules\Workflows\Http\WorkflowController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware([CountView::class, RememberSource::class])->group(function (): void {
    Route::middleware(QuickPage::class)->group(function (): void {
        Route::get('/', [SiteController::class, 'page'])->name('home');
        Route::get('services', [SiteController::class, 'services']);
        Route::get('services/{slug}', [SiteController::class, 'service']);
        Route::get('sectors', [SiteController::class, 'sectors']);
        Route::get('sectors/{slug}', [SiteController::class, 'sector']);
        Route::get('insights', [SiteController::class, 'insights']);
        Route::get('insights/{slug}', [SiteController::class, 'article']);
        Route::get('contact', [SiteController::class, 'contact']);
    });
    Route::get('checks', [CheckController::class, 'index'])->name('checks');
    Route::get('checks/{slug}', [CheckController::class, 'show']);
    Route::get('book', [BookingController::class, 'show'])->name('book');
    Route::get('results/{token}', [CheckController::class, 'result'])->name('result');
});
Route::get('s/{code}/{card}/{size}.png', [ShareController::class, 'picture'])->whereNumber('card')->whereIn('size', array_keys(CardImage::SIZES))->middleware('throttle:120,1')->name('share.picture');
Route::get('s/{code}/{card?}', [ShareController::class, 'open'])->whereNumber('card')->name('share.open');
Route::post('s/keep', [ShareController::class, 'keep'])->middleware('throttle:forms');
Route::get('cards/{card}.png', [ShareController::class, 'preview'])->whereNumber('card')->middleware('throttle:120,1')->name('share.preview');
Route::get('agents/apply', [AgentController::class, 'apply']);
Route::post('agents/apply', [AgentController::class, 'applied'])->middleware('throttle:forms');
Route::get('refer/join', [ShareController::class, 'join']);
Route::post('refer/join', [ShareController::class, 'ask'])->middleware('throttle:forms');
Route::post('enquiry', [EnquiryController::class, 'store'])->middleware('throttle:forms');
Route::get('checks/{slug}/sample.pdf', [CheckController::class, 'sample'])->middleware('throttle:checks');
Route::post('checks/{slug}', [CheckController::class, 'finish'])->middleware('throttle:checks');
Route::post('checks/{slug}/reached', [CheckController::class, 'reached'])->middleware('throttle:steps');
Route::post('results/{token}', [CheckController::class, 'claim'])->middleware('throttle:forms');
Route::get('results/{token}/report.pdf', [CheckController::class, 'report'])->middleware('throttle:checks');
Route::post('book', [BookingController::class, 'store'])->middleware('throttle:forms');
Route::get('bookings/{token}', [BookingController::class, 'manage'])->name('booking');
Route::post('bookings/{token}/move', [BookingController::class, 'move'])->middleware('throttle:forms');
Route::post('bookings/{token}/cancel', [BookingController::class, 'cancel'])->middleware('throttle:forms');
Route::get('bookings/{token}/meeting.ics', [BookingController::class, 'calendar']);
Route::get('proposals/{token}', [ClientBillingController::class, 'proposal'])->name('client.proposal');
Route::get('proposals/{token}/copy.pdf', [ClientBillingController::class, 'proposalPdf'])->middleware('throttle:checks');
Route::get('invoices/{token}', [ClientBillingController::class, 'invoice'])->name('client.invoice');
Route::get('invoices/{token}/copy.pdf', [ClientBillingController::class, 'invoicePdf'])->middleware('throttle:checks');
Route::get('invoices/{token}/back', [ClientBillingController::class, 'back'])->middleware('throttle:checks');
Route::middleware('throttle:forms')->group(function (): void {
    Route::post('proposals/{token}/accept', [ClientBillingController::class, 'accept']);
    Route::post('proposals/{token}/decline', [ClientBillingController::class, 'decline']);
    Route::post('proposals/{token}/comment', [ClientBillingController::class, 'comment']);
    Route::post('invoices/{token}/pay', [ClientBillingController::class, 'pay']);
    Route::post('invoices/{token}/proof', [ClientBillingController::class, 'proof']);
});
Route::get('chat', [ChatController::class, 'site'])->middleware('throttle:60,1');
Route::post('chat', [ChatController::class, 'say'])->middleware('throttle:chat');
Route::post('chat/person', [ChatController::class, 'person'])->middleware('throttle:forms');
Route::post('chat/messages/{message}', [ChatController::class, 'helped'])->middleware('throttle:60,1');
Route::get('go/{token}', [MessageController::class, 'go'])->where('token', '[A-Za-z0-9]{40}');
Route::get('stop/{token}', [MessageController::class, 'stopPage'])->where('token', '[A-Za-z0-9]{40}');
Route::post('stop/{token}', [MessageController::class, 'stop'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1');
Route::get('webhooks/whatsapp', [MessageController::class, 'hello'])->middleware('throttle:30,1');
Route::post('webhooks/whatsapp', [MessageController::class, 'notice'])->middleware('throttle:600,1');
Route::post('webhooks/paystack', [ClientBillingController::class, 'notice'])->middleware('throttle:120,1');
Route::get('privacy-request', [AskController::class, 'show']);
Route::post('privacy-request', [AskController::class, 'store'])->middleware('throttle:forms');
Route::middleware('throttle:30,1')->where(['token' => '[A-Za-z0-9]{48}'])->group(function (): void {
    Route::get('privacy-request/{token}', [AskController::class, 'status']);
    Route::post('privacy-request/{token}', [AskController::class, 'confirm']);
    Route::get('privacy-request/{token}/copy.{type}', [AskController::class, 'copy'])->whereIn('type', ['pdf', 'json']);
});
Route::get('sitemap.xml', [SiteController::class, 'sitemap']);
Route::get('robots.txt', [SiteController::class, 'robots']);

Route::middleware(['guest', 'throttle:20,1'])->group(function (): void {
    Route::get('invitation/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('invitation/{token}', [InvitationController::class, 'accept'])->name('invitation.accept');
});

Route::get('home', fn (Request $r) => redirect($r->user() instanceof User ? $r->user()->home() : '/'))->middleware('auth')->name('start');

Route::middleware(['auth', 'password.confirm'])->group(function (): void {
    Route::get('two-step', [TwoStepController::class, 'show'])->name('two-step.setup');
    Route::post('two-step', [TwoStepController::class, 'confirm'])->middleware('throttle:6,1')->name('two-step.confirm');
    Route::post('two-step/codes', [TwoStepController::class, 'newCodes'])->name('two-step.codes');
});

Route::middleware(['auth', 'guest.portal'])->prefix('portal')->name('portal.')->group(function (): void {
    Route::get('/', [PortalController::class, 'index'])->name('home');
    Route::get('account', fn () => Inertia::render('portal/account'))->name('account');
    Route::get('guide', [GuideController::class, 'guest'])->name('guide');
    Route::middleware('role:client,affiliate,agent')->group(function (): void {
        Route::get('earnings', [EarningsController::class, 'show'])->name('earnings');
        Route::post('earnings/bank', [EarningsController::class, 'payee'])->middleware('throttle:10,1')->name('earnings.bank');
        Route::post('earnings/{commission}', [EarningsController::class, 'ask'])->whereNumber('commission')->middleware('throttle:30,1')->name('earnings.ask');
        Route::get('statements/{item}', [EarningsController::class, 'statement'])->name('statement');
    });
    Route::middleware('role:agent')->prefix('agent')->group(function (): void {
        Route::get('/', [AgentPortalController::class, 'index'])->name('agent');
        Route::post('lesson', [AgentPortalController::class, 'lesson'])->name('agent.lesson');
        Route::post('leads', [AgentPortalController::class, 'add'])->middleware('throttle:30,1')->name('agent.add');
        Route::get('leads/{lead}', [AgentPortalController::class, 'show'])->name('agent.lead');
        Route::post('leads/{lead}/log', [AgentPortalController::class, 'log'])->name('agent.log');
        Route::put('leads/{lead}/stage', [AgentPortalController::class, 'stage'])->name('agent.stage');
        Route::put('leads/{lead}/tasks/{task}', [AgentPortalController::class, 'done'])->name('agent.done');
        Route::post('leads/{lead}/proposal', [AgentPortalController::class, 'proposal'])->name('agent.proposal');
    });
    Route::middleware('role:client,affiliate,agent')->group(function (): void {
        Route::get('share', [SharePortalController::class, 'show'])->name('share');
        Route::put('share', [SharePortalController::class, 'save'])->name('share.save');
        Route::post('share/terms', [SharePortalController::class, 'accept'])->name('share.terms');
        Route::post('share/referrals/{referral}', [SharePortalController::class, 'declare'])->name('share.declare');
    });
    Route::get('{engagement}', [PortalController::class, 'show'])->whereNumber('engagement')->name('show');
    Route::get('{engagement}/papers/{paper}', [PortalController::class, 'file'])->name('file');
    Route::get('{engagement}/values/{value}/proof', [PortalController::class, 'valueFile'])->name('value-file');
    Route::middleware('throttle:60,1')->group(function (): void {
        Route::post('{engagement}/items/{item}', [PortalController::class, 'item'])->name('item');
        Route::post('{engagement}/values/{value}', [PortalController::class, 'value'])->name('value');
        Route::post('{engagement}/messages', [PortalController::class, 'message'])->name('message');
        Route::post('{engagement}/papers', [PortalController::class, 'paper'])->name('paper');
        Route::post('{engagement}/feedback/{feedback}', [PortalController::class, 'feedback'])->name('feedback');
        Route::post('{engagement}/story', [PortalController::class, 'story'])->name('story');
    });
});

Route::middleware(['auth', 'staff'])->prefix('hq')->name('hq.')->group(function (): void {
    Route::get('/', TodayController::class)->middleware('allow:hq.access')->name('today');
    Route::get('account', fn () => Inertia::render('hq/account'))->middleware('allow:hq.access')->name('account');

    Route::middleware('allow:people.manage')->group(function (): void {
        Route::get('people', [PeopleController::class, 'index'])->name('people');
        Route::post('people/invite', [PeopleController::class, 'invite'])->middleware('throttle:30,1')->name('people.invite');
        Route::put('people/{user}', [PeopleController::class, 'update'])->name('people.update');
        Route::post('people/{user}/suspend', [PeopleController::class, 'suspend'])->name('people.suspend');
        Route::post('people/{user}/restore', [PeopleController::class, 'restore'])->name('people.restore');
        Route::post('invitations/{invitation}/resend', [PeopleController::class, 'resend'])->middleware('throttle:30,1')->name('invitations.resend');
        Route::delete('invitations/{invitation}', [PeopleController::class, 'withdraw'])->name('invitations.withdraw');
    });

    Route::middleware('allow:leads.view')->group(function (): void {
        Route::get('leads', [LeadController::class, 'index'])->name('leads');
        Route::get('leads/{lead}', [LeadController::class, 'show'])->name('leads.show');
        Route::get('files/{activity}', [LeadController::class, 'file'])->name('files');
        Route::get('clients', [ClientController::class, 'index'])->name('clients');
        Route::get('clients/companies/{company}', [ClientController::class, 'company'])->name('companies.show');
        Route::get('clients/people/{person}', [ClientController::class, 'person'])->name('people-list.show');
    });
    Route::middleware('allow:leads.edit')->group(function (): void {
        Route::post('leads', [LeadController::class, 'store'])->name('leads.store');
        Route::put('leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
        Route::put('leads/{lead}/stage', [LeadController::class, 'stage'])->name('leads.stage');
        Route::post('leads/{lead}/log', [LeadController::class, 'log'])->name('leads.log');
        Route::post('leads/{lead}/tasks', [LeadController::class, 'task'])->name('leads.task');
        Route::post('leads/{lead}/files', [LeadController::class, 'upload'])->name('leads.upload');
        Route::put('tasks/{activity}', [LeadController::class, 'done'])->name('tasks.done');
        Route::put('clients/companies/{company}', [ClientController::class, 'saveCompany'])->name('companies.save');
        Route::put('clients/people/{person}', [ClientController::class, 'savePerson'])->name('people-list.save');
        Route::get('duplicates', [ClientController::class, 'duplicates'])->name('duplicates');
        Route::post('duplicates/merge', [ClientController::class, 'merge'])->name('duplicates.merge');
        Route::post('duplicates/different', [ClientController::class, 'different'])->name('duplicates.different');
        Route::post('duplicates/{id}/undo', [ClientController::class, 'undo'])->whereNumber('id')->name('duplicates.undo');
    });
    Route::middleware('allow:billing.view,proposals.draft')->group(function (): void {
        Route::get('proposals', [ProposalController::class, 'index'])->name('proposals');
        Route::get('proposals/{proposal}', [ProposalController::class, 'show'])->whereNumber('proposal')->name('proposals.show');
        Route::get('proposals/{proposal}/copy', [ProposalController::class, 'pdf'])->name('proposals.pdf');
    });
    Route::put('proposals/{proposal}', [ProposalController::class, 'save'])->middleware('allow:proposals.edit,proposals.draft')->name('proposals.save');
    Route::middleware('allow:billing.view')->group(function (): void {
        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('invoices/{invoice}/copy', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    });
    Route::middleware('allow:proposals.edit')->group(function (): void {
        Route::post('leads/{lead}/proposals', [ProposalController::class, 'store'])->name('proposals.store');
        Route::put('proposals/{proposal}/helper', [ProposalController::class, 'helper'])->name('proposals.helper');
        Route::post('proposals/{proposal}/send', [ProposalController::class, 'send'])->name('proposals.send');
        Route::post('proposals/{proposal}/reopen', [ProposalController::class, 'reopen'])->name('proposals.reopen');
        Route::post('proposals/{proposal}/reply', [ProposalController::class, 'reply'])->name('proposals.reply');
    });
    Route::middleware('allow:proposals.approve')->group(function (): void {
        Route::post('proposals/{proposal}/decide', [ProposalController::class, 'decide'])->name('proposals.decide');
        Route::get('proposal-templates', [ProposalController::class, 'templates'])->name('proposals.templates');
        Route::put('proposal-templates/{template}', [ProposalController::class, 'saveTemplate'])->name('proposals.templates.save');
    });
    Route::middleware('allow:billing.edit')->group(function (): void {
        Route::post('leads/{lead}/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
        Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
        Route::post('invoices/{invoice}/pay', [InvoiceController::class, 'pay'])->name('invoices.pay');
        Route::post('invoices/{invoice}/refund', [InvoiceController::class, 'refund'])->name('invoices.refund');
        Route::post('invoices/{invoice}/credit', [InvoiceController::class, 'credit'])->name('invoices.credit');
        Route::post('invoices/{invoice}/remind', [InvoiceController::class, 'remind'])->name('invoices.remind');
        Route::put('payments/{payment}', [InvoiceController::class, 'proof'])->name('payments.proof');
        Route::get('payments/{payment}/proof', [InvoiceController::class, 'proofFile'])->name('payments.file');
        Route::get('accounting', [InvoiceController::class, 'accounting'])->name('accounting');
        Route::post('accounting', [InvoiceController::class, 'accountingFile'])->name('accounting.file');
    });
    Route::middleware('allow:engagements.view,engagements.work')->group(function (): void {
        Route::get('engagements', [WorkController::class, 'index'])->name('work');
        Route::get('engagements/{engagement}', [WorkController::class, 'show'])->whereNumber('engagement')->name('work.show');
        Route::get('engagements/{engagement}/client-view', [WorkController::class, 'preview'])->name('work.preview');
        Route::get('engagements/{engagement}/papers/{paper}', [WorkController::class, 'file'])->name('work.file');
        Route::get('engagements/{engagement}/values/{value}/proof', [WorkController::class, 'valueFile'])->name('work.value-file');
    });
    Route::middleware('allow:engagements.work')->prefix('engagements/{engagement}')->name('work.')->group(function (): void {
        Route::put('/', [WorkController::class, 'update'])->name('update');
        Route::post('stage', [WorkController::class, 'stage'])->name('stage');
        Route::post('next-service', [WorkController::class, 'suggest'])->name('suggest');
        Route::post('items/{item?}', [WorkController::class, 'item'])->name('item');
        Route::put('items/{item}', [WorkController::class, 'done'])->name('done');
        Route::delete('items/{item}', [WorkController::class, 'dropItem'])->name('item.drop');
        Route::post('papers', [WorkController::class, 'paper'])->name('paper');
        Route::put('papers/{paper}', [WorkController::class, 'paperStep'])->name('paper.step');
        Route::post('values/{value?}', [WorkController::class, 'value'])->name('value');
        Route::post('values/{value}/result', [WorkController::class, 'result'])->name('value.result');
        Route::delete('values/{value}', [WorkController::class, 'dropValue'])->name('value.drop');
        Route::post('messages', [WorkController::class, 'message'])->name('message');
        Route::post('people', [WorkController::class, 'add'])->middleware('throttle:30,1')->name('people.add');
        Route::delete('people/{member}', [WorkController::class, 'remove'])->name('people.remove');
        Route::post('story', [WorkController::class, 'story'])->name('story');
    });
    Route::middleware('allow:engagements.manage')->group(function (): void {
        Route::get('work-plans', [WorkController::class, 'templates'])->name('work.templates');
        Route::put('work-plans/{template}', [WorkController::class, 'saveTemplate'])->name('work.templates.save');
    });
    Route::middleware('allow:content.view')->group(function (): void {
        Route::get('share', [ShareLibraryController::class, 'index'])->name('share');
        Route::get('share/{card}', [ShareLibraryController::class, 'show'])->whereNumber('card')->name('share.show');
    });
    Route::middleware('allow:content.edit')->group(function (): void {
        Route::post('share', [ShareLibraryController::class, 'store'])->name('share.store');
        Route::put('share/{card}', [ShareLibraryController::class, 'save'])->whereNumber('card')->name('share.save');
        Route::post('share/{card}/step', [ShareLibraryController::class, 'step'])->name('share.step');
    });
    Route::post('share/approve', [ShareLibraryController::class, 'approveAll'])->middleware('allow:content.publish')->name('share.approve');
    Route::get('referrals', [ShareLibraryController::class, 'referrals'])->middleware('allow:referrals.view')->name('referrals');
    Route::middleware('allow:referrals.review')->group(function (): void {
        Route::put('referrals/{referral}', [ShareLibraryController::class, 'decide'])->name('referrals.decide');
        Route::put('share-links/{link}', [ShareLibraryController::class, 'pause'])->name('share.pause');
    });
    Route::middleware('allow:settings.edit')->group(function (): void {
        Route::get('share-terms', [ShareLibraryController::class, 'terms'])->name('share.terms');
        Route::post('share-terms', [ShareLibraryController::class, 'publish'])->name('share.terms.publish');
    });
    Route::post('clients/people/{person}/share', [ShareLibraryController::class, 'invite'])->middleware(['allow:leads.edit', 'throttle:30,1'])->name('share.invite');
    Route::middleware('allow:commissions.view')->group(function (): void {
        Route::get('commissions', [CommissionController::class, 'index'])->name('commissions');
        Route::get('payouts', [CommissionController::class, 'payouts'])->name('payouts');
        Route::get('payouts/{payout}', [CommissionController::class, 'payout'])->name('payouts.show');
        Route::get('statements/{item}', [CommissionController::class, 'statement'])->name('statements');
    });
    Route::middleware('allow:commissions.prepare')->group(function (): void {
        Route::post('commissions/approve', [CommissionController::class, 'approve'])->name('commissions.approve');
        Route::put('commissions/{commission}', [CommissionController::class, 'hold'])->name('commissions.hold');
        Route::post('commissions/{commission}/notes', [CommissionController::class, 'answer'])->name('commissions.answer');
        Route::post('payouts', [CommissionController::class, 'prepare'])->name('payouts.prepare');
        Route::post('payouts/{payout}/cancel', [CommissionController::class, 'cancel'])->name('payouts.cancel');
        Route::get('payouts/{payout}/bank-file', [CommissionController::class, 'file'])->name('payouts.file');
        Route::put('payouts/{payout}/items/{item}', [CommissionController::class, 'result'])->name('payouts.result');
        Route::put('payouts/{payout}/paid', [CommissionController::class, 'allPaid'])->name('payouts.paid');
        Route::put('payees/{payee}', [CommissionController::class, 'payee'])->name('payees.check');
    });
    Route::post('payouts/{payout}/approve', [CommissionController::class, 'decide'])->middleware('allow:commissions.approve')->name('payouts.approve');
    Route::middleware('allow:agents.view')->group(function (): void {
        Route::get('agents', [AgentController::class, 'index'])->name('agents');
        Route::get('agents/{agent}', [AgentController::class, 'show'])->name('agents.show');
    });
    Route::middleware('allow:agents.manage')->prefix('agents/{agent}')->name('agents.')->group(function (): void {
        Route::post('checks', [AgentController::class, 'checks'])->name('checks');
        Route::post('contract', [AgentController::class, 'contract'])->name('contract');
        Route::get('contract', [AgentController::class, 'contractFile'])->name('contract.file');
        Route::post('train', [AgentController::class, 'train'])->name('train');
        Route::post('approve', [AgentController::class, 'approve'])->name('approve');
        Route::post('decline', [AgentController::class, 'decline'])->name('decline');
        Route::post('suspend', [AgentController::class, 'suspend'])->name('suspend');
        Route::put('target', [AgentController::class, 'target'])->name('target');
    });
    Route::put('agent-claims/{claim}', [AgentController::class, 'claim'])->middleware('allow:agents.manage')->name('agents.claim');
    Route::put('leads/{lead}/agent', [AgentController::class, 'assign'])->middleware('allow:leads.edit')->name('leads.agent');
    Route::get('ask', [ChatController::class, 'desk'])->middleware('allow:hq.access')->name('ask');
    Route::post('ask', [ChatController::class, 'ask'])->middleware(['allow:hq.access', 'throttle:30,1'])->name('ask.say');
    Route::middleware('allow:content.edit')->group(function (): void {
        Route::get('assistant', [ReviewController::class, 'index'])->name('assistant');
        Route::post('assistant/answers', [ReviewController::class, 'save'])->name('assistant.write');
        Route::put('assistant/answers/{answer}', [ReviewController::class, 'save'])->name('assistant.change');
        Route::post('assistant/messages/{message}/fine', [ReviewController::class, 'fine'])->name('assistant.fine');
    });
    Route::post('assistant/answers/{answer}/approve', [ReviewController::class, 'approve'])->middleware('allow:content.publish')->name('assistant.approve');
    Route::delete('assistant/answers/{answer}', [ReviewController::class, 'remove'])->middleware('allow:content.publish')->name('assistant.remove');
    Route::middleware('allow:hq.access')->group(function (): void {
        // Each report has its own permission. The controller checks it for every report and every number.
        Route::get('reports', [ReportController::class, 'index'])->name('reports');
        Route::get('reports.csv', [ReportController::class, 'csv'])->name('reports.csv');
        Route::get('reports.pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
        Route::put('reports/mail', [ReportController::class, 'mail'])->name('reports.mail');
        Route::get('reports/{key}', [ReportController::class, 'show'])->name('reports.show');
    });
    Route::middleware('allow:privacy.manage')->group(function (): void {
        Route::get('privacy', [PrivacyController::class, 'index'])->name('privacy');
        Route::post('privacy', [PrivacyController::class, 'store'])->name('privacy.store');
        Route::get('privacy/{ask}', [PrivacyController::class, 'show'])->whereNumber('ask')->name('privacy.show');
        Route::get('privacy/{ask}/copy.{type}', [PrivacyController::class, 'copy'])->whereNumber('ask')->whereIn('type', ['pdf', 'json'])->name('privacy.copy');
        Route::post('privacy/{ask}/finish', [PrivacyController::class, 'finish'])->whereNumber('ask')->name('privacy.finish');
        Route::post('privacy/{ask}/erase', [PrivacyController::class, 'erase'])->whereNumber('ask')->middleware('throttle:10,1')->name('privacy.erase');
    });
    Route::middleware('allow:health.view')->prefix('health')->name('health')->group(function (): void {
        Route::get('/', [HealthController::class, 'index']);
        Route::post('failed/{id}', [HealthController::class, 'again'])->whereUuid('id')->name('.again');
        Route::delete('failed/{id}', [HealthController::class, 'drop'])->whereUuid('id')->name('.drop');
        Route::post('export', [HealthController::class, 'export'])->middleware('throttle:5,1')->name('.export');
        Route::get('export', [HealthController::class, 'download'])->name('.download');
    });
    Route::get('guide', [GuideController::class, 'staff'])->middleware('allow:hq.access')->name('guide');
    Route::post('costs', [ReportController::class, 'cost'])->middleware('allow:billing.edit')->name('costs');
    Route::middleware('allow:campaigns.view')->group(function (): void {
        Route::get('campaigns', [CampaignController::class, 'index'])->name('campaigns');
        Route::get('campaigns/{campaign}', [CampaignController::class, 'show'])->name('campaigns.show');
    });
    Route::middleware('allow:campaigns.edit')->group(function (): void {
        Route::post('campaigns', [CampaignController::class, 'create'])->name('campaigns.create');
        Route::post('campaigns/templates', [CampaignController::class, 'templates'])->name('campaigns.templates');
        Route::put('campaigns/{campaign}', [CampaignController::class, 'save'])->name('campaigns.save');
        Route::post('campaigns/{campaign}/test', [CampaignController::class, 'test'])->middleware('throttle:10,1')->name('campaigns.test');
        Route::post('campaigns/{campaign}/ask', [CampaignController::class, 'ask'])->name('campaigns.ask');
        Route::post('campaigns/{campaign}/back', [CampaignController::class, 'back'])->name('campaigns.back');
        Route::post('campaigns/{campaign}/stop', [CampaignController::class, 'stop'])->name('campaigns.stop');
        Route::post('campaigns/{campaign}/copy', [CampaignController::class, 'copy'])->name('campaigns.copy');
        Route::delete('campaigns/{campaign}', [CampaignController::class, 'remove'])->name('campaigns.remove');
    });
    Route::middleware('allow:workflows.view')->group(function (): void {
        Route::get('workflows', [WorkflowController::class, 'index'])->name('workflows');
        Route::get('workflows/{workflow}', [WorkflowController::class, 'show'])->name('workflows.show');
    });
    Route::middleware('allow:workflows.edit')->group(function (): void {
        Route::post('workflows', [WorkflowController::class, 'create'])->middleware('throttle:20,1')->name('workflows.create');
        Route::put('workflows/{workflow}', [WorkflowController::class, 'save'])->name('workflows.save');
        Route::post('workflows/{workflow}/test', [WorkflowController::class, 'trial'])->name('workflows.test');
        Route::post('workflows/{workflow}/on', [WorkflowController::class, 'on'])->name('workflows.on');
        Route::post('workflows/{workflow}/off', [WorkflowController::class, 'off'])->name('workflows.off');
        Route::delete('workflows/{workflow}', [WorkflowController::class, 'remove'])->name('workflows.remove');
    });
    Route::middleware('allow:workflows.approve')->group(function (): void {
        Route::post('workflow-runs/{run}/decide', [WorkflowController::class, 'decide'])->name('workflows.decide');
        Route::post('workflow-runs/{run}/again', [WorkflowController::class, 'again'])->name('workflows.again');
    });
    Route::middleware('allow:leads.transfer')->group(function (): void {
        Route::get('transfer', [TransferController::class, 'index'])->name('transfer');
        Route::post('transfer/preview', [TransferController::class, 'preview'])->name('transfer.preview');
        Route::post('transfer/import', [TransferController::class, 'import'])->name('transfer.import');
        Route::get('transfer/export', [TransferController::class, 'export'])->name('transfer.export');
    });

    Route::middleware('allow:meetings.view')->group(function (): void {
        Route::get('meetings', [MeetingController::class, 'index'])->name('meetings');
        Route::put('meetings/{booking}', [MeetingController::class, 'outcome'])->name('meetings.outcome');
        Route::post('meetings/{booking}/cancel', [MeetingController::class, 'cancel'])->name('meetings.cancel');
        Route::get('meeting-times/{user?}', [MeetingController::class, 'times'])->name('times');
        Route::put('meeting-times/{user}', [MeetingController::class, 'saveTimes'])->name('times.save');
    });

    Route::middleware('allow:content.view')->group(function (): void {
        Route::get('website', [PageController::class, 'index'])->name('website');
        Route::get('website/{page}/preview', [PageController::class, 'preview'])->name('website.preview');
        Route::get('library', [LibraryController::class, 'index'])->name('library');
    });
    Route::middleware('allow:content.edit')->group(function (): void {
        Route::post('website', [PageController::class, 'create'])->name('website.create');
        Route::get('website/{page}', [PageController::class, 'edit'])->name('website.edit');
        Route::put('website/{page}', [PageController::class, 'save'])->name('website.save');
        Route::post('website/{page}/review', [PageController::class, 'askReview'])->name('website.review');
        Route::post('website/{page}/restore/{version}', [PageController::class, 'restore'])->name('website.restore');
        Route::post('library', [LibraryController::class, 'create'])->name('library.create');
        Route::get('library/{article}', [LibraryController::class, 'edit'])->name('library.edit');
        Route::put('library/{article}', [LibraryController::class, 'update'])->name('library.update');
    });
    Route::middleware('allow:content.publish')->group(function (): void {
        Route::post('website/{page}/publish', [PageController::class, 'publish'])->name('website.publish');
        Route::delete('website/{page}/schedule', [PageController::class, 'unschedule'])->name('website.unschedule');
        Route::delete('website/{page}', [PageController::class, 'destroy'])->name('website.destroy');
        Route::post('library/{article}/publish', [LibraryController::class, 'publish'])->name('library.publish');
        Route::post('library/{article}/unpublish', [LibraryController::class, 'unpublish'])->name('library.unpublish');
    });
    Route::get('checks', [CheckAdminController::class, 'index'])->middleware('allow:catalogue.view')->name('checks');
    Route::middleware('allow:checks.edit')->group(function (): void {
        Route::get('checks/{check}', [CheckAdminController::class, 'edit'])->name('checks.edit');
        Route::put('checks/{check}', [CheckAdminController::class, 'save'])->name('checks.save');
        Route::post('checks/{check}/try', [CheckAdminController::class, 'try'])->name('checks.try');
    });
    Route::post('checks/{check}/approve', [CheckAdminController::class, 'approve'])->middleware('allow:checks.approve')->name('checks.approve');
    Route::get('services', [CatalogueController::class, 'index'])->middleware('allow:catalogue.view')->name('services');
    Route::middleware('allow:catalogue.edit')->group(function (): void {
        Route::put('services/{service}', [CatalogueController::class, 'update'])->name('services.update');
        Route::post('services/{service}/live', [CatalogueController::class, 'live'])->name('services.live');
        Route::post('partners', [CatalogueController::class, 'savePartner'])->name('partners.create');
        Route::put('partners/{partner}', [CatalogueController::class, 'savePartner'])->name('partners.update');
    });

    Route::get('settings', [SettingsController::class, 'index'])->middleware('allow:settings.view')->name('settings');
    Route::put('settings/{key}', [SettingsController::class, 'update'])->middleware('allow:settings.edit')->name('settings.update');

    Route::middleware(['allow:integrations.manage'])->group(function (): void {
        Route::get('outside', [OutsideController::class, 'index'])->name('outside');
        Route::get('outside/guide', [OutsideController::class, 'guide'])->name('outside.guide');
        Route::post('outside/keys', [OutsideController::class, 'addKey'])->middleware('throttle:10,1')->name('outside.keys.add');
        Route::delete('outside/keys/{key}', [OutsideController::class, 'endKey'])->name('outside.keys.end');
        Route::post('outside/hooks', [OutsideController::class, 'addHook'])->middleware('throttle:10,1')->name('outside.hooks.add');
        Route::post('outside/hooks/{hook}/test', [OutsideController::class, 'tryHook'])->middleware('throttle:10,1')->name('outside.hooks.test');
        Route::put('outside/hooks/{hook}', [OutsideController::class, 'pauseHook'])->name('outside.hooks.pause');
        Route::delete('outside/hooks/{hook}', [OutsideController::class, 'deleteHook'])->name('outside.hooks.delete');
        Route::post('outside/deliveries/{delivery}', [OutsideController::class, 'again'])->middleware('throttle:20,1')->name('outside.again');
        Route::get('integrations', [IntegrationController::class, 'index'])->name('integrations');
        Route::put('integrations/{provider}', [IntegrationController::class, 'save'])->middleware('throttle:10,1')->name('integrations.save');
        Route::post('integrations/{provider}/test', [IntegrationController::class, 'test'])->middleware('throttle:10,1')->name('integrations.test');
        Route::delete('integrations/{provider}', [IntegrationController::class, 'disconnect'])->name('integrations.disconnect');
    });

    Route::middleware('allow:history.view,history.money')->group(function (): void {
        Route::get('history', [HistoryController::class, 'index'])->name('history');
        Route::get('history/export', [HistoryController::class, 'export'])->middleware('throttle:10,1')->name('history.export');
    });
});

// Pages made in HQ. Last, so they can never take the address of something above.
Route::get('{slug}', [SiteController::class, 'page'])->where('slug', '(?!home$)[a-z0-9-]+')->middleware([CountView::class, RememberSource::class, QuickPage::class])->name('site.page');
