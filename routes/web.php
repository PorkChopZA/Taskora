<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountPasswordController;
use App\Http\Controllers\Admin\BillingController as AdminBillingController;
use App\Http\Controllers\Admin\ClientController;
use App\Http\Controllers\Admin\ClientInvitationController;
use App\Http\Controllers\Admin\ClientSuspensionController;
use App\Http\Controllers\Admin\IncomingCardsController as AdminIncomingCardsController;
use App\Http\Controllers\Admin\PlanController as AdminPlanController;
use App\Http\Controllers\Admin\SupportTicketController as AdminSupportTicketController;
use App\Http\Controllers\AuthenticatedSessionController;
use App\Http\Controllers\CardShortcutController;
use App\Http\Controllers\Client\BoardAdminController;
use App\Http\Controllers\Client\BoardArchiveController;
use App\Http\Controllers\Client\BoardController;
use App\Http\Controllers\Client\BoardMemberController;
use App\Http\Controllers\Client\CalendarController;
use App\Http\Controllers\Client\CardArchiveController;
use App\Http\Controllers\Client\CardAssigneeController;
use App\Http\Controllers\Client\CardAttachmentController;
use App\Http\Controllers\Client\CardChecklistTemplateController;
use App\Http\Controllers\Client\CardCommentController;
use App\Http\Controllers\Client\CardCommentRequestController;
use App\Http\Controllers\Client\CardController;
use App\Http\Controllers\Client\CardFollowerController;
use App\Http\Controllers\Client\CardLabelController;
use App\Http\Controllers\Client\CardMoveController;
use App\Http\Controllers\Client\CardPanelController;
use App\Http\Controllers\Client\CardPriorityController;
use App\Http\Controllers\Client\ChecklistItemController;
use App\Http\Controllers\Client\ChecklistItemMoveController;
use App\Http\Controllers\Client\ChecklistTemplateController;
use App\Http\Controllers\Client\HomeController;
use App\Http\Controllers\Client\IncomingCardsController;
use App\Http\Controllers\Client\InvitationController;
use App\Http\Controllers\Client\LabelController;
use App\Http\Controllers\Client\MemberController;
use App\Http\Controllers\Client\MemberTwoFactorController;
use App\Http\Controllers\Client\MyTasksController;
use App\Http\Controllers\Client\PlanController;
use App\Http\Controllers\Client\PlanKeepController;
use App\Http\Controllers\Client\ReportController;
use App\Http\Controllers\Client\ReportViewerController;
use App\Http\Controllers\Client\SupportTicketController;
use App\Http\Controllers\Client\SwimlaneArchiveController;
use App\Http\Controllers\Client\SwimlaneColourController;
use App\Http\Controllers\Client\SwimlaneController;
use App\Http\Controllers\Client\SwimlaneMoveController;
use App\Http\Controllers\CommentRequestPageController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InvitationAcceptanceController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\NewPasswordController;
use App\Http\Controllers\PasswordResetLinkController;
use App\Http\Controllers\PayFastNotificationController;
use App\Http\Controllers\RegisteredUserController;
use App\Http\Controllers\TwoFactorChallengeController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Middleware\EnsureClientIsWritable;
use App\Http\Middleware\SetCurrentClient;
use Illuminate\Support\Facades\Route;

