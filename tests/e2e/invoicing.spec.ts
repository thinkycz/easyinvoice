import { expect, test, type Page } from '@playwright/test';

import { readFileSync } from 'node:fs';

function mailLink(path: string, email: string) {
    const text = readFileSync(test.info().config.metadata.mailbox, 'utf8')
        .replace(/=\r?\n/g, '')
        .replaceAll('=3D', '=')
        .replaceAll('&amp;', '&');
    const matches = text.match(/http:\/\/127\.0\.0\.1:8173\/[^"'<>\s]+/g) ?? [];
    const link = matches.find((value) => {
        const url = new URL(value);
        return (
            url.pathname === path &&
            url.searchParams.get('email') === email &&
            url.searchParams.has('token')
        );
    });
    if (!link) throw Error('Missing local email link for ' + path);
    return link;
}

async function register(page: Page) {
    const email = `invoice-${Date.now()}-${Math.random().toString(36).slice(2)}@example.com`;
    await page.goto('/register');
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Password', { exact: true }).fill('password1');
    await page.getByLabel('Confirm password').fill('password1');
    await page.getByLabel('Locale').selectOption('en');
    await page.getByRole('button', { name: 'Register' }).click();
    await page.waitForURL(/\/dashboard/);
    return email;
}

async function configureCompany(page: Page) {
    await page.getByRole('link', { name: 'Configure company' }).click();
    await page.getByLabel('Legal name').fill('E2E Issuer s.r.o.');
    await page.getByLabel('Company ID').fill('27074358');
    await page.getByLabel('Register entry').fill('MS Praha, C 123');
    await page.getByLabel('VAT payer').check();
    await page.getByLabel('Street').fill('Test 1');
    await page.getByLabel('City').fill('Praha');
    await page.getByLabel('Postal code').fill('11000');
    await page.getByLabel('Email').fill('issuer@example.test');
    await page.getByLabel('Bank account').fill('123456789');
    await page.getByLabel('Bank code').fill('2010');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText(
        'VAT number is required',
    );
    await expect(page.getByLabel('Legal name')).toHaveValue(
        'E2E Issuer s.r.o.',
    );
    await page.getByLabel('VAT ID').fill('CZ27074358');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.waitForURL(/\/dashboard/);
}

async function createClientAndIssue(page: Page) {
    await page.getByRole('link', { name: 'New invoice', exact: true }).click();
    const customer = page.getByTestId('customer');
    await customer.getByLabel('Name').fill('E2E Client s.r.o.');
    await customer.getByLabel('Street').fill('Client 2');
    await customer.getByLabel('City').fill('Brno');
    await customer.getByLabel('Postal code').fill('60200');
    await page.getByLabel('Description').fill('Consulting');
    await page.getByLabel('Unit net price').fill('1000.00');
    await page.getByRole('button', { name: 'Save draft', exact: true }).click();
    await page.waitForURL(/\/invoices\/\d+$/);
    await page.getByRole('button', { name: 'Issue invoice' }).click();
    await expect(page.getByText('Issued', { exact: true })).toBeVisible();
}

test('company to invoice payment-ledger workflow', async ({ page }) => {
    const email = await register(page);
    await page.goto('/verify-email');
    await page.getByRole('button', { name: 'Send verification email' }).click();
    await expect(
        page.getByText('Verification email sent.').first(),
    ).toBeVisible();
    await page.goto(mailLink('/email/verify', email));
    await page.waitForURL(/\/dashboard/);
    await configureCompany(page);
    await createClientAndIssue(page);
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
    await expect(emailDialog.locator('button[type=submit]')).toBeDisabled();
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
    await expect(paymentDialog.locator('button[type=submit]')).toBeDisabled();
    await expect(
        page.getByText('Partially paid', { exact: true }),
    ).toBeVisible();
    await expect(page.getByText(/Reference: BANK-PARTIAL/)).toBeVisible();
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
    await page.getByRole('button', { name: 'Save', exact: true }).click();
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
    await page.getByRole('button', { name: 'Save', exact: true }).click();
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
    await page.getByRole('button', { name: 'Record refund' }).click();
    const refundDialog = page.getByRole('dialog', { name: 'Record refund' });
    await refundDialog.getByLabel('Refunded amount').fill('40.00');
    await refundDialog.getByLabel('Refund reason').fill('Reduced scope');
    await refundDialog.getByRole('button', { name: 'Record refund' }).click();
    await expect(
        page.getByRole('button', { name: 'Reverse refund record' }),
    ).toBeVisible();
    await page.getByRole('link', { name: 'Convert to final invoice' }).click();
    await page.getByRole('button', { name: 'Create final draft' }).click();
    await page.waitForURL(/\/invoices\/\d+\/edit$/);
    await expect(page.getByLabel('Client')).toBeDisabled();
    await page.getByLabel('Unit net price').fill('600.00');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('button', { name: 'Issue invoice' }).click();
    await expect(page.getByText('Applied advance')).toBeVisible();
    await expect(page.getByText('160,00 Kč').first()).toBeVisible();
    await page.getByRole('button', { name: 'Mark paid' }).click();
    await expect(page.getByText('Settled', { exact: true })).toBeVisible();
    await page.getByRole('link', { name: /Source proforma/ }).click();
    await expect(page).toHaveURL(proformaUrl);
    await expect(page.getByText(/Reduced scope/)).toBeVisible();
    await expect(
        page.getByRole('button', { name: /refund|add payment/i }),
    ).toHaveCount(0);
    await expect(
        page.getByRole('button', { name: 'Reverse payment' }),
    ).toHaveCount(0);
});

test('guest issues and downloads a private invoice and keeps it on registration', async ({
    page,
    browser,
}) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');
    await expect(page.getByText('Free guest workspace')).toBeVisible();
    await expect(page).toHaveURL(/\/invoices\/create/);
    const supplier = page.getByTestId('supplier');
    await supplier.getByLabel('Legal name').fill('E2E Issuer s.r.o.');
    await expect(page.getByText('Draft saved')).toBeVisible();
    await page.reload();
    await expect(supplier.getByLabel('Legal name')).toHaveValue(
        'E2E Issuer s.r.o.',
    );
    await supplier.getByLabel('Company ID').fill('27074358');
    await supplier.getByLabel('Register entry').fill('MS Praha, C 123');
    await supplier.getByLabel('Street').fill('Test 1');
    await supplier.getByLabel('City').fill('Praha');
    await supplier.getByLabel('Postal code').fill('11000');
    await supplier.getByLabel('Email').fill('issuer@example.test');
    await supplier.getByLabel('Bank account').fill('19-2000145399');
    await supplier.getByLabel('Bank code').fill('0800');
    const customer = page.getByTestId('customer');
    await customer.getByLabel('Name').fill('E2E Client s.r.o.');
    await customer.getByLabel('Street').fill('Client 2');
    await customer.getByLabel('City').fill('Brno');
    await customer.getByLabel('Postal code').fill('60200');
    await page.getByLabel('Description').fill('Consulting');
    await page.getByLabel('Unit net price').fill('1000.00');
    await page.getByRole('button', { name: 'Save and issue' }).click();
    await page.waitForURL(/\/invoices\/\d+$/);
    const invoice = page.url();
    await page.reload();
    await expect(page.getByText('Consulting · 1.000 ks')).toBeVisible();
    await expect(
        page.getByRole('button', { name: 'Send invoice' }),
    ).toHaveCount(0);
    await page.getByRole('button', { name: 'Preview PDF' }).click();
    await expect(page.getByRole('dialog').locator('iframe')).toBeVisible();
    await page.keyboard.press('Escape');
    await page.locator('summary').filter({ hasText: 'Activity' }).click();
    await expect(page.locator('ol time').first()).toBeVisible();
    const pdf = await page.request.get(invoice + '/pdf');
    expect(pdf.status()).toBe(200);

    expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-');
    await page.goto('/invoices');
    await page.getByLabel('Select PDFs on this page').check();
    const [download] = await Promise.all([
        page.waitForEvent('download'),
        page.getByRole('link', { name: /Download ZIP/ }).click(),
    ]);
    expect(download.suggestedFilename()).toBe('invoices.zip');
    expect(await download.failure()).toBeNull();
    await page.goto(invoice);

    const other = await browser.newContext();
    try {
        expect((await other.request.get(invoice)).status()).toBe(404);
        expect((await other.request.get(invoice + '/pdf')).status()).toBe(404);
    } finally {
        await other.close();
    }

    await page.getByRole('button', { name: 'Mark paid' }).click();
    await expect(page.getByText('Settled', { exact: true })).toBeVisible();
    const guestCookies = await page.context().cookies();
    await page.getByRole('link', { name: 'Create account' }).click();
    await expect(page.getByText(/will keep E2E Issuer/)).toBeVisible();
    const claimEmail = 'claim-' + Date.now() + '@example.com';
    await page.getByLabel('Email').fill(claimEmail);
    await page.getByLabel('Password', { exact: true }).fill('password1');
    await page.getByLabel('Confirm password').fill('password1');
    await page.getByRole('button', { name: 'Register' }).click();
    await page.waitForURL(/\/dashboard/);
    await page.goto(invoice);
    await expect(page.getByText('Settled', { exact: true })).toBeVisible();
    await expect(
        page.getByRole('button', { name: 'Send invoice' }),
    ).toHaveCount(0);
    await page.getByRole('link', { name: 'Verify email' }).first().click();
    await page.getByRole('button', { name: 'Send verification email' }).click();
    await expect(
        page.getByText('Verification email sent.').first(),
    ).toBeVisible();
    await page.goto(mailLink('/email/verify', claimEmail));
    await page.waitForURL(/\/dashboard/);
    await page.goto(invoice);
    await expect(
        page.getByRole('button', { name: 'Send invoice' }).first(),
    ).toBeVisible();
    expect(await (await page.request.get(invoice + '/pdf')).body()).toEqual(
        await pdf.body(),
    );
    const previous = await browser.newContext();
    try {
        await previous.addCookies(guestCookies);
        expect((await previous.request.get(invoice + '/pdf')).status()).toBe(
            404,
        );
    } finally {
        await previous.close();
    }
});

test('recovery transfers a working copy and revokes the old cookie', async ({
    page,
    browser,
}) => {
    await page.goto('/');
    const supplier = page.getByTestId('supplier');
    await supplier.getByLabel('Legal name').fill('Recovery test');
    await supplier.getByLabel('VAT payer').check();
    await page.locator('#item_vat_0').selectOption('12.00');
    await page.locator('#invoice_due_date').fill('2027-01-29');
    await expect(page.getByText('Draft saved')).toBeVisible();
    const stale = await page.context().newPage();
    await stale.goto('/invoices/create');
    await page.getByLabel('Description').fill('Latest copy');
    await page.waitForResponse(
        (r) => r.url().endsWith('/invoice-drafts') && r.ok(),
    );
    await stale.getByLabel('Description').fill('Out of date');
    await expect(stale.getByText(/Another tab changed/)).toBeVisible();
    await stale.close();
    await page.getByRole('link', { name: /Free guest workspace/ }).click();
    await page.getByRole('button', { name: 'Generate a new code' }).click();
    const secret = await page.locator('code').innerText();
    const second = await browser.newPage();
    try {
        await second.goto(new URL('/guest/workspace', page.url()).href);
        await second.getByLabel('Recovery code').fill(secret);
        await second.getByRole('button', { name: 'Recover workspace' }).click();
        await expect(
            second.getByTestId('supplier').getByLabel('Legal name'),
        ).toHaveValue('Recovery test');
        await expect(second.getByLabel('Description')).toHaveValue(
            'Latest copy',
        );
        await expect(second.locator('#item_vat_0')).toHaveValue('12.00');
        await expect(second.locator('#invoice_due_date')).toHaveValue(
            '2027-01-29',
        );
        await page.goto('/');
        await expect(supplier.getByLabel('Legal name')).toHaveValue('');
    } finally {
        await second.close();
    }
});

test('account owner customizes the PDF, reuses catalog items and schedules a draft', async ({
    page,
}) => {
    await register(page);
    await configureCompany(page);
    await page.goto('/invoicing/appearance');
    await page.getByLabel('Template').selectOption('modern');
    await page.getByLabel('Footer').fill('Test footer');
    const saved = page.waitForResponse(
        (r) =>
            r.url().endsWith('/invoicing/appearance') &&
            r.request().method() === 'GET',
    );
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await saved;
    await page.goto('/catalog');
    await page.getByLabel('Description').fill('Analysis');
    await page.getByLabel('Unit net price').fill('540.00');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('Analysis', { exact: true })).toBeVisible();
    await page.goto('/invoices/create');
    const customer = page.getByTestId('customer');
    await customer.getByLabel('Name').fill('Preview client');
    await customer.getByLabel('Street').fill('Test 3');
    await customer.getByLabel('City').fill('Brno');
    await customer.getByLabel('Postal code').fill('60200');
    await page.getByLabel('Description').fill('Analysis');
    await page.getByLabel('Description').blur();
    await expect(page.getByLabel('Unit net price')).toHaveValue('540.00');
    if (!(await page.getByRole('button', { name: 'Preview PDF' }).isVisible()))
        await page
            .getByRole('button', { name: 'Preview', exact: true })
            .click();
    await page.getByRole('button', { name: 'Preview PDF' }).click();
    await expect(page.getByRole('dialog').locator('iframe')).toBeVisible();
    const preview = page.waitForEvent('download');
    await page.getByRole('dialog').getByRole('link').click();
    expect((await preview).suggestedFilename()).toBe('preview.pdf');
    if (
        await page
            .getByRole('button', { name: 'Edit', exact: true })
            .isVisible()
    )
        await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await page.getByRole('button', { name: 'Save and issue' }).click();
    await page.waitForURL(/\/invoices\/\d+$/);
    const xml = await page.request.get(page.url() + '/isdoc');
    expect(xml.status()).toBe(200);
    expect(await xml.text()).toContain('Analysis');
    await page.locator('summary').filter({ hasText: 'Actions' }).click();
    await page
        .getByRole('main')
        .getByRole('link', { name: 'Recurring invoices' })
        .click();
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Pause' })).toBeVisible();
    await page.getByRole('button', { name: 'Pause' }).click();
    await expect(page.getByRole('button', { name: 'Resume' })).toBeVisible();
});

