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

test('company to paid invoice workflow', async ({ page }) => {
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

    await page.getByRole('button', { name: 'Mark paid' }).click();
    await expect(page.getByText('Paid', { exact: true })).toBeVisible();
    await expect(
        page.getByRole('button', { name: 'Send invoice' }).first(),
    ).toBeVisible();
});
