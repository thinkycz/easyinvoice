import { expect, test, type Page } from '@playwright/test';

async function register(page: Page) {
    const email = `invoice-${Date.now()}-${Math.random().toString(36).slice(2)}@example.com`;
    await page.goto('/register');
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Password', { exact: true }).fill('password1');
    await page.getByLabel('Confirm password').fill('password1');
    await page.getByLabel('Locale').selectOption('en');
    await page.getByRole('button', { name: 'Register' }).click();
    await page.waitForURL(/\/dashboard/);
}

test('company to invoice payment-ledger workflow', async ({ page }) => {
    await register(page);
    await page.getByRole('link', { name: 'Configure company' }).click();
    await page.getByLabel('Legal name').fill('E2E Issuer s.r.o.');
    await page.getByLabel('Company ID').fill('12345678');
    await page.getByLabel('Street').fill('Test 1');
    await page.getByLabel('City').fill('Praha');
    await page.getByLabel('Postal code').fill('11000');
    await page.getByLabel('Email').fill('issuer@example.test');
    await page.getByLabel('Bank account').fill('123456789');
    await page.getByLabel('Bank code').fill('2010');
    await page.getByRole('button', { name: 'Save' }).click();
    await page.waitForURL(/\/dashboard/);

    await page.goto('/clients/create');
    await page.getByLabel('Name').fill('E2E Client s.r.o.');
    await page.getByLabel('Street').fill('Client 2');
    await page.getByLabel('City').fill('Brno');
    await page.getByLabel('Postal code').fill('60200');
    await page.getByRole('button', { name: 'Save' }).click();
    await page.waitForURL(/\/clients\/\d+$/);

    await page.goto('/invoices/create');
    await page
        .getByLabel('Client')
        .selectOption({ label: 'E2E Client s.r.o.' });
    await page.getByLabel('Description').fill('Consulting');
    await page.getByLabel('Unit net price').fill('1000.00');
    await page.getByRole('button', { name: 'Save' }).click();
    await page.waitForURL(/\/invoices\/\d+$/);
    await page.getByRole('button', { name: 'Issue invoice' }).click();
    await expect(page.getByText('Issued', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Send invoice' }).first().click();
    const emailDialog = page.getByRole('dialog', { name: 'Send invoice' });
    await emailDialog.getByLabel('Recipient').fill('invalid-address');
    await emailDialog.getByRole('button', { name: 'Send invoice' }).click();
    await expect(emailDialog.getByText(/valid email address/i)).toBeVisible();
    await emailDialog.getByLabel('Recipient').fill('client@example.test');
    await page.route(/\/invoices\/\d+\/emails$/, async (route) => {
        await new Promise((resolve) => setTimeout(resolve, 250));
        await route.continue();
    });
    const sendButton = emailDialog.getByRole('button', {
        name: 'Send invoice',
    });
    await sendButton.click();
    await expect(sendButton).toBeDisabled();
    await expect(
        page.getByRole('heading', { name: 'Email history' }),
    ).toBeVisible();
    await expect(
        page.getByText('client@example.test', { exact: true }),
    ).toBeVisible();
    await page.unroute(/\/invoices\/\d+\/emails$/);

    await page.getByRole('button', { name: 'Send again' }).click();
    await emailDialog.getByLabel('Recipient').fill('accounts@example.test');
    await emailDialog.getByRole('button', { name: 'Send invoice' }).click();
    await expect(
        page.getByText('accounts@example.test', { exact: true }),
    ).toBeVisible();
    await expect(
        page.getByText('client@example.test', { exact: true }),
    ).toBeVisible();

    await page.getByRole('button', { name: 'Add payment' }).first().click();
    const paymentDialog = page.getByRole('dialog', { name: 'Add payment' });
    await expect(paymentDialog.getByLabel('Amount')).toHaveValue('1210.00');
    await paymentDialog.getByLabel('Amount').fill('200.00');
    await paymentDialog.getByLabel('Reference').fill('BANK-PARTIAL');
    await page.route(/\/invoices\/\d+\/payments$/, async (route) => {
        await new Promise((resolve) => setTimeout(resolve, 250));
        await route.continue();
    });
    const recordPaymentButton = paymentDialog.getByRole('button', {
        name: 'Record payment',
    });
    await recordPaymentButton.click();
    await expect(recordPaymentButton).toBeDisabled();
    await expect(
        page.getByText('Partially paid', { exact: true }),
    ).toBeVisible();
    await expect(page.getByText('BANK-PARTIAL', { exact: true })).toBeVisible();
    await page.unroute(/\/invoices\/\d+\/payments$/);

    await page.getByRole('button', { name: 'Mark paid' }).click();
    await expect(page.getByText('Settled', { exact: true })).toBeVisible();

    await page.getByRole('button', { name: 'Add payment' }).first().click();
    await paymentDialog.getByLabel('Amount').fill('10.00');
    await paymentDialog.getByRole('button', { name: 'Record payment' }).click();
    await expect(page.getByText('Overpaid', { exact: true })).toBeVisible();

    await page.getByRole('button', { name: 'Reverse payment' }).first().click();
    const reversalDialog = page.getByRole('dialog', {
        name: 'Reverse payment',
    });
    await reversalDialog
        .getByLabel('Reversal reason')
        .fill('Overpayment entered by mistake');
    await reversalDialog
        .getByRole('button', { name: 'Confirm reversal' })
        .click();
    await expect(page.getByText('Settled', { exact: true })).toBeVisible();

    await page.getByRole('button', { name: 'Reverse payment' }).first().click();
    await reversalDialog
        .getByLabel('Reversal reason')
        .fill('Settlement received on another date');
    await reversalDialog
        .getByRole('button', { name: 'Confirm reversal' })
        .click();
    await expect(
        page.getByText('Partially paid', { exact: true }),
    ).toBeVisible();

    await page.getByRole('button', { name: 'Mark paid' }).click();
    await expect(page.getByText('Settled', { exact: true })).toBeVisible();
    await expect(
        page.getByRole('button', { name: 'Send invoice' }).first(),
    ).toBeVisible();

    await page.getByRole('link', { name: 'Create credit note' }).click();
    await expect(
        page.getByRole('heading', { name: 'New credit note' }),
    ).toBeVisible();
    await page.getByLabel('Reason').fill('Scope reduction agreed with client');
    await page.getByRole('button', { name: 'Save' }).click();
    await page.waitForURL(/\/invoices\/\d+$/);
    await page.getByRole('button', { name: 'Issue invoice' }).click();
    await expect(page.getByText('Credit note', { exact: true })).toBeVisible();
    await expect(
        page.getByText('Scope reduction agreed with client'),
    ).toBeVisible();
    await expect(
        page.getByRole('button', { name: 'Send invoice' }).first(),
    ).toBeVisible();

    await page.goto('/proformas/create');
    await expect(
        page.getByRole('heading', { name: 'New proforma' }),
    ).toBeVisible();
    await page
        .getByLabel('Client')
        .selectOption({ label: 'E2E Client s.r.o.' });
    await page.getByLabel('Description').fill('Project advance');
    await page.getByLabel('Unit net price').fill('500.00');
    await page.getByRole('button', { name: 'Save' }).click();
    await page.waitForURL(/\/invoices\/\d+$/);
    const proformaUrl = page.url();
    await expect(
        page.getByText('This proforma is not a tax document.'),
    ).toBeVisible();
    await page.getByRole('button', { name: 'Issue invoice' }).click();
    await expect(page.getByText(/^9\d{7}$/)).toBeVisible();
    await page.getByRole('button', { name: 'Add payment' }).first().click();
    await paymentDialog.getByLabel('Amount').fill('200.00');
    await paymentDialog.getByRole('button', { name: 'Record payment' }).click();
    await expect(
        page.getByText('Partially paid', { exact: true }),
    ).toBeVisible();
    await page.getByRole('link', { name: 'Convert to final invoice' }).click();
    await page.getByRole('button', { name: 'Create final draft' }).click();
    await page.waitForURL(/\/invoices\/\d+\/edit$/);
    await expect(page.getByLabel('Client')).toBeDisabled();
    await page.getByLabel('Unit net price').fill('600.00');
    await page.getByRole('button', { name: 'Save' }).click();
    await page.getByRole('button', { name: 'Issue invoice' }).click();
    await expect(page.getByText('Applied advance')).toBeVisible();
    await expect(page.getByText('200,00 Kč')).toBeVisible();
    await page.getByRole('button', { name: 'Mark paid' }).click();
    await expect(page.getByText('Settled', { exact: true })).toBeVisible();
    await page.getByRole('link', { name: /Source proforma/ }).click();
    await expect(page).toHaveURL(proformaUrl);
    await expect(
        page.getByRole('button', { name: 'Reverse payment' }),
    ).toHaveCount(0);
});