test('a mailed password reset link signs in and invalidates the earlier session', async ({
    page,
    browser,
}) => {
    const email = await register(page);
    const recipient = await browser.newPage({
        baseURL: 'http://127.0.0.1:8173',
    });
    try {
        await recipient.goto('/forgot-password');
        await recipient.getByLabel('Email').fill(email);
        await recipient
            .getByRole('button', { name: 'Send reset link' })
            .click();
        await expect(
            recipient.getByText(/If the account exists/i).first(),
        ).toBeVisible();
        await recipient.goto(mailLink('/reset-password', email));
        await expect(recipient.getByLabel('Email')).toHaveValue(email);
        await recipient.getByLabel('New password').fill('other-password-123');
        await recipient
            .getByRole('button', { name: 'Update password' })
            .click();
        await recipient.waitForURL(/\/dashboard/);
        await page.goto('/settings');
        await expect(page).toHaveURL(/\/login/);
    } finally {
        await recipient.close();
    }
});

test('keyboard search, compact party fields and editable invoice lines work on mobile', async ({
    page,
}) => {
    await page.setViewportSize({ width: 375, height: 812 });
    await page.goto('/');
    await page.keyboard.press('Control+k');
    const palette = page.getByRole('dialog');
    await expect(palette.getByRole('textbox')).toBeFocused();
    await palette.getByRole('textbox').fill('invoice');
    await expect(
        palette.getByRole('link', { name: 'New invoice' }),
    ).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(palette).toHaveCount(0);
    const supplier = page.getByTestId('supplier');
    await supplier.getByText('Additional details').click();
    await expect(supplier.getByLabel('Phone')).toBeVisible();
    await page.locator('#invoice_issue_date').fill('2026-12-29');
    await page.locator('#terms').selectOption('7');
    await expect(page.locator('#invoice_due_date')).toHaveValue('2027-01-05');
    await page.locator('#invoice_issue_date').fill('2027-01-03');
    await expect(page.locator('#invoice_due_date')).toHaveValue('2027-01-10');
    await page.locator('#item_description_0').fill('Design');
    await page.getByRole('button', { name: 'Duplicate' }).click();
    await expect(page.locator('#item_description_1')).toHaveValue('Design');
    await page.locator('#item_description_1').fill('Print');
    await page.getByRole('button', { name: 'Move up' }).click();
    await expect(page.locator('#item_description_0')).toHaveValue('Print');
    await page
        .getByRole('button', { name: 'Delete', exact: true })
        .last()
        .click();
    await expect(page.locator('#item_description_1')).toHaveCount(0);
    expect(
        await page
            .locator('.sheet')
            .evaluate((node) => node.scrollWidth - node.clientWidth),
    ).toBeLessThanOrEqual(1);
});

