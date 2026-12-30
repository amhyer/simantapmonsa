import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';

test('Pencarian mengikuti input, perubahan pilihan dan jumlah hasil', async ({ page }) => {
    const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
    const app = manifest['resources/js/app.js'].file;
    const rows = Array.from({ length: 5 }, (_, i) => `
        <tr><td><input value="awal${i}"></td>
        <td><select><option value="kode-internal">Aktif</option><option>Libur</option></select></td></tr>
    `).join('');
    await page.route('**/build/assets/*.js', route => route.fulfill({
        path: 'public' + new URL(route.request().url()).pathname,
    }));
    await page.route('**/uji-tabel', route => route.fulfill({
        contentType: 'text/html',
        body: `<main class="page-content"><div class="table-wrapper">
            <table><thead><tr><th>Nama</th><th>Status</th></tr></thead><tbody>${rows}</tbody></table>
            </div></main><script type="module" src="/build/${app}"></script>`,
    }));
    await page.goto('/uji-tabel');
    const search = page.getByRole('searchbox', { name: 'Cari pada tabel' });
    const count = page.getByRole('status');
    await expect(count).toHaveText('5 data');
    await search.fill('kode-internal');
    await expect(count).toHaveText('0 dari 5 data');
    await search.fill('Libur');
    await expect(count).toHaveText('0 dari 5 data');
    const select = page.locator('select').first();
    await select.evaluate(el => { el.selectedIndex = 1; });
    await select.dispatchEvent('change');
    await expect(count).toHaveText('1 dari 5 data');
    await page.locator('tbody input').first().fill('Dina');
    await search.fill('Dina');
    await expect(count).toHaveText('1 dari 5 data');
    await page.locator('tbody input').first().fill('Rani');
    await expect(count).toHaveText('0 dari 5 data');
});
