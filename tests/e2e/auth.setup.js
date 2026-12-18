// Login Kepala Sub Bagian Pengembangan SDM & Talenta (NIK 99000002) satu kali untuk seluruh pengujian E2E.
import { test as setup, expect } from '@playwright/test';

// Akun bawaan seeder pada basis data sementara E2E; bukan kredensial lingkungan nyata.
const ADMIN = { username: '99000002', password: 'ptpn4reg5' };

setup('login kasubbag sdm', async ({ page }) => {
    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await page.locator('#loginForm input:not([type=hidden]):not([type=password]):not([type=checkbox])').first().fill(ADMIN.username);
    await page.locator('#loginForm input[type=password]').first().fill(ADMIN.password);
    await Promise.all([
        page.waitForURL((url) => !url.pathname.startsWith('/login'), { waitUntil: 'domcontentloaded' }),
        page.locator('#loginForm button[type=submit]').click(),
    ]);
    await expect(page).not.toHaveURL(/\/login/);
    await page.context().storageState({ path: 'tests/e2e/.tmp/admin.json' });
});