test('invoice shortcuts drill down and keep a route back to all documents', async ({
    page,
}) => {
    await register(page);
    await configureCompany(page);
    await createClientAndIssue(page);
    await page.setViewportSize({ width: 375, height: 810 });
    await page.goto('/invoices');
    await expect(
        page.getByRole('link', { name: /Download PDF/ }),
    ).toBeVisible();
    expect(
        await page
            .locator('main')
            .evaluate((el) => el.scrollWidth - el.clientWidth),
    ).toBeLessThanOrEqual(1);
    await page.locator('main a[href="/invoices?view=open"]').click();
    await expect(page).toHaveURL(/view=open/);
    await page.getByLabel('Sort invoices').selectOption('due');
    await expect(page).toHaveURL(/sort=due/);
    await expect(page.locator('main a[aria-current="page"]')).toContainText(
        'Unpaid',
    );
    await page.getByRole('button', { name: 'Filters', exact: true }).click();
    await page.getByLabel('Currency').selectOption('EUR');
    await page.getByRole('button', { name: 'Apply filters' }).click();
    await expect(page).toHaveURL(/currency=EUR/);
    await expect(
        page.getByText('Try a different search or clear the filters.'),
    ).toBeVisible();
    await page.getByRole('link', { name: 'Clear filters' }).click();
    await expect(page).toHaveURL(/\/invoices$/);
    await expect(page.getByRole('link', { name: /E2E Client/ })).toBeVisible();
    await page.locator('main a[href="/invoices?status=draft"]').click();
    await expect(page).toHaveURL(/status=draft/);
    await expect(page.getByRole('link', { name: /E2E Client/ })).toBeHidden();
    await page.getByRole('link', { name: /^All\s*\d/ }).click();
    await expect(page.getByRole('link', { name: /E2E Client/ })).toBeVisible();
    await expect(
        page.getByRole('link', { name: /Download PDF/ }),
    ).toBeVisible();
    await page.getByRole('button', { name: /Duplicate/ }).click();
    await expect(page).toHaveURL(/\/invoices\/\d+(?:\/edit)?$/);
});