// The landing page is the front page; sign-in and sign-up are linked from it (ADR-35).
Route::middleware('guest')->group(function () {
    Route::get('/', LandingPageController::class)->name('home');
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:5,60')->name('register.store');

    // Password reset (ADR-9). Laravel's reset email links to the route named password.reset.
    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.store');

    // The second step of signing in (ADR-37). The controller limits wrong codes per user and IP.
    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:20,1')->name('two-factor.challenge.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Your own account (ADR-9, ADR-10).
    Route::get('/account', [AccountController::class, 'edit'])->name('account.edit');
    Route::put('/account', [AccountController::class, 'update'])->name('account.update');
    Route::put('/account/password', [AccountPasswordController::class, 'update'])->middleware('throttle:6,1')->name('account.password.update');

    // Your own two-factor sign-in (ADR-37). EnsureTwoFactorIsEnabled keeps these open to users who must set it up.
    Route::get('/account/two-factor', [TwoFactorController::class, 'show'])->name('account.two-factor.show');
    Route::middleware('throttle:6,1')->group(function () {
        Route::post('/account/two-factor', [TwoFactorController::class, 'store'])->name('account.two-factor.store');
        Route::put('/account/two-factor', [TwoFactorController::class, 'confirm'])->name('account.two-factor.confirm');
        Route::post('/account/two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('account.two-factor.recovery-codes');
        Route::delete('/account/two-factor', [TwoFactorController::class, 'destroy'])->name('account.two-factor.destroy');
    });
});

// Emailed invitation links (ADR-6): open to guests and signed-in users. Accepting is rate-limited.
Route::get('/invitations/{token}', [InvitationAcceptanceController::class, 'show'])->name('invitations.show');
Route::post('/invitations/{token}', [InvitationAcceptanceController::class, 'store'])->middleware('throttle:10,1')->name('invitations.accept');

// Platform administration (plan Phase 1): platform administrators only (ADR-6).
Route::middleware(['auth', 'can:manage-clients'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('clients', ClientController::class)->except(['show', 'destroy'])->whereUuid('client');
    // The dashboard's incoming cards and activity charts on their own, for app.js to swap in when a filter changes.
    Route::get('/incoming-cards', AdminIncomingCardsController::class)->name('incoming-cards');

    // Support tickets from every client (ADR-31). {supportTicket} is the ticket's 6-digit number.
    Route::get('/support', [AdminSupportTicketController::class, 'index'])->name('support.index');
    Route::get('/support/{supportTicket}', [AdminSupportTicketController::class, 'show'])->whereNumber('supportTicket')->name('support.show');
    Route::middleware('throttle:30,1')->whereNumber('supportTicket')->group(function () {
        Route::post('/support/{supportTicket}/comments', [AdminSupportTicketController::class, 'comment'])->name('support.comment');
        Route::post('/support/{supportTicket}/status', [AdminSupportTicketController::class, 'status'])->name('support.status');
        Route::post('/support/{supportTicket}/assignee', [AdminSupportTicketController::class, 'assign'])->name('support.assign');
        Route::patch('/support/{supportTicket}', [AdminSupportTicketController::class, 'classify'])->name('support.classify');
    });
    // Plans and every client's plan (ADR-33).
    Route::get('/plans', [AdminPlanController::class, 'index'])->name('plans.index');
    Route::patch('/plans/{plan}', [AdminPlanController::class, 'update'])->whereUuid('plan')->name('plans.update');
    Route::get('/billing', [AdminBillingController::class, 'index'])->name('billing.index');
    Route::put('/clients/{client}/plan', [AdminBillingController::class, 'update'])->whereUuid('client')->name('clients.plan.update');
    // Let an over-limit client change what it keeps before its 30 days are up (ADR-34).
    Route::delete('/clients/{client}/plan/keep-wait', [AdminBillingController::class, 'allowNewNomination'])->whereUuid('client')->name('clients.plan.keep-wait.destroy');
    Route::post('/clients/{client}/suspension', [ClientSuspensionController::class, 'store'])->whereUuid('client')->name('clients.suspension.store');
    Route::delete('/clients/{client}/suspension', [ClientSuspensionController::class, 'destroy'])->whereUuid('client')->name('clients.suspension.destroy');
    Route::post('/clients/{client}/invitations', [ClientInvitationController::class, 'store'])->whereUuid('client')->name('clients.invitations.store');
    Route::delete('/clients/{client}/invitations/{invitation}', [ClientInvitationController::class, 'destroy'])->whereUuid(['client', 'invitation'])->scopeBindings()->name('clients.invitations.destroy');
});

// Outside comment requests (ADR-38): the emailed link's 40-character token is the key, so no sign-in. Rate-limited per IP.
Route::get('/request/{token}', [CommentRequestPageController::class, 'show'])->where('token', '[0-9a-f]{40}')->middleware('throttle:30,1')->name('comment-requests.show');
Route::post('/request/{token}', [CommentRequestPageController::class, 'store'])->where('token', '[0-9a-f]{40}')->middleware('throttle:5,1')->name('comment-requests.store');

// PayFast's notifications about subscriptions (ADR-33): no sign-in or CSRF token; PayFast::refusalReason checks them.
Route::post('/payfast/notify', PayFastNotificationController::class)->middleware('throttle:60,1')->name('payfast.notify');

// Card ID shortcut (ADR-27): /{8-digit Card ID} goes to the card's page. Before the client pages, which
// can't clash because client slugs may not be all digits.
Route::get('/{card}', CardShortcutController::class)->middleware('auth')->where('card', '\d{8}')->name('cards.go');

// Client pages (ADR-5): /{client-slug}/... Registered last, so fixed paths above always win.
// SetCurrentClient answers 404 to non-members and shows the suspended page to a suspended client's members.
Route::middleware(['auth', SetCurrentClient::class, EnsureClientIsWritable::class])
    ->prefix('{client:slug}')
    ->where(['client' => '[a-z0-9]+(?:-[a-z0-9]+)*'])
    ->whereUuid(['membership', 'invitation', 'board', 'admin', 'member', 'swimlane', 'assignee', 'follower', 'comment', 'label', 'checklistItem', 'checklistTemplate', 'attachment', 'commentRequest'])
    // A card is addressed by its 8-digit Card ID, or by its UUID in older links (ADR-18).
    ->where(['card' => '\d{8}|[\da-fA-F]{8}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{12}'])
    ->scopeBindings()
    ->name('client.')
    ->group(function () {
        Route::get('/', HomeController::class)->name('home');
        // The Overview's incoming cards chart on its own, for app.js to swap in when a filter changes (ADR-24).
        Route::get('/incoming-cards', IncomingCardsController::class)->name('incoming-cards');
        Route::get('/my-tasks', MyTasksController::class)->name('my-tasks');
        Route::get('/calendar', CalendarController::class)->name('calendar');

        // Reports (ADR-32): client and platform administrators, and members given the report (gate view-report).
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show');
        Route::get('/reports/{report}/download', [ReportController::class, 'download'])->name('reports.download');

        // Support tickets to the platform administrators (ADR-31). Open while the client is suspended
        // (SetCurrentClient). {supportTicket} is the ticket's 6-digit number, found through the client's tickets.
        Route::get('/support', [SupportTicketController::class, 'index'])->name('support.index');
        Route::post('/support', [SupportTicketController::class, 'store'])->middleware('throttle:10,60')->name('support.store');
        Route::get('/support/{supportTicket}', [SupportTicketController::class, 'show'])->whereNumber('supportTicket')->name('support.show');
        Route::post('/support/{supportTicket}/comments', [SupportTicketController::class, 'comment'])->whereNumber('supportTicket')->middleware('throttle:30,1')->name('support.comment');
        // The card drawer on its own, opened by app.js over the current page. {card} via the client's cards.
        Route::get('/cards/{card}/panel', CardPanelController::class)->name('cards.panel');

        // Boards (plan Phase 3): members see the boards they have access to (ADR-30); creating, settings and
        // archiving are limited by BoardPolicy (ADR-17).
        Route::resource('boards', BoardController::class)->except(['create', 'destroy']);
        Route::post('/boards/{board}/archive', [BoardArchiveController::class, 'store'])->name('boards.archive');
        Route::delete('/boards/{board}/archive', [BoardArchiveController::class, 'destroy'])->name('boards.restore');

        // Board administrators (ADR-17): client administrators choose them. {admin} via the board's admins.
        Route::post('/boards/{board}/admins', [BoardAdminController::class, 'store'])->name('boards.admins.store');
        Route::delete('/boards/{board}/admins/{admin}', [BoardAdminController::class, 'destroy'])->name('boards.admins.destroy');

        // Board access (ADR-30): client administrators choose which members see each board. {member} via the
        // board's members.
        Route::post('/boards/{board}/members', [BoardMemberController::class, 'store'])->name('boards.members.store');
        Route::delete('/boards/{board}/members/{member}', [BoardMemberController::class, 'destroy'])->name('boards.members.destroy');

        // Swimlanes and cards (plan Phase 4). Swimlanes, labels and archiving cards need
        // BoardPolicy::manageStructure (ADR-17); other card changes need updateContents. Neither on archived boards.
        Route::post('/boards/{board}/swimlanes', [SwimlaneController::class, 'store'])->name('boards.swimlanes.store');
        Route::patch('/boards/{board}/swimlanes/{swimlane}', [SwimlaneController::class, 'update'])->name('boards.swimlanes.update');
        Route::put('/boards/{board}/swimlane-colours', SwimlaneColourController::class)->name('boards.swimlane-colours.update');
        Route::patch('/boards/{board}/swimlanes/{swimlane}/move', SwimlaneMoveController::class)->name('boards.swimlanes.move');
        Route::post('/boards/{board}/swimlanes/{swimlane}/archive', [SwimlaneArchiveController::class, 'store'])->name('boards.swimlanes.archive');
        Route::delete('/boards/{board}/swimlanes/{swimlane}/archive', [SwimlaneArchiveController::class, 'destroy'])->name('boards.swimlanes.restore');
        Route::post('/boards/{board}/swimlanes/{swimlane}/cards', [CardController::class, 'store'])->name('boards.swimlanes.cards.store');
        Route::get('/boards/{board}/cards/{card}', [CardController::class, 'show'])->name('boards.cards.show');
        Route::patch('/boards/{board}/cards/{card}', [CardController::class, 'update'])->name('boards.cards.update');
        Route::patch('/boards/{board}/cards/{card}/move', CardMoveController::class)->name('boards.cards.move');
        Route::put('/boards/{board}/cards/{card}/priority', [CardPriorityController::class, 'update'])->name('boards.cards.priority.update');
        Route::post('/boards/{board}/cards/{card}/archive', [CardArchiveController::class, 'store'])->name('boards.cards.archive');
        Route::delete('/boards/{board}/cards/{card}/archive', [CardArchiveController::class, 'destroy'])->name('boards.cards.restore');

        // Assignees (plan Phase 8, ADR-11). {assignee} is looked up through the card's assignees.
        Route::post('/boards/{board}/cards/{card}/assignees', [CardAssigneeController::class, 'store'])->name('boards.cards.assignees.store');
        Route::delete('/boards/{board}/cards/{card}/assignees/{assignee}', [CardAssigneeController::class, 'destroy'])->name('boards.cards.assignees.destroy');

        // Followers (ADR-26): anyone who sees the board follows for themselves; adding others needs updateContents.
        // {follower} is looked up through the card's followers.
        Route::post('/boards/{board}/cards/{card}/followers', [CardFollowerController::class, 'store'])->name('boards.cards.followers.store');
        Route::delete('/boards/{board}/cards/{card}/followers/{follower}', [CardFollowerController::class, 'destroy'])->name('boards.cards.followers.destroy');

        // Comments (plan Phase 9, ADR-12). {comment} is looked up through the card's comments.
        Route::post('/boards/{board}/cards/{card}/comments', [CardCommentController::class, 'store'])->name('boards.cards.comments.store');
        Route::patch('/boards/{board}/cards/{card}/comments/{comment}', [CardCommentController::class, 'update'])->name('boards.cards.comments.update');
        Route::delete('/boards/{board}/cards/{card}/comments/{comment}', [CardCommentController::class, 'destroy'])->name('boards.cards.comments.destroy');

        // Outside comment requests (ADR-38): anyone who can change the card asks; the sender and board administrators
        // revoke. {commentRequest} is looked up through the card's requests.
        Route::post('/boards/{board}/cards/{card}/comment-requests', [CardCommentRequestController::class, 'store'])->middleware('throttle:10,60')->name('boards.cards.comment-requests.store');
        Route::delete('/boards/{board}/cards/{card}/comment-requests/{commentRequest}', [CardCommentRequestController::class, 'destroy'])->name('boards.cards.comment-requests.destroy');

        // Attachments (ADR-36): on plans with file_uploads. {attachment} is looked up through the card's attachments.
        Route::post('/boards/{board}/cards/{card}/attachments', [CardAttachmentController::class, 'store'])->middleware('throttle:30,1')->name('boards.cards.attachments.store');
        Route::get('/boards/{board}/cards/{card}/attachments/{attachment}', [CardAttachmentController::class, 'show'])->name('boards.cards.attachments.show');
        Route::delete('/boards/{board}/cards/{card}/attachments/{attachment}', [CardAttachmentController::class, 'destroy'])->name('boards.cards.attachments.destroy');

        // Labels and checklists (plan Phase 10, ADR-13). {label} via the board, {checklistItem} via the card.
        Route::post('/boards/{board}/labels', [LabelController::class, 'store'])->name('boards.labels.store');
        Route::patch('/boards/{board}/labels/{label}', [LabelController::class, 'update'])->name('boards.labels.update');
        Route::delete('/boards/{board}/labels/{label}', [LabelController::class, 'destroy'])->name('boards.labels.destroy');
        Route::put('/boards/{board}/cards/{card}/labels', [CardLabelController::class, 'update'])->name('boards.cards.labels.update');
        Route::post('/boards/{board}/cards/{card}/checklist', [ChecklistItemController::class, 'store'])->name('boards.cards.checklist.store');
        Route::patch('/boards/{board}/cards/{card}/checklist/{checklistItem}', [ChecklistItemController::class, 'update'])->name('boards.cards.checklist.update');
        Route::delete('/boards/{board}/cards/{card}/checklist/{checklistItem}', [ChecklistItemController::class, 'destroy'])->name('boards.cards.checklist.destroy');
        Route::patch('/boards/{board}/cards/{card}/checklist/{checklistItem}/move', ChecklistItemMoveController::class)->name('boards.cards.checklist.move');
        // Checklist templates (ADR-19): anyone who can change the card adds one; client administrators manage them.
        Route::post('/boards/{board}/cards/{card}/checklist-template', CardChecklistTemplateController::class)->name('boards.cards.checklist-template.store');
        Route::resource('checklist-templates', ChecklistTemplateController::class)
            ->except(['create', 'show'])
            ->parameters(['checklist-templates' => 'checklistTemplate'])
            ->middleware('can:manage-checklist-templates,client');

        Route::middleware('can:manage-members,client')->group(function () {
            Route::get('/members', [MemberController::class, 'index'])->name('members.index');
            Route::patch('/members/{membership}', [MemberController::class, 'update'])->name('members.update');
            Route::delete('/members/{membership}', [MemberController::class, 'destroy'])->name('members.destroy');
            Route::put('/members/{membership}/reports', [ReportViewerController::class, 'update'])->name('members.reports.update');
            // Two-factor sign-in (ADR-37): require it of everyone, and reset a member's (gate reset-two-factor).
            Route::put('/members/two-factor', [MemberTwoFactorController::class, 'update'])->name('members.two-factor.update');
            Route::delete('/members/{membership}/two-factor', [MemberTwoFactorController::class, 'destroy'])->middleware('throttle:10,1')->name('members.two-factor.destroy');

            // The client's plan (ADR-33). Open while read-only (EnsureClientIsWritable), so the plan can be paid.
            Route::get('/plan', [PlanController::class, 'show'])->name('plan.show');
            Route::post('/plan/checkout', [PlanController::class, 'checkout'])->middleware('throttle:10,1')->name('plan.checkout');
            Route::get('/plan/return', [PlanController::class, 'paid'])->name('plan.return');
            Route::get('/plan/cancelled', [PlanController::class, 'abandoned'])->name('plan.cancelled');
            Route::put('/plan/members', [PlanController::class, 'members'])->name('plan.members');
            // Choosing which boards and members an over-limit client keeps (ADR-34). Open while read-only.
            Route::get('/plan/keep', [PlanKeepController::class, 'show'])->name('plan.keep');
            Route::put('/plan/keep', [PlanKeepController::class, 'update'])->name('plan.keep.update');
            Route::delete('/plan', [PlanController::class, 'cancel'])->name('plan.cancel');
            Route::post('/invitations', [InvitationController::class, 'store'])->name('invitations.store');
            Route::post('/invitations/{invitation}/resend', [InvitationController::class, 'resend'])->name('invitations.resend');
            Route::delete('/invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');
        });
    });
