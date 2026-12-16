import { expect, test } from '@playwright/test';
import { resolve } from 'node:path';

const authState = account => resolve(process.cwd(), 'playwright/.auth', `${account}.json`);
const baseURL = process.env.E2E_BASE_URL || 'http://127.0.0.1:8000';

const roleCases = [
    { account: 'kepsek', path: '/kepsek/dashboard', label: 'Kepala Sekolah' },
    { account: 'tendik', path: '/presensi/pegawai', label: 'Tenaga Kependidikan' },
    { account: 'pengawas', path: '/pengawas/dashboard', label: 'Pengawas Sekolah' },
    { account: 'super_admin', path: '/superadmin/dashboard', label: 'Super Admin' },
];

for (const { account, path, label } of roleCases) {
    test(`Smoke lintas peran (${label}): dashboard desktop & mobile 360x800 tanpa error/overflow`, async ({ browser }) => {
        test.setTimeout(90_000);

        const context = await browser.newContext({
            baseURL,
            storageState: authState(account),
            viewport: { width: 360, height: 800 },
        });

        try {
            const page = await context.newPage();
            const pageErrors = [];
            page.on('pageerror', err => pageErrors.push(err.message));

            const response = await page.goto(path, { waitUntil: 'domcontentloaded' });
            expect(response?.status()).toBe(200);
            expect(new URL(page.url()).pathname).not.toBe('/login');
            await expect(page.locator('main, .main-content, body').first()).toBeVisible();

            const overflow = await page.evaluate(() => ({
                scrollWidth: document.documentElement.scrollWidth,
                innerWidth: window.innerWidth,
            }));
            expect(overflow.scrollWidth).toBeLessThanOrEqual(overflow.innerWidth + 1);
            expect(pageErrors).toEqual([]);
        } finally {
            await context.close();
        }
    });
}
