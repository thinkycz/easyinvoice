import { expect, test } from '@playwright/test';

test.describe('Protected routes', () => {
    test('a new guest reaches the invoice editor directly from login', async ({
        page,
    }) => {
        await page.goto('/login');
        await page
            .getByRole('link', { name: 'Continue without an account' })
            .click();
        await expect(page).toHaveURL(/\/invoices\/create/);
        await expect(page.getByTestId('supplier')).toBeVisible();
        await expect(page.getByTestId('customer')).toBeVisible();
    });

    test('guest is redirected to login when accessing settings', async ({
        page,
    }) => {
        await page.goto('/settings');

        await expect(page).toHaveURL(/\/login/);
    });

    test('guest is redirected to login when accessing verify email', async ({
        page,
    }) => {
        await page.goto('/verify-email');

        await expect(page).toHaveURL(/\/login/);
    });
});