test('backup, number preview and file migration work on narrow screens', async ({
    page,
}) => {
    await register(page);
    await configureCompany(page);
    await page.setViewportSize({ width: 320, height: 760 });
    await page.goto('/invoices/create');
    await page.getByRole('button', { name: 'Adjust price' }).click();
    const price = page.getByRole('dialog');
    await price.getByLabel('Starting unit price').fill('121');
    await price.getByLabel('Price includes VAT').check();
    await price.getByLabel('Discount per unit').fill('10');
    await expect(price.getByRole('status')).toContainText('90.00');
    await price.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByLabel('Unit net price')).toHaveValue('90.00');
    await page.goto('/invoicing/numbering');
    await expect(page.locator('main a[href="/exports"]').first()).toBeVisible();
    await expect(page.getByText('Accountant package')).toHaveCount(0);
    await page.getByLabel('Prefix').fill('FA');
    await page.getByLabel('Starting period').fill('2026-01-01');
    await expect(page.locator('output')).toHaveText('FA20260001');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('Series saved')).toBeVisible();
    await expect(
        page.evaluate(() => document.documentElement.scrollWidth),
    ).resolves.toBeLessThanOrEqual(320);
    await page.getByRole('link', { name: 'Import from Fakturoid' }).click();
    await page.locator('[name=contacts]').setInputFiles({
        name: 'contacts.csv',
        mimeType: 'text/csv',
        buffer: Buffer.from(
            'name;street;city;zip\nImported client;A;Praha;11000',
        ),
    });
    await page.getByRole('button', { name: /Preview files/ }).click();
    await expect(page.getByText('Imported client')).toBeVisible();
    await page.getByLabel(/Import the listed/).check();
    await page.getByRole('button', { name: /Confirm import/ }).click();
    await expect(page.getByText(/Read-only history/)).toBeVisible();
});

