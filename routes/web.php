<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Agent\AgentRunCancelController;
use App\Http\Controllers\Web\Agent\AgentRunStartController;
use App\Http\Controllers\Web\Agent\AgentRunStreamController;
use App\Http\Controllers\Web\AssistantController;
use App\Http\Controllers\Web\Auth\EmailVerificationConfirmController;
use App\Http\Controllers\Web\Auth\ForgotPasswordController;
use App\Http\Controllers\Web\Auth\LoginController;
use App\Http\Controllers\Web\Auth\LogoutController;
use App\Http\Controllers\Web\Auth\RegisterController;
use App\Http\Controllers\Web\Auth\ResetPasswordController;
use App\Http\Controllers\Web\Auth\VerifyEmailController;
use App\Http\Controllers\Web\ConversationController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\Invoicing\AdvanceTaxDocumentController;
use App\Http\Controllers\Web\Invoicing\ClientController;
use App\Http\Controllers\Web\Invoicing\CompanyController;
use App\Http\Controllers\Web\Invoicing\InvoiceCancellationController;
use App\Http\Controllers\Web\Invoicing\InvoiceController;
use App\Http\Controllers\Web\Invoicing\InvoiceCreditNoteController;
use App\Http\Controllers\Web\Invoicing\InvoiceEmailController;
use App\Http\Controllers\Web\Invoicing\InvoicePaymentController;
use App\Http\Controllers\Web\Invoicing\InvoicePaymentRefundController;
use App\Http\Controllers\Web\Invoicing\InvoiceProformaController;
use App\Http\Controllers\Web\Invoicing\ProjectController;
use App\Http\Controllers\Web\Settings\SettingsController;
use App\Http\Middleware\EnsureInertiaUserIsAuthenticated;
use App\Models\User;
use Illuminate\Routing\Router;
use Thinkycz\LaravelCore\Support\Resolver;

Resolver::resolveRouteRegistrar()->get('/', static function () {
    if (User::auth() instanceof User) {
        return Resolver::resolveRedirector()->to('/dashboard');
    }

    return Resolver::resolveRedirector()->to('/login');
});

Resolver::resolveRouteRegistrar()
    ->middleware('guest:users')
    ->group(static function (Router $router): void {
        $router->get('login', [LoginController::class, 'create']);
        $router->post('login', [LoginController::class, 'store']);
        $router->get('register', [RegisterController::class, 'create']);
        $router->post('register', [RegisterController::class, 'store']);
        $router->get('forgot-password', [ForgotPasswordController::class, 'create']);
        $router->post('forgot-password', [ForgotPasswordController::class, 'store']);
        $router->get('reset-password', [ResetPasswordController::class, 'create']);
        $router->post('reset-password', [ResetPasswordController::class, 'store']);
    });

Resolver::resolveRouteRegistrar()->get('email/verify', EmailVerificationConfirmController::class);

