import { expect, test, type Page } from '@playwright/test';

async function register(page: Page) {
    const email = `assistant-${Date.now()}-${Math.random().toString(36).slice(2)}@example.com`;

    await page.goto('/register');
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Password', { exact: true }).fill('password1');
    await page.getByLabel('Confirm password').fill('password1');
    await page.getByLabel('Locale').selectOption('en');
    await page.getByRole('button', { name: 'Register' }).click();
    await page.waitForURL(/\/dashboard/);
    await page.goto('/assistant');
}

test.describe('Assistant chat UI', () => {
    test('mobile users can open conversation history', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await register(page);

        await page.getByRole('button', { name: 'Conversations' }).click();

        await expect(page.getByText('No conversations yet')).toBeVisible();
    });

    test('failed first stream shows the error and removes optimistic history', async ({
        page,
    }) => {
        await register(page);

        await page.route('**/agent/runs', (route) =>
            route.fulfill({
                json: {
                    run_id: 'test-run',
                    conversation_id: 'e2e-failed-conversation',
                    status: 'queued',
                },
            }),
        );
        await page.route('**/agent/runs/stream?*', (route) =>
            route.fulfill({
                contentType: 'text/event-stream',
                body: 'data: {"id":1,"type":"run_failed","error":"Failed to generate response. Please try again."}\n\n',
            }),
        );

        await page
            .getByPlaceholder('Type a message...')
            .fill('Hello failing AI');
        await page.keyboard.press('Enter');

        await expect(
            page
                .getByRole('alert')
                .getByText('Failed to generate response. Please try again.'),
        ).toBeVisible();
        await expect(
            page.getByRole('link', { name: /Hello failing AI/ }),
        ).toHaveCount(0);
    });
});