for (const locale of ['cs', 'sk', 'en']) {
    test(
        'invoice and numbering layouts in ' +
            locale +
            ' fit phones, tablets and desktops',
        async ({ page }) => {
            await register(page);
            await configureCompany(page);
            if (locale !== 'en') {
                await page.goto('/settings');
                await page.locator('#locale').selectOption(locale);
                await Promise.all([
                    page.waitForResponse(
                        (response) =>
                            response.url().endsWith('/settings/profile') &&
                            response.request().method() === 'POST',
                    ),
                    page.getByRole('button', { name: 'Save profile' }).click(),
                ]);
            }
            const title = {
                cs: 'Číselné řady',
                sk: 'Číselné rady',
                en: 'Number series',
            }[locale]!;
            for (const [width, theme] of [
                [320, 'dark'],
                [768, 'light'],
                [1440, 'system'],
            ] as const) {
                await page.setViewportSize({ width, height: 800 });
                await page.evaluate(
                    (value) => localStorage.setItem('easyinvoice-theme', value),
                    theme,
                );
                await page.goto('/invoicing/numbering');
                await expect(
                    page.getByRole('heading', { name: title }),
                ).toBeVisible();
                await expect(page.locator('html')).toHaveAttribute(
                    'data-theme',
                    theme,
                );
                await page.locator('output').scrollIntoViewIfNeeded();
                await expect(page.locator('output')).toBeInViewport();
                await expect(
                    page.evaluate(() => document.documentElement.scrollWidth),
                ).resolves.toBeLessThanOrEqual(width);
                await page.goto('/invoices/create');
                await expect(page.locator('#item_description_0')).toBeVisible();
                await expect(
                    page.evaluate(() => document.documentElement.scrollWidth),
                ).resolves.toBeLessThanOrEqual(width);
            }
        },
    );
}