Resolver::resolveRouteRegistrar()
    ->middleware(EnsureInertiaUserIsAuthenticated::class)
    ->group(static function (Router $router): void {
        $router->post('logout', LogoutController::class);
        $router->get('dashboard', DashboardController::class);
        $router->get('assistant', AssistantController::class);
        $router->get('verify-email', [VerifyEmailController::class, 'create']);
        $router->post('verify-email', [VerifyEmailController::class, 'store']);
        $router->get('settings', [SettingsController::class, 'edit']);
        $router->post('settings/profile', [SettingsController::class, 'updateProfile']);
        $router->post('settings/password', [SettingsController::class, 'updatePassword']);

        $router->get('invoicing/company', [CompanyController::class, 'edit']);
        $router->post('invoicing/company', [CompanyController::class, 'update']);

        $router->get('clients', [ClientController::class, 'index']);
        $router->get('clients/create', [ClientController::class, 'create']);
        $router->post('clients', [ClientController::class, 'store']);
        $router->get('clients/{client}', [ClientController::class, 'show']);
        $router->get('clients/{client}/edit', [ClientController::class, 'edit']);
        $router->post('clients/{client}', [ClientController::class, 'update']);
        $router->post('clients/{client}/archive', [ClientController::class, 'archive']);
        $router->post('clients/{client}/restore', [ClientController::class, 'restore']);

        $router->get('projects', [ProjectController::class, 'index']);
        $router->get('projects/create', [ProjectController::class, 'create']);
        $router->post('projects', [ProjectController::class, 'store']);
        $router->get('projects/{project}', [ProjectController::class, 'show']);
        $router->get('projects/{project}/edit', [ProjectController::class, 'edit']);
        $router->post('projects/{project}', [ProjectController::class, 'update']);

        $router->get('invoices', [InvoiceController::class, 'index']);
        $router->get('invoices/create', [InvoiceController::class, 'create']);
        $router->post('invoices', [InvoiceController::class, 'store']);
        $router->get('invoices/{invoice}', [InvoiceController::class, 'show']);
        $router->get('invoices/{invoice}/edit', [InvoiceController::class, 'edit']);
        $router->post('invoices/{invoice}', [InvoiceController::class, 'update']);
        $router->delete('invoices/{invoice}', [InvoiceController::class, 'destroy']);
        $router->post('invoices/{invoice}/issue', [InvoiceController::class, 'issue']);
        $router->post('invoices/{invoice}/mark-paid', [InvoiceController::class, 'markPaid']);
        $router->post('invoices/{invoice}/undo-payment', [InvoiceController::class, 'undoPayment']);
        $router->post('invoices/{invoice}/payments', [InvoicePaymentController::class, 'store']);
        $router->post('invoices/{invoice}/payments/{payment}/reverse', [InvoicePaymentController::class, 'reverse']);
        $router->get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf']);
        $router->post('invoices/{invoice}/emails', [InvoiceEmailController::class, 'store']);
        $router->post('invoices/{invoice}/cancel', [InvoiceCancellationController::class, 'store']);
        $router->get('proformas/create', [InvoiceProformaController::class, 'create']);
        $router->post('proformas', [InvoiceProformaController::class, 'store']);
        $router->get('proformas/{proforma}/edit', [InvoiceProformaController::class, 'edit']);
        $router->post('proformas/{proforma}', [InvoiceProformaController::class, 'update']);
        $router->delete('proformas/{proforma}', [InvoiceProformaController::class, 'destroy']);
        $router->post('proformas/{proforma}/issue', [InvoiceProformaController::class, 'issue']);
        $router->get('proformas/{proforma}/convert', [InvoiceProformaController::class, 'convert']);
        $router->post('proformas/{proforma}/convert', [InvoiceProformaController::class, 'storeConversion']);
        $router->get('advance-tax-documents', [AdvanceTaxDocumentController::class, 'index']);
        $router->post('proformas/{proforma}/payments/{payment}/advance-tax-document', [AdvanceTaxDocumentController::class, 'store']);
        $router->post('proformas/{proforma}/payments/{payment}/refunds', [InvoicePaymentRefundController::class, 'store']);
        $router->post('proformas/{proforma}/payments/{payment}/refunds/{refund}/reverse', [InvoicePaymentRefundController::class, 'reverse']);
        $router->get('invoices/{invoice}/credit-notes/create', [InvoiceCreditNoteController::class, 'create']);
        $router->post('invoices/{invoice}/credit-notes', [InvoiceCreditNoteController::class, 'store']);
        $router->get('credit-notes/{creditNote}/edit', [InvoiceCreditNoteController::class, 'edit']);
        $router->post('credit-notes/{creditNote}', [InvoiceCreditNoteController::class, 'update']);
        $router->delete('credit-notes/{creditNote}', [InvoiceCreditNoteController::class, 'destroy']);
        $router->post('credit-notes/{creditNote}/issue', [InvoiceCreditNoteController::class, 'issue']);

        $router->get('conversations/{id}', [ConversationController::class, 'show']);
        $router->delete('conversations/{id}', [ConversationController::class, 'destroy']);

        $router->post('agent/runs', AgentRunStartController::class);
        $router->post('agent/runs/cancel', AgentRunCancelController::class);
        $router->get('agent/runs/stream', AgentRunStreamController::class);
    });
